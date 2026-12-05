<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SocialPageOAuth
{
    public static function settings(string $provider): array
    {
        abort_unless(in_array($provider, ['facebook', 'linkedin', 'linkedin-member'], true), 404);
        return (array) config('social-page-oauth.'.$provider, []);
    }

    public static function available(string $provider): bool
    {
        $c = self::settings($provider);
        $url = parse_url((string) ($c['redirect_uri'] ?? ''));
        return ($provider === 'linkedin-member' ? ($c['enabled'] ?? false) : config('social-page-oauth.enabled')) && !blank($c['client_id'] ?? null)
            && !blank($c['client_secret'] ?? null) && ($url['scheme'] ?? '') === 'https'
            && !empty($url['host'])
            && !isset($url['user']) && !isset($url['pass']) && !isset($url['query']) && !isset($url['fragment'])
            && ($url['path'] ?? '') === '/dashboard/social-media/oauth/'.$provider.'/callback';
    }

    private function facebook(): string
    {
        $version = (string) config('social-publishing.facebook_version');
        if (!preg_match('/\Av[0-9]{1,3}\.[0-9]{1,2}\z/', $version)) throw new RuntimeException('Invalid API version.');
        return 'https://graph.facebook.com/'.$version;
    }

    private function http()
    {
        return Http::acceptJson()->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects'=>false]);
    }

    public function authorizationUrl(string $provider, string $state): string
    {
        $c = self::settings($provider);
        $base = $provider === 'facebook'
            ? str_replace('graph.facebook.com','www.facebook.com',$this->facebook()).'/dialog/oauth'
            : 'https://www.linkedin.com/oauth/v2/authorization';
        return $base.'?'.http_build_query([
            'client_id'=>$c['client_id'], 'redirect_uri'=>$c['redirect_uri'],
            'response_type'=>'code','state'=>$state,
            'scope'=>match ($provider) {
                'facebook' => 'pages_show_list,pages_read_engagement,pages_manage_posts',
                'linkedin-member' => 'openid profile w_member_social',
                default => 'rw_organization_admin w_organization_social',
            },
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private function token($response, string $provider): string
    {
        SocialPageConnectionFailure::check($response, $provider);
        $token = $response->json('access_token');
        if (!$response->successful() || !is_string($token) || !preg_match('/\A[\x21-\x7E]{1,8192}\z/', $token)) {
            throw new RuntimeException('Authorization exchange failed.');
        }
        return $token;
    }

    private function linkedin(string $token)
    {
        $version = (string) config('social-publishing.linkedin_version');
        if (!preg_match('/\A20[0-9]{2}(0[1-9]|1[0-2])\z/', $version)) throw new RuntimeException('Invalid API version.');
        return $this->http()->withToken($token)->withHeaders(['Linkedin-Version'=>$version,'X-Restli-Protocol-Version'=>'2.0.0']);
    }

    public function discover(string $provider, string $code): array
    {
        $c = self::settings($provider);
        $params = ['client_id'=>$c['client_id'],'client_secret'=>$c['client_secret'],'redirect_uri'=>$c['redirect_uri'],'code'=>$code];
        $pages = [];
        if ($provider === 'facebook') {
            $short = $this->token($this->http()->get($this->facebook().'/oauth/access_token',$params), 'facebook');
            $long = $this->token($this->http()->get($this->facebook().'/oauth/access_token',[
                'grant_type'=>'fb_exchange_token','client_id'=>$c['client_id'],'client_secret'=>$c['client_secret'],'fb_exchange_token'=>$short,
            ]), 'facebook');
            return $this->discoverFacebookUserToken($long);
        } else {
            $res = $this->http()->asForm()->post('https://www.linkedin.com/oauth/v2/accessToken',$params+['grant_type'=>'authorization_code']);
            $token = $this->token($res, 'linkedin');
            $seconds = filter_var($res->json('expires_in'), FILTER_VALIDATE_INT);
            if (!$seconds || $seconds<=0 || $seconds>31536000) throw new RuntimeException('Invalid token expiry.');
            $expiry=now()->addSeconds($seconds)->getTimestamp();
            if ($provider === 'linkedin-member') {
                $scope = $res->json('scope');
                if ($scope !== null && (!is_string($scope) || array_diff(['openid','profile','w_member_social'], preg_split('/[\s,]+/', trim($scope)) ?: []))) {
                    throw new SocialPageConnectionFailure('permission');
                }
                $profile = app(LinkedInMemberPublishing::class)->identity($token);
                return [$profile + ['token'=>$token,'expires_at'=>$expiry]];
            }
            for ($start=0;$start<250;$start+=50) {
                $acl=$this->linkedin($token)->get('https://api.linkedin.com/rest/organizationAcls',['q'=>'roleAssignee','state'=>'APPROVED','start'=>$start,'count'=>50]);
                SocialPageConnectionFailure::check($acl, 'linkedin');
                if (!is_array($acl->json('elements'))) throw new SocialPageConnectionFailure('request');
                foreach ($acl->json('elements') as $role) {
                    if (!is_array($role) || ($role['state']??null)!=='APPROVED' || !in_array($role['role']??null,['ADMINISTRATOR','CONTENT_ADMINISTRATOR','CONTENT_ADMIN'],true)) continue;
                    $urn=$role['organizationTarget']??$role['organization']??'';
                    if (!is_string($urn) || !preg_match('/\Aurn:li:organization:([1-9][0-9]{0,29})\z/',$urn,$m) || isset($pages[$m[1]])) continue;
                    $id=$m[1];
                    $org=$this->linkedin($token)->get('https://api.linkedin.com/rest/organizations/'.$id);
                    $name=$org->json('localizedName');
                    if (!$org->successful() || (string)$org->json('id')!==$id || !is_string($name) || blank($name)) continue;
                    $pages[$id]=['id'=>$id,'name'=>mb_substr($name,0,255),'token'=>$token,'expires_at'=>$expiry];
                    if (count($pages)>=25) break 2;
                }
                if (count($acl->json('elements'))<50) break;
            }
        }
        return array_values($pages);
    }

    /** A temporary user token, already authorized by Meta, needs no local OAuth callback. */
    public function discoverFacebookUserToken(string $userToken): array
    {
        if (!preg_match('/\A[\x21-\x7E]{1,8192}\z/',$userToken)) throw new SocialPageConnectionFailure('token');
        $pages=[];
            $after = null;
            for ($i=0;$i<5;$i++) {
                $query = ['fields'=>'id,name,access_token,tasks','limit'=>50];
                if ($after !== null) $query['after']=$after;
                $res = $this->http()->withToken($userToken)->get($this->facebook().'/me/accounts',$query);
                SocialPageConnectionFailure::check($res, 'facebook');
                if (!is_array($res->json('data'))) throw new SocialPageConnectionFailure('request');
                foreach ($res->json('data') as $row) {
                    if (!is_array($row)) continue;
                    $id=(string)($row['id']??''); $token=$row['access_token']??null; $name=$row['name']??null;
                    if (!preg_match('/\A[1-9][0-9]{0,29}\z/',$id) || !is_string($token) || !preg_match('/\A[\x21-\x7E]{1,8192}\z/',$token)
                        || !is_string($name) || blank($name) || !is_array($row['tasks']??null)
                        || !array_intersect($row['tasks'],['CREATE_CONTENT','MANAGE','PROFILE_PLUS_CREATE_CONTENT','PROFILE_PLUS_FULL_CONTROL'])) continue;
                    $pages[$id]=['id'=>$id,'name'=>mb_substr($name,0,255),'token'=>$token,'expires_at'=>null];
                    if (count($pages)>=50) break 2;
                }
                $next=$res->json('paging.cursors.after');
                if (!$res->json('paging.next') || !is_string($next) || strlen($next)>2048 || $next===$after) break;
                $after=$next;
            }
        return array_values($pages);
    }
}
