<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class PagePublishing
{
    private ?array $failure = null;

    /** Diagnostic metadata is application-owned text and bounded numeric provider codes only. */
    public function failureDetails(): ?array { return $this->failure; }

    private function rememberFailure(string $stage, string $message, ?Response $response = null): void
    {
        $this->failure = ['stage'=>$stage,'message'=>$message];
        if ($response) {
            $this->failure['http_status']=$response->status();
            foreach (['code','error_subcode'] as $key) {
                $value=$response->json('error.'.$key);
                if (is_int($value) && $value>=0 && $value<=2147483647) $this->failure[$key]=$value;
            }
        }
    }

    private function responseFailure(string $stage, Response $response, string $fallback): void
    {
        try { SocialPageConnectionFailure::check($response,'facebook'); }
        catch (SocialPageConnectionFailure $failure) {
            $fallback=$failure->guidance();
        }
        $this->rememberFailure($stage,$fallback,$response);
    }

    private function client(string $provider, string $token): PendingRequest
    {
        $client = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects' => false]);
        if ($provider === 'linkedin') {
            $version = (string) config('social-publishing.linkedin_version');
            if (!preg_match('/\A20[0-9]{2}(0[1-9]|1[0-2])\z/', $version)) throw new RuntimeException('Invalid API version.');
            return $client->withHeaders(['Linkedin-Version' => $version, 'X-Restli-Protocol-Version' => '2.0.0']);
        }
        return $client;
    }

    private function facebook(): string
    {
        $version = (string) config('social-publishing.facebook_version');
        if (!preg_match('/\Av[0-9]{1,3}\.[0-9]{1,2}\z/', $version)) throw new RuntimeException('Invalid API version.');
        return 'https://graph.facebook.com/'.$version;
    }

    private function assertPage(string $provider, string $id): void
    {
        if (!in_array($provider, ['facebook', 'linkedin'], true) || !preg_match('/\A[1-9][0-9]{0,29}\z/', $id)) {
            throw new RuntimeException('Invalid Page destination.');
        }
    }

    public function verify(string $provider, string $id, string $token): string
    {
        if ($provider==='linkedin-member') return app(LinkedInMemberPublishing::class)->verify($id,$token);
        $this->assertPage($provider, $id);
        $http = $this->client($provider, $token);
        if ($provider === 'facebook') {
            // A member token resolves to the member, not this Page; category is a Page field.
            $response = $http->get($this->facebook().'/me', ['fields' => 'id,name,category']);
            SocialPageConnectionFailure::check($response, 'facebook');
            if ((string) $response->json('id') !== $id || !is_string($response->json('category')) || blank($response->json('category')) || !is_string($response->json('name')) || blank($response->json('name'))) {
                throw new SocialPageConnectionFailure('identity');
            }
            return mb_substr($response->json('name'), 0, 255);
        }
        $urn = 'urn:li:organization:'.$id;
        $authorized = false;
        // Never follow a provider-supplied URL. Use a bounded, fixed-host finder.
        for ($start = 0; $start < 500; $start += 50) {
            $response = $http->get('https://api.linkedin.com/rest/organizationAcls', ['q' => 'roleAssignee', 'state' => 'APPROVED', 'start' => $start, 'count' => 50]);
            SocialPageConnectionFailure::check($response, 'linkedin');
            if (!is_array($response->json('elements'))) throw new SocialPageConnectionFailure('request');
            foreach ($response->json('elements') as $role) {
                if (($role['organizationTarget'] ?? $role['organization'] ?? null) === $urn
                    && ($role['state'] ?? null) === 'APPROVED'
                    && in_array($role['role'] ?? null, ['ADMINISTRATOR', 'CONTENT_ADMINISTRATOR', 'CONTENT_ADMIN'], true)) {
                    $authorized = true;
                    break 2;
                }
            }
            if (count($response->json('elements')) < 50) break;
        }
        if (!$authorized) throw new SocialPageConnectionFailure('role');
        $organization = $http->get('https://api.linkedin.com/rest/organizations/'.$id);
        SocialPageConnectionFailure::check($organization, 'linkedin');
        if ((string) $organization->json('id') !== $id || !is_string($organization->json('localizedName')) || blank($organization->json('localizedName'))) {
            throw new SocialPageConnectionFailure('name');
        }
        return mb_substr($organization->json('localizedName'), 0, 255);
    }

    private function linkedInImage(string $id, string $token, string $data, string $mime): string
    {
        $owner = 'urn:li:organization:'.$id;
        $response = $this->client('linkedin', $token)->post('https://api.linkedin.com/rest/images?action=initializeUpload', ['initializeUploadRequest'=>['owner'=>$owner]]);
        $url = $response->json('value.uploadUrl');
        $urn = $response->json('value.image');
        $parts = is_string($url) ? parse_url($url) : false;
        if (!$response->successful() || !is_string($urn) || !preg_match('/\Aurn:li:image:[A-Za-z0-9_-]+\z/', $urn)
            || !$parts || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'www.linkedin.com'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || isset($parts['port'])
            || !str_starts_with($parts['path'] ?? '', '/dms-uploads/')) throw new RuntimeException('Image upload initialization failed.');
        $upload = Http::withToken($token)->connectTimeout(5)->timeout(45)->withOptions(['allow_redirects'=>false])->withBody($data,$mime)->put($url);
        if (!$upload->successful()) throw new RuntimeException('Image upload failed.');
        // Processing is asynchronous; bounded polling, no repeated post creation.
        for ($i=0;$i<4;$i++) {
            $asset = $this->client('linkedin',$token)->get('https://api.linkedin.com/rest/images/'.rawurlencode($urn));
            if ($asset->successful() && $asset->json('owner') === $owner && $asset->json('status') === 'AVAILABLE') return $urn;
            if ($asset->json('status') === 'PROCESSING_FAILED') break;
            if ($i < 3 && !app()->environment('testing')) sleep(1);
        }
        throw new RuntimeException('Image not ready.');
    }

    private function linkedInVideo(string $id, string $token, string $bytes): ?string
    {
        $owner='urn:li:organization:'.$id;
        $size=strlen($bytes);
        $init=$this->client('linkedin',$token)->post('https://api.linkedin.com/rest/videos?action=initializeUpload',[
            'initializeUploadRequest'=>['owner'=>$owner,'fileSizeBytes'=>$size,'uploadCaptions'=>false,'uploadThumbnail'=>false],
        ]);
        $urn=$init->json('value.video'); $instructions=$init->json('value.uploadInstructions'); $uploadToken=$init->json('value.uploadToken');
        if (!$init->successful() || !is_string($urn) || !preg_match('/\Aurn:li:video:[A-Za-z0-9_-]+\z/',$urn)
            || !is_array($instructions) || !$instructions || count($instructions)>32 || !is_string($uploadToken) || strlen($uploadToken)>8192) throw new RuntimeException('Video initialization failed.');
        $next=0; $parts=[];
        // Validate the complete ordered partition before uploading any bytes.
        foreach ($instructions as $instruction) {
            $first=$instruction['firstByte']??null; $last=$instruction['lastByte']??null; $url=$instruction['uploadUrl']??null;
            $parsed=is_string($url)?parse_url($url):false;
            if (!is_int($first)||!is_int($last)||$first!==$next||$last<$first||$last>=$size
                || !$parsed || ($parsed['scheme']??'')!=='https'||($parsed['host']??'')!=='www.linkedin.com'
                || isset($parsed['user'])||isset($parsed['pass'])||isset($parsed['port'])||isset($parsed['fragment'])
                || !str_starts_with($parsed['path']??'','/dms-uploads/') || strlen($url)>8192) throw new RuntimeException('Invalid video upload instructions.');
            $next=$last+1;
        }
        if ($next!==$size) throw new RuntimeException('Incomplete video partition.');
        foreach ($instructions as $instruction) {
            // Signed upload URLs require no member bearer token.
            $upload=Http::connectTimeout(5)->timeout(30)->withOptions(['allow_redirects'=>false])
                ->withBody(substr($bytes,$instruction['firstByte'],$instruction['lastByte']-$instruction['firstByte']+1),'application/octet-stream')
                ->put($instruction['uploadUrl']);
            $etag=trim((string)$upload->header('ETag'),'"');
            if (!$upload->successful() || !preg_match('/\A[\x21-\x7E]{1,2048}\z/',$etag)) throw new RuntimeException('Video part upload failed.');
            $parts[]=$etag;
        }
        $final=$this->client('linkedin',$token)->post('https://api.linkedin.com/rest/videos?action=finalizeUpload',[
            'finalizeUploadRequest'=>['video'=>$urn,'uploadToken'=>$uploadToken,'uploadedPartIds'=>$parts],
        ]);
        if (!$final->successful()) throw new RuntimeException('Video finalization failed.');
        // Keep the finalized asset identifier so later checks never re-upload it.
        return $urn;
    }

    public function linkedinVideoState(string $id,string $token,string $urn): string
    {
        $this->assertPage('linkedin',$id);
        if (!preg_match('/\Aurn:li:video:[A-Za-z0-9_-]+\z/',$urn)) return 'failed';
        $asset=$this->client('linkedin',$token)->get('https://api.linkedin.com/rest/videos/'.rawurlencode($urn));
        if (!$asset->successful()) return 'pending';
        if ($asset->json('owner')!=='urn:li:organization:'.$id) return 'failed';
        return match ($asset->json('status')) {
            'AVAILABLE'=>'ready',
            'PROCESSING_FAILED'=>'failed',
            default=>'pending',
        };
    }

    public function publishPreparedLinkedInVideo(string $id,string $token,string $body,string $urn): array
    {
        $this->assertPage('linkedin',$id);
        if (!config('social-publishing.enabled') || !preg_match('/\Aurn:li:video:[A-Za-z0-9_-]+\z/',$urn)) throw new RuntimeException('Video publication unavailable.');
        $response=$this->client('linkedin',$token)->post('https://api.linkedin.com/rest/posts',[
            'author'=>'urn:li:organization:'.$id,'commentary'=>$body,'visibility'=>'PUBLIC',
            'distribution'=>['feedDistribution'=>'MAIN_FEED','targetEntities'=>[],'thirdPartyDistributionChannels'=>[]],
            'lifecycleState'=>'PUBLISHED','isReshareDisabledByAuthor'=>false,'content'=>['media'=>['id'=>$urn]],
        ]);
        $remote=$response->header('x-restli-id');
        if ($response->status()===201 && is_string($remote) && preg_match('/\Aurn:li:(share|ugcPost):[0-9]+\z/',$remote)) return ['published',$remote];
        return [in_array($response->status(),[400,401,403,404,422],true)?'rejected':'uncertain',null];
    }

    public function facebookVideoConfirmed(string $id,string $token,string $remote): bool
    {
        $this->assertPage('facebook',$id);
        if (!preg_match('/\A[0-9]{1,30}\z/',$remote)) return false;
        $response=$this->client('facebook',$token)->get($this->facebook().'/'.$remote,['fields'=>'id,from,published,status']);
        return $response->successful() && (string)$response->json('id')===$remote
            && (string)$response->json('from.id')===$id && $response->json('published')===true
            && $response->json('status.video_status')==='ready';
    }

    private function facebookVideo(string $id,string $token,string $body,string $bytes): array
    {
        // This call may publish: never repeat it after an ambiguous response.
        $response=$this->client('facebook',$token)->timeout(90)
            ->attach('source',$bytes,'video.mp4',['Content-Type'=>'video/mp4'])
            ->post(str_replace('graph.facebook.com','graph-video.facebook.com',$this->facebook()).'/'.$id.'/videos',['description'=>$body,'published'=>'true']);
        $remote=$response->json('id');
        if ($response->successful() && is_string($remote) && preg_match('/\A[0-9]{1,30}\z/',$remote)) {
            // Upload receipt alone does not establish that transcoding/publication succeeded.
            try {
                $status=$this->client('facebook',$token)->get($this->facebook().'/'.$remote,['fields'=>'id,published,status']);
                if ($status->successful() && (string)$status->json('id')===$remote && $status->json('published')===true && $status->json('status.video_status')==='ready') return ['published',$remote];
            } catch (\Throwable) {}
            return ['uncertain',$remote];
        }
        return [in_array($response->status(),[400,401,403,404,422],true)?'rejected':'uncertain',null];
    }

    public function publish(string $provider, string $id, string $token, string $body, array $photos = [], ?array $video = null): array
    {
        $this->failure=null;
        if ($provider==='linkedin-member') {
            $member=app(LinkedInMemberPublishing::class);
            try { return $member->publish($id,$token,$body,$photos,$video); }
            finally { $this->failure=$member->failureDetails(); }
        }
        $this->assertPage($provider, $id);
        if (!config('social-publishing.enabled')) throw new RuntimeException('Publishing disabled.');
        $http = $this->client($provider, $token);
        if (count($photos)>4) throw new RuntimeException('Too many photos.');
        $images = []; $videoUrn = null;
        if ($video !== null) {
            if ($photos) return ['rejected',null];
            try { $bytes=app(SocialPostVideo::class)->bytes($video); }
            catch (\Throwable) { return ['rejected',null]; }
            if ($provider==='facebook') return $this->facebookVideo($id,$token,$body,$bytes);
            try { $videoUrn=$this->linkedInVideo($id,$token,$bytes); }
            catch (\Throwable) { return ['rejected',null]; }
            if ($videoUrn===null) return ['rejected',null];
            try { $state=$this->linkedinVideoState($id,$token,$videoUrn); }
            catch (\Throwable) { $state='pending'; }
            if ($state==='failed') return ['rejected',null];
            if ($state!=='ready') return ['processing',$videoUrn];
            return $this->publishPreparedLinkedInVideo($id,$token,$body,$videoUrn);
        }
        $stage='photo_snapshot';
        try {
            foreach ($photos as $photo) {
                $stage='photo_snapshot';
                $bytes = app(SocialPostPhotos::class)->bytes($photo);
                $stage='photo_upload';
                if ($provider === 'facebook') {
                    $uploaded = $this->client('facebook',$token)->attach('source',$bytes,$photo['mime'] === 'image/png' ? 'photo.png' : 'photo.jpg',['Content-Type'=>$photo['mime']])->post($this->facebook().'/'.$id.'/photos',['published'=>'false']);
                    $asset = $uploaded->json('id');
                    if (!$uploaded->successful() || !is_string($asset) || !preg_match('/\A[0-9]+\z/',$asset)) {
                        $this->responseFailure('photo_upload',$uploaded,'Facebook did not return a valid unpublished photo ID.');
                        return ['rejected',null];
                    }
                    $images[] = $asset;
                } else {
                    $images[] = $this->linkedInImage($id,$token,$bytes,$photo['mime']);
                }
            }
        } catch (\Throwable) {
            $this->rememberFailure($stage,$stage==='photo_snapshot'?'The saved photo could not be read or failed its integrity check.':'The provider did not confirm the unpublished photo upload.');
            return ['rejected',null];
        } // only unpublished assets have been uploaded
        if ($provider === 'facebook') {
            $payload = ['message'=>$body];
            foreach ($images as $i=>$asset) $payload['attached_media['.$i.']'] = json_encode(['media_fbid'=>$asset],JSON_THROW_ON_ERROR);
            $response = $http->asForm()->post($this->facebook().'/'.$id.'/feed', $payload);
            $remote = $response->json('id');
            if ($response->successful() && is_string($remote) && preg_match('/\A'.preg_quote($id, '/').'_[0-9]+\z/', $remote)) return ['published', $remote];
            $this->responseFailure('feed_publish',$response,'Facebook did not return a confirmed Page post ID.');
        } else {
            $payload = [
                'author' => 'urn:li:organization:'.$id,
                'commentary' => $body, 'visibility' => 'PUBLIC',
                'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
                'lifecycleState' => 'PUBLISHED', 'isReshareDisabledByAuthor' => false,
            ];
            if (count($images) === 1) $payload['content'] = ['media'=>['id'=>$images[0]]];
            elseif ($images) $payload['content'] = ['multiImage'=>['images'=>array_map(fn ($id)=>['id'=>$id],$images)]];
            $response = $http->post('https://api.linkedin.com/rest/posts', $payload);
            $remote = $response->header('x-restli-id');
            if ($response->status() === 201 && is_string($remote) && preg_match('/\Aurn:li:(share|ugcPost):[0-9]+\z/', $remote)) return ['published', $remote];
        }
        // Do not expose provider bodies or blindly retry a potentially accepted post.
        return [in_array($response->status(), [400, 401, 403, 404, 422], true) ? 'rejected' : 'uncertain', null];
    }
}
