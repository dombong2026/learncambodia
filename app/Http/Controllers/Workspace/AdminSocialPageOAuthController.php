<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\SocialPublishingPage;
use App\Support\PagePublishing;
use App\Support\SocialPageOAuth;
use App\Support\SocialPageConnectionFailure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class AdminSocialPageOAuthController extends Controller
{
    private const FLOW = 'social-page-oauth.flow';
    private const PICK = 'social-page-oauth.pick';

    private function confirmed(Request $request): void
    {
        abort_unless($request->user()->isActiveAccount()
            && time() - (int)$request->session()->get('auth.password_confirmed_at',0) < (int)config('auth.password_timeout',10800),403);
    }

    private function fail(?Throwable $error = null)
    {
        $fallback = 'Page authorization could not be completed. Please reconnect and check provider permissions.';
        return to_route('admin.social-media.connect')->withErrors(['connection'=>$error ? SocialPageConnectionFailure::safeMessage($error, $fallback) : $fallback])
            ->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }

    private function clearPick(Request $request): void
    {
        if ($key=$request->session()->pull(self::PICK)) Cache::forget($key);
    }

    public function start(Request $request, string $provider, SocialPageOAuth $oauth)
    {
        $this->confirmed($request);
        abort_unless(SocialPageOAuth::available($provider),404);
        $this->clearPick($request);
        $state=bin2hex(random_bytes(32));
        $request->session()->put(self::FLOW,['state'=>$state,'provider'=>$provider,'user'=>(string)$request->user()->id,'expires'=>now()->addMinutes(10)->timestamp]);
        try { $url=$oauth->authorizationUrl($provider,$state); }
        catch (Throwable) { $request->session()->forget(self::FLOW); return $this->fail(); }
        return redirect()->away($url)->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }

    public function discoverFacebook(Request $request, SocialPageOAuth $oauth)
    {
        $this->confirmed($request);
        $this->clearPick($request);
        $request->session()->forget(self::FLOW);
        // Password field intentionally avoids Laravel's default old-input flashing.
        $validator=Validator::make($request->only('password'),[
            'password'=>['required','string','max:8192','regex:/\A[\x21-\x7E]+\z/'],
        ]);
        if ($validator->fails()) return $this->fail(new SocialPageConnectionFailure('token'));
        try {
            $pages=$oauth->discoverFacebookUserToken($validator->validated()['password']);
            if (!$pages) return $this->fail(new SocialPageConnectionFailure('empty'));
            $this->savePick($request,'facebook',$pages,true);
        } catch (Throwable $error) { return $this->fail($error); }
        return to_route('admin.social-media.oauth.choose')->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }

    private function savePick(Request $request,string $provider,array $pages,bool $manual=false): void
    {
        $key='social-page-oauth:'.bin2hex(random_bytes(32));
        $pending=['provider'=>$provider,'user'=>(string)$request->user()->id,'expires'=>now()->addMinutes(10)->timestamp,'pages'=>$pages,'manual'=>$manual];
        Cache::put($key,Crypt::encryptString(json_encode($pending,JSON_THROW_ON_ERROR)),now()->addMinutes(10));
        $this->clearPick($request);
        $request->session()->put(self::PICK,$key);
    }

    public function callback(Request $request, string $provider, SocialPageOAuth $oauth)
    {
        $this->confirmed($request);
        abort_unless(SocialPageOAuth::available($provider),404);
        $flow=$request->session()->pull(self::FLOW);
        $state=$request->query('state');
        $code=$request->query('code');
        if (!is_array($flow) || $flow['provider']!==$provider || $flow['user']!==(string)$request->user()->id
            || $flow['expires']<=now()->timestamp || !is_string($state) || !hash_equals($flow['state'],$state)
            || $request->has('error') || !is_string($code) || !preg_match('/\A[\x21-\x7E]{1,4096}\z/',$code)) return $this->fail();
        try {
            $pages=$oauth->discover($provider,$code);
            if (!$pages) return $this->fail(new SocialPageConnectionFailure('empty'));
            $this->savePick($request,$provider,$pages);
        } catch (Throwable $error) { return $this->fail($error); }
        return to_route('admin.social-media.oauth.choose')->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }

    private function pending(Request $request, bool $consume=false): ?array
    {
        $key=$consume ? $request->session()->pull(self::PICK) : $request->session()->get(self::PICK);
        if (!is_string($key)) return null;
        try {
            $encrypted=$consume ? Cache::pull($key) : Cache::get($key);
            if (!is_string($encrypted)) return null;
            $data=json_decode(Crypt::decryptString($encrypted),true,512,JSON_THROW_ON_ERROR);
            if ($data['user']!==(string)$request->user()->id || $data['expires']<=now()->timestamp
                || (!(($data['manual']??false)===true && $data['provider']==='facebook') && !SocialPageOAuth::available($data['provider']))) return null;
            return $data;
        } catch (Throwable) { return null; }
    }

    public function choose(Request $request)
    {
        $this->confirmed($request);
        $data=$this->pending($request);
        if (!$data) return $this->fail();
        $pages=array_map(fn($page)=>['id'=>$page['id'],'name'=>$page['name']],$data['pages']);
        return response()->view('workspace.admin.social-media.oauth-choose',['provider'=>$data['provider'],'pages'=>$pages])
            ->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }

    public function save(Request $request, PagePublishing $publishing)
    {
        $this->confirmed($request);
        $data=$this->pending($request,true);
        if (!$data) return $this->fail();
        $member=$data['provider']==='linkedin-member';
        $validated=$request->validate(['page_ids'=>['required','array','min:1',$member?'max:1':'max:10'],'page_ids.*'=>['required','string','distinct',$member?'regex:/\A[A-Za-z0-9_-]{1,40}\z/':'regex:/\A[1-9][0-9]{0,29}\z/']]);
        $selected=array_values(array_filter($data['pages'],fn($page)=>in_array($page['id'],$validated['page_ids'],true)));
        if (count($selected)!==count($validated['page_ids'])) return $this->fail();
        try {
            foreach ($selected as &$page) {
                if ($page['expires_at']!==null && $page['expires_at']<=now()->timestamp) return $this->fail();
                $page['name']=$publishing->verify($data['provider'],$page['id'],$page['token']);
            }
            unset($page);
            DB::transaction(function () use ($selected,$data,$request): void {
                foreach ($selected as $page) {
                    $identity=['provider'=>$data['provider'],'page_id'=>$page['id']];
                    if ($data['provider']==='linkedin-member') {
                        // The first authorizing administrator owns the profile; never transfer ownership.
                        $existing=SocialPublishingPage::firstOrCreate($identity,['name'=>$page['name'],'connected_by'=>$request->user()->id]);
                        $existing=SocialPublishingPage::lockForUpdate()->findOrFail($existing->id);
                        abort_unless($existing->manageableBy($request->user()->id) && hash_equals($existing->page_id,$page['id']),403);
                        $existing->update(['name'=>$page['name'],'access_token'=>$page['token'],'verified_at'=>now(),
                            'token_expires_at'=>now()->setTimestamp($page['expires_at'])]);
                        continue;
                    }
                    SocialPublishingPage::updateOrCreate($identity,[
                        'name'=>$page['name'],'access_token'=>$page['token'],'verified_at'=>now(),'connected_by'=>$request->user()->id,
                        'token_expires_at'=>$page['expires_at']===null ? null : now()->setTimestamp($page['expires_at']),
                    ]);
                }
            },3);
        } catch (Throwable $error) { return $this->fail($error); }
        return to_route('admin.social-media.index')->with('status',$member?'LinkedIn personal profile connected. Nothing has been published.':count($selected).' Page connection(s) verified. Nothing has been published.');
    }
}
