<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Response;
use RuntimeException;

/** Self-service Share on LinkedIn only; never use an organization author. */
final class LinkedInMemberPublishing
{
    private ?array $failure = null;

    public function failureDetails(): ?array { return $this->failure; }

    private function rememberFailure(string $stage, string $message, ?Response $response = null): void
    {
        // Never retain provider response bodies, signed URLs, exception messages or credentials.
        $this->failure=['stage'=>$stage,'message'=>$message];
        if ($response) $this->failure['http_status']=$response->status();
    }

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
        $this->failure=null;
        if (!config('social-publishing.enabled') || !config('social-publishing.linkedin_member_enabled')
            || !self::validId($id) || $video !== null || count($photos)>1
            || ($photos && !config('social-publishing.linkedin_member_images_enabled'))) return ['rejected',null];

        $share = ['shareCommentary'=>['text'=>$body], 'shareMediaCategory'=>'NONE'];
        if ($photos) {
            // Only unpublished assets are created here. An upload failure must not create a text-only post.
            try {
                $asset = $this->uploadImage($id,$token,$photos[0]);
            } catch (\Throwable) {
                return ['rejected',null];
            }
            $share['shareMediaCategory']='IMAGE';
            $share['media']=[['status'=>'READY','media'=>$asset]];
        }
        // Preserve the verified self-service text endpoint and response classification.
        $response = $this->http($token)->withHeaders(['X-Restli-Protocol-Version'=>'2.0.0'])
            ->post('https://api.linkedin.com/v2/ugcPosts', [
                'author'=>'urn:li:person:'.$id,
                'lifecycleState'=>'PUBLISHED',
                'specificContent'=>['com.linkedin.ugc.ShareContent'=>$share],
                'visibility'=>['com.linkedin.ugc.MemberNetworkVisibility'=>'PUBLIC'],
            ]);
        $remote = $response->header('x-restli-id');
        if ($response->status()===201 && is_string($remote)
            && preg_match('/\Aurn:li:(share|ugcPost):[0-9]+\z/', $remote)) return ['published',$remote];
        $this->rememberFailure('feed_publish','LinkedIn did not return a confirmed member post ID.',$response);
        // A missing receipt or unexpected response must never trigger a duplicate write.
        return [in_array($response->status(),[400,401,403,404,422],true)?'rejected':'uncertain',null];
    }

    private function uploadImage(string $id,string $token,array $photo): string
    {
        $this->rememberFailure('photo_snapshot','The saved LinkedIn photo failed its integrity check.');
        $bytes=app(SocialPostPhotos::class)->bytes($photo);
        $this->rememberFailure('photo_upload','LinkedIn image registration did not complete.');
        $init=$this->http($token)->withHeaders(['X-Restli-Protocol-Version'=>'2.0.0'])
            ->post('https://api.linkedin.com/v2/assets?action=registerUpload',[
                'registerUploadRequest'=>[
                    'owner'=>'urn:li:person:'.$id,
                    'recipes'=>['urn:li:digitalmediaRecipe:feedshare-image'],
                    'serviceRelationships'=>[['relationshipType'=>'OWNER','identifier'=>'urn:li:userGeneratedContent']],
                    'supportedUploadMechanism'=>['SYNCHRONOUS_UPLOAD'],
                ],
            ]);
        $this->rememberFailure('photo_upload','LinkedIn image registration returned an invalid or unsuccessful response.',$init);
        $asset=$init->json('value.asset');
        $mechanism=$init->json('value.uploadMechanism');
        $upload=is_array($mechanism) ? ($mechanism['com.linkedin.digitalmedia.uploading.MediaUploadHttpRequest']??null) : null;
        $url=is_array($upload) ? ($upload['uploadUrl']??null) : null;
        $parts=is_string($url) && strlen($url)<=8192 ? parse_url($url) : false;
        if (!$init->successful() || !is_string($asset) || !preg_match('/\\Aurn:li:digitalmediaAsset:([A-Za-z0-9_-]{1,128})\\z/',$asset,$match)
            || !$parts || ($parts['scheme']??'')!=='https' || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['port']) || isset($parts['fragment'])) throw new RuntimeException('Image registration failed.');
        $prefix=match ($parts['host']??'') {
            'api.linkedin.com'=>'/mediaUpload/',
            'www.linkedin.com'=>'/dms-uploads/',
            default=>null,
        };
        $this->rememberFailure('photo_upload','LinkedIn returned an unsupported image upload destination.',$init);
        $path=$parts['path']??'';
        $legacy=$prefix!==null && $path===$prefix.$match[1].'/feedshare-uploadedImage/0';
        // Actual member registration response (2026-12-05): two opaque path segments,
        // exact asset identifier at its designated position, and synchronous image route.
        $modern=($parts['host']??'')==='www.linkedin.com'
            && preg_match('~\A/dms-uploads/sp/sync/[A-Za-z0-9_-]{1,256}/'.preg_quote($match[1],'~').'/uploaded-image/[A-Za-z0-9_-]{1,256}/0\z~',$path);
        if (!$legacy && !$modern) throw new RuntimeException('Invalid image upload URL.');
        parse_str($parts['query']??'',$query);
        // Require synchronous processing; do not depend on additional read permissions.
        $this->rememberFailure('photo_upload','LinkedIn did not provide synchronous image processing.',$init);
        if (($query['sync']??null)!=='1') throw new RuntimeException('Synchronous image upload unavailable.');
        $this->rememberFailure('photo_upload','LinkedIn binary image upload did not complete.');
        $response=$this->http($token)->timeout(45)->withHeaders(['media-type-family'=>'STILLIMAGE'])
            ->withBody($bytes,$photo['mime'])->put($url);
        if (!$response->successful() || $response->status()===202) {
            $this->rememberFailure('photo_upload','LinkedIn did not confirm binary image upload.',$response);
            throw new RuntimeException('Image upload not confirmed.');
        }
        $this->failure=null;
        return $asset;
    }
}
