<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Self-service Share on LinkedIn only; never use an organization author. */
final class LinkedInMemberPublishing
{
    public static function validId(string $id): bool
    {
        // OIDC subject is opaque, case-sensitive and never taken from a submitted profile URL.
        return (bool) preg_match('/\A[A-Za-z0-9_-]{1,40}\z/', $id);
    }

    private function http(string $token)
    {
        return Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(20)
            ->withOptions(['allow_redirects'=>false]);
    }

    public function identity(string $token): array
    {
        $response = $this->http($token)->get('https://api.linkedin.com/v2/userinfo');
        SocialPageConnectionFailure::check($response, 'linkedin');
        $id = $response->json('sub');
        $name = $response->json('name');
        if (!is_string($id) || !self::validId($id) || !is_string($name) || blank($name)) {
            throw new RuntimeException('Member identity could not be verified.');
        }
        return ['id'=>$id,'name'=>mb_substr($name,0,255)];
    }

    public function verify(string $id, string $token): string
    {
        $profile = $this->identity($token);
        if (!self::validId($id) || !hash_equals($id,$profile['id'])) {
            throw new RuntimeException('Member identity mismatch.');
        }
        return $profile['name'];
    }

    public function publish(string $id, string $token, string $body, array $photos, ?array $video): array
    {
        if (!config('social-publishing.enabled') || !config('social-publishing.linkedin_member_enabled')
            || !self::validId($id) || $photos || $video !== null) return ['rejected',null];

        // The self-service Share on LinkedIn guide documents this endpoint with w_member_social.
        // Links in the text are supported; rich media is intentionally deferred.
        $response = $this->http($token)->withHeaders(['X-Restli-Protocol-Version'=>'2.0.0'])
            ->post('https://api.linkedin.com/v2/ugcPosts', [
                'author'=>'urn:li:person:'.$id,
                'lifecycleState'=>'PUBLISHED',
                'specificContent'=>['com.linkedin.ugc.ShareContent'=>[
                    'shareCommentary'=>['text'=>$body],
                    'shareMediaCategory'=>'NONE',
                ]],
                'visibility'=>['com.linkedin.ugc.MemberNetworkVisibility'=>'PUBLIC'],
            ]);
        $remote = $response->header('x-restli-id');
        if ($response->status()===201 && is_string($remote)
            && preg_match('/\Aurn:li:(share|ugcPost):[0-9]+\z/', $remote)) return ['published',$remote];
        // A missing receipt or unexpected response must never trigger a duplicate write.
        return [in_array($response->status(),[400,401,403,404,422],true)?'rejected':'uncertain',null];
    }
}
