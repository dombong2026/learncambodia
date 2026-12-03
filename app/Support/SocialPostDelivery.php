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
            if (!$user?->isActiveAccount() || !AdminAccess::can($user,'social-publishing') || !$page->connected()) {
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
        if (!$fresh?->connected() || !hash_equals($token,$fresh->access_token) || !config('social-publishing.enabled')) {
            $post->update(['status'=>'rejected']);
            return 'rejected';
        }
        try { [$status,$remote] = $this->provider->publish($page->provider,$page->page_id,$token,$body,$photos,$video); }
        catch (Throwable) { $status='uncertain'; $remote=null; }
        $post->update(['status'=>$status,'remote_id'=>$remote,'published_at'=>$status==='published'?now():null]);
        return $status;
    }
}
