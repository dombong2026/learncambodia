<?php

namespace App\Support;

use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SocialPostDelivery
{
    public function __construct(private PagePublishing $provider) {}

    public function deliver(SocialPublishingPost $post, ?User $actor, ?string $revision = null): string
    {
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
        } catch (Throwable) {
            $post->update(['status'=>'rejected']);
            return 'rejected';
        }
        // Recheck local connection after the read-only remote verification.
        $fresh = $page->fresh();
        if (!$fresh?->publishable() || !$fresh->manageableBy($post->fresh()?->published_by) || !hash_equals($token,$fresh->access_token) || !config('social-publishing.enabled')) {
            $post->update(['status'=>'rejected']);
            return 'rejected';
        }
        try { [$status,$remote] = $this->provider->publish($page->provider,$page->page_id,$token,$body,$photos,$video); }
        catch (Throwable) { $status='uncertain'; $remote=null; }
        $post->update(['status'=>$status,'remote_id'=>$status==='processing'?null:$remote,
            'video_asset_id'=>$status==='processing'?$remote:null,'published_at'=>$status==='published'?now():null]);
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
        // Only the originally approved organization and active publisher may resume.
        if ($page->provider!=='linkedin' || !$actor?->isActiveAccount() || !AdminAccess::can($actor,'social-publishing')
            || !$page->connected() || !$current->attempted_at || $current->attempted_at->lte(now()->subDay())) {
            $query()->update(['status'=>'rejected']);
            return 'rejected';
        }
        $token=$page->access_token;
        try {
            $this->provider->verify('linkedin',$page->page_id,$token);
            $state=$this->provider->linkedinVideoState($page->page_id,$token,$asset);
        } catch (Throwable) { $query()->update(['updated_at'=>now()]); return 'processing'; }
        if ($state==='failed') {
            $query()->update(['status'=>'rejected']);
            return 'rejected';
        }
        if ($state!=='ready') { $query()->update(['updated_at'=>now()]); return 'processing'; }
        $claimed=DB::transaction(function () use ($current,$page,$token,$asset): bool {
            $locked=SocialPublishingPost::lockForUpdate()->findOrFail($current->id);
            if ($locked->status!=='processing' || $locked->video_asset_id!==$asset || $locked->revision()!==$current->revision()) return false;
            $fresh=SocialPublishingPage::lockForUpdate()->findOrFail($page->id);
            $user=User::find($locked->published_by);
            if (!$fresh->connected() || !hash_equals($token,$fresh->access_token) || !$user?->isActiveAccount()
                || !AdminAccess::can($user,'social-publishing') || !config('social-publishing.enabled')
                || !$locked->attempted_at || $locked->attempted_at->lte(now()->subDay())) return false;
            // Commit the one-time public write claim BEFORE contacting the provider.
            $locked->update(['status'=>'publishing']);
            return true;
        },3);
        if (!$claimed) return 'skipped';
        try { [$status,$remote]=$this->provider->publishPreparedLinkedInVideo($page->page_id,$token,$current->body,$asset); }
        catch (Throwable) { $status='uncertain'; $remote=null; }
        SocialPublishingPost::whereKey($current->id)->where('status','publishing')->update([
            'status'=>$status,'remote_id'=>$remote,'published_at'=>$status==='published'?now():null,
        ]);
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
