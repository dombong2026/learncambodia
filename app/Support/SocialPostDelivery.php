<?php

namespace App\Support;

use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SocialPostDelivery
{
    public function __construct(private PagePublishing $provider) {}
    private ?string $failureGuidance = null;
    public function failureGuidance(): ?string { return $this->failureGuidance; }

    private function reportFailure(SocialPublishingPost $post,string $stage,string $message,array $codes=[]): void
    {
        $labels=['verify'=>'Page verification','connection_changed'=>'Connection recheck','photo_snapshot'=>'Saved photo validation','photo_upload'=>'Photo upload','video_snapshot'=>'Saved video validation','video_initialize'=>'Video initialization','video_upload'=>'Video upload','video_finalize'=>'Video finalization','video_processing'=>'Video processing','feed_publish'=>'Feed publication','delivery'=>'Publication'];
        $this->failureGuidance=($labels[$stage]??'Publication').': '.$message.' Check the destination before creating another post. This attempt will not be retried automatically.';
        // Do not record tokens, provider messages, response bodies, text, or image data.
        $context=['post'=>$post->public_id,'stage'=>$stage,'message'=>$message];
        foreach (['http_status','code','error_subcode'] as $key) if (isset($codes[$key]) && is_int($codes[$key])) $context[$key]=$codes[$key];
        try { Log::warning('Social publishing failure',$context); } catch (Throwable) { /* diagnostics must not interfere with delivery state */ }
    }

    public function deliver(SocialPublishingPost $post, ?User $actor, ?string $revision = null): string
    {
        $this->failureGuidance=null;
        abort_unless(config('social-publishing.enabled'),403);
        $claim = DB::transaction(function () use ($post,$actor,$revision): ?array {
            $locked = SocialPublishingPost::lockForUpdate()->findOrFail($post->id);
            if ($revision !== null) {
                abort_unless($locked->status === 'draft' && hash_equals($locked->revision(),$revision),409,'Draft changed or already submitted.');
            } elseif ($locked->status !== 'scheduled' || !$locked->scheduled_at || $locked->scheduled_at->isFuture()) return null;
            $user = $actor ?? User::find($locked->published_by);
            $page = SocialPublishingPage::lockForUpdate()->findOrFail($locked->social_publishing_page_id);
            if (!$user?->isActiveAccount() || !AdminAccess::can($user,'social-publishing') || !$page->publishable() || !$page->manageableBy($user?->id)) {
                if ($revision !== null) abort(409,'Page disconnected or permission removed.');
                $locked->update(['status'=>'rejected']);
                return null;
            }
            $token = $page->access_token;
            $locked->update(['status'=>'publishing','published_by'=>$user->id,'attempted_at'=>now()]);
            return [$page,$locked->body,$locked->photos ?? [],$token,$locked->video];
        },3);
        if (!$claim) return 'skipped';
        [$page,$body,$photos,$token,$video] = $claim;
        try {
            $this->provider->verify($page->provider,$page->page_id,$token);
        } catch (Throwable $error) {
            $post->update(['status'=>'rejected']);
            $this->reportFailure($post,'verify',SocialPageConnectionFailure::safeMessage($error,'The provider Page could not be verified.'));
            return 'rejected';
        }
        // Recheck local connection after the read-only remote verification.
        $fresh = $page->fresh();
        if (!$fresh?->publishable() || !$fresh->manageableBy($post->fresh()?->published_by) || !hash_equals($token,$fresh->access_token) || !config('social-publishing.enabled')) {
            $post->update(['status'=>'rejected']);
            $this->reportFailure($post,'connection_changed','The connection or publishing authorization changed.');
            return 'rejected';
        }
        try { [$status,$remote] = $this->provider->publish($page->provider,$page->page_id,$token,$body,$photos,$video); }
        catch (Throwable) { $status='uncertain'; $remote=null; }
        $post->update(['status'=>$status,'remote_id'=>$status==='processing'?null:$remote,
            'video_asset_id'=>$status==='processing'?$remote:null,'published_at'=>$status==='published'?now():null]);
        if (in_array($status,['rejected','uncertain'],true)) {
            $failure=$this->provider->failureDetails();
            $this->reportFailure($post,$failure['stage']??'delivery',$failure['message']??'The provider did not confirm publication.',$failure??[]);
        }
        return $status;
    }
    public function resumeVideo(SocialPublishingPost $post): string
    {
        abort_unless(config('social-publishing.enabled'),403);
        $current=$post->fresh();
        if (!$current || $current->status!=='processing' || !$current->video || !$current->video_asset_id) return 'skipped';
        $page=$current->page;
        $actor=User::find($current->published_by);
        $asset=$current->video_asset_id;
        $query=fn()=>SocialPublishingPost::whereKey($current->id)->where('status','processing')->where('video_asset_id',$asset);
        // Only the originally approved destination and active publisher may resume.
        $member=$page->provider==='linkedin-member';
        $memberEnabled=fn()=>config('social-publishing.linkedin_member_video_enabled') && config('social-publishing.scheduler_enabled');
        if (!in_array($page->provider,['linkedin','linkedin-member'],true) || !$actor?->isActiveAccount() || !AdminAccess::can($actor,'social-publishing')
            || !$page->publishable() || !$page->manageableBy($actor?->id) || ($member && !$memberEnabled())
            || !$current->attempted_at || $current->attempted_at->lte(now()->subDay())) {
            $query()->update(['status'=>'rejected']);
            return 'rejected';
        }
        $token=$page->access_token;
        try {
            $this->provider->verify($page->provider,$page->page_id,$token);
            $state=$this->provider->linkedinVideoState($page->page_id,$token,$asset,$page->provider);
        } catch (Throwable) { $query()->update(['updated_at'=>now()]); return 'processing'; }
        if ($state==='failed') {
            $query()->update(['status'=>'rejected']);
            if ($member) {
                $failure=$this->provider->failureDetails()??[];
                $this->reportFailure($current,$failure['stage']??'video_processing',$failure['message']??'LinkedIn did not confirm video readiness.',$failure);
            }
            return 'rejected';
        }
        if ($state!=='ready') { $query()->update(['updated_at'=>now()]); return 'processing'; }
        $claimed=DB::transaction(function () use ($current,$page,$token,$asset,$member,$memberEnabled): bool {
            $locked=SocialPublishingPost::lockForUpdate()->findOrFail($current->id);
            if ($locked->status!=='processing' || $locked->video_asset_id!==$asset || $locked->revision()!==$current->revision()
                || $locked->social_publishing_page_id!==$current->social_publishing_page_id || $locked->published_by!==$current->published_by) return false;
            $fresh=SocialPublishingPage::lockForUpdate()->findOrFail($page->id);
            $user=User::find($locked->published_by);
            if (!$fresh->publishable() || !$fresh->manageableBy($user?->id) || $fresh->provider!==$page->provider || $fresh->page_id!==$page->page_id
                || !hash_equals($token,$fresh->access_token) || !$user?->isActiveAccount() || ($member && !$memberEnabled())
                || !AdminAccess::can($user,'social-publishing') || !config('social-publishing.enabled')
                || !$locked->attempted_at || $locked->attempted_at->lte(now()->subDay())) return false;
            // Commit the one-time public write claim BEFORE contacting the provider.
            $locked->update(['status'=>'publishing']);
            return true;
        },3);
        if (!$claimed) return 'skipped';
        try { [$status,$remote]=$this->provider->publishPreparedLinkedInVideo($page->page_id,$token,$current->body,$asset,$page->provider); }
        catch (Throwable) { $status='uncertain'; $remote=null; }
        SocialPublishingPost::whereKey($current->id)->where('status','publishing')->update([
            'status'=>$status,'remote_id'=>$remote,'published_at'=>$status==='published'?now():null,
        ]);
        if ($member && in_array($status,['rejected','uncertain'],true)) {
            $failure=$this->provider->failureDetails()??[];
            $this->reportFailure($current,$failure['stage']??'feed_publish',$failure['message']??'LinkedIn did not confirm video publication.',$failure);
        }
        return $status;
    }

    public function checkFacebookVideo(SocialPublishingPost $post): string
    {
        abort_unless(config('social-publishing.enabled'),403);
        $current=$post->fresh();
        if (!$current || $current->status!=='uncertain' || !$current->video || !$current->remote_id) return 'skipped';
        $page=$current->page;
        if ($page->provider!=='facebook' || !$page->connected()) return 'uncertain';
        try {
            $this->provider->verify('facebook',$page->page_id,$page->access_token);
            if (!$this->provider->facebookVideoConfirmed($page->page_id,$page->access_token,$current->remote_id)) return 'uncertain';
        } catch (Throwable) { return 'uncertain'; }
        SocialPublishingPost::whereKey($current->id)->where('status','uncertain')->where('remote_id',$current->remote_id)
            ->update(['status'=>'published','published_at'=>now()]);
        return 'published';
    }

}
