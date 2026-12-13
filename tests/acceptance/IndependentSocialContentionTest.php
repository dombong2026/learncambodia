<?php

namespace Tests\Acceptance;

use App\Models\McpOAuthUser;
use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use App\Support\McpOAuthDraftScopePolicy;
use App\Support\McpOAuthIndependentSocialClient as Social;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use IndependentSocialContentionFixture as Fixture;

require_once __DIR__.'/IndependentSocialContentionFixture.php';

final class IndependentSocialContentionTest extends TestCase
{
    protected function setUp(): void
    {
        Fixture::guard();
        parent::setUp();
        Fixture::databaseGuard();
        $this->withoutVite();
    }

    public function test_real_signed_independent_dispatcher_contention(): void
    {
        // No RefreshDatabase transaction: separate workers need committed fixture rows.
        // The dedicated CI job provisions a fresh disposable database beforehand.
        $this->assertSame(0,DB::transactionLevel());
        $this->assertSame(0,SocialPublishingPost::count());
        $this->assertSame(0,DB::table('oauth_access_tokens')->count());
        $actor=User::factory()->create(['role'=>User::ROLE_ADMIN,'email_verified_at'=>now()]);
        $actor->forceFill(['two_factor_secret'=>encrypt('TEST-ONLY-BASE32-SECRET'),'two_factor_confirmed_at'=>now()])->save();
        $owner=McpOAuthUser::query()->findOrFail($actor->id);
        $make=fn ($name,$callback)=>(string) app(ClientRepository::class)->createAuthorizationCodeGrantClient(
            name:$name,redirectUris:[$callback],confidential:false,user:$owner)->getKey();
        $legacy=$make('Legacy fixture',Fixture::LEGACY_CALLBACK);
        $social=$make('Independent fixture',Fixture::SOCIAL_CALLBACK);
        $this->assertNotSame($legacy,$social);
        Fixture::configure($legacy,$social);

        $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
        $this->assertNotFalse($key);
        $this->assertTrue(openssl_pkey_export($key,$private));
        $details=openssl_pkey_get_details($key);
        $this->assertIsArray($details);
        config()->set(['passport.private_key'=>$private,'passport.public_key'=>$details['key']]);
        $context=['legacy'=>$legacy,'social'=>$social,'verification_key'=>$details['key']];

        // Reuse the accepted browser consent, PKCE and token exchange sequence.
        $issue=function (array $scopes,bool $independent) use ($actor,$legacy,$social): string {
            $client=$independent?$social:$legacy;
            $callback=$independent?Fixture::SOCIAL_CALLBACK:Fixture::LEGACY_CALLBACK;
            $resource=$independent?Social::RESOURCE:Fixture::LEGACY;
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization'=>'']);
            $this->actingAs($actor,'web')->withSession(['auth.password_confirmed_at'=>time()]);
            $verifier=bin2hex(random_bytes(32));
            $state=bin2hex(random_bytes(16));
            $query=['client_id'=>$client,'redirect_uri'=>$callback,'response_type'=>'code',
                'scope'=>implode(' ',$scopes),'state'=>$state,'code_challenge_method'=>'S256',
                'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),
                'resource'=>$resource];
            $consent=$this->get('/mcp/oauth/authorize?'.http_build_query($query))->assertOk();
            $this->assertSame(1,preg_match('/name="auth_token" value="([^"]+)"/',$consent->getContent(),$matches));
            $this->assertSame(1,preg_match('/name="_token" value="([^"]+)"/',$consent->getContent(),$csrf));
            $approved=$this->post('/mcp/oauth/authorize',['state'=>$state,'client_id'=>$client,
                'auth_token'=>$matches[1],'_token'=>$csrf[1]])->assertRedirect();
            parse_str(parse_url($approved->headers->get('Location'),PHP_URL_QUERY)??'',$params);
            $this->assertSame($state,$params['state']??null);
            return $this->postJson('/api/mcp/oauth/token',['grant_type'=>'authorization_code','client_id'=>$client,
                'code'=>$params['code'],'redirect_uri'=>$callback,'code_verifier'=>$verifier,'resource'=>$resource])
                ->assertOk()->json('access_token');
        };
        $educational=array_values(array_diff(array_keys(McpOAuthDraftScopePolicy::scopes()),array_slice(Social::SCOPES,1)));
        $this->assertCount(10,$educational);
        $education=$issue($educational,false);
        $foreign=$issue(Social::SCOPES,false);
        $a=$issue(Social::SCOPES,true);
        $b=$issue(Social::SCOPES,true);
        $this->assertNotSame($a,$b);
        $catalog=$this->rpc($education,'tools/list',[],'/api/mcp/oauth')->assertOk()->json('result.tools');
        $this->assertCount(54,$catalog);
        $this->rpc($a,'tools/list')->assertOk()->assertJsonPath('result.tools',array_slice($catalog,44));
        $this->rpc($a,'tools/list',[],'/api/mcp/oauth')->assertForbidden();
        $this->rpc($education,'tools/list')->assertForbidden();

        $page=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Contention fixture',
            'access_token'=>'isolated-fixture','verified_at'=>now(),'connected_by'=>$actor->id]);
        $rows=$this->selection($actor,$page,2);
        $first=$this->approve($actor,$a,$rows);
        $second=$this->approve($actor,$b,[$rows[0]]);
        $this->socialCall($b,'schedule_social_posts',['approval_code'=>$first['code']])
            ->assertJsonPath('result.structuredContent.http_status',403);
        $this->assertDatabaseMissing('mcp_oauth_draft_receipts',['id'=>$first['id']]);
        $r=$this->race($actor,$context,[[$a,$first['code']],[$b,$second['code']],[$foreign,$first['code']]]);
        $statuses=array_column($r,'status'); sort($statuses);
        $this->assertSame([200,409],$statuses);
        $winner=$r[0]['status']===200?0:1;
        $approvals=[$first,$second]; $tokens=[$a,$b];
        $won=$approvals[$winner]; $lost=$approvals[1-$winner];
        $this->assertSame($won['id'],$r[$winner]['receipt']);
        $this->assertFalse($r[$winner]['replayed']);
        $this->assertTrue($r[1-$winner]['error']);
        $this->assertSame($winner===0?2:1,SocialPublishingPost::where('status','scheduled')->count());
        foreach ($rows as $i=>$row) {
            $post=SocialPublishingPost::where('public_id',$row['post_id'])->firstOrFail();
            $scheduled=$i===0||$winner===0;
            $this->assertSame($scheduled?'scheduled':'draft',$post->status);
            if ($scheduled) {
                $this->assertSame($row['scheduled_at'],$post->scheduled_at->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'));
                $this->assertSame((string)$actor->id,(string)$post->published_by);
            } else {
                $this->assertNull($post->scheduled_at);
                $this->assertNull($post->published_by);
            }
        }
        $this->assertDatabaseHas('mcp_oauth_draft_receipts',['id'=>$won['id']]);
        $this->assertDatabaseMissing('mcp_oauth_draft_receipts',['id'=>$lost['id']]);
        $this->assertSame(1,$this->successCount());
        $this->socialCall($tokens[$winner],'schedule_social_posts',['approval_code'=>$won['code']])
            ->assertOk()->assertJsonPath('result.structuredContent.replayed',true)
            ->assertJsonPath('result.structuredContent.receipt_id',$won['id']);
        $this->assertSame(1,$this->successCount());

        $next=$this->selection($actor,$page,2);
        $same=$this->approve($actor,$a,$next);
        $before=SocialPublishingPost::where('status','scheduled')->count();
        $r=$this->race($actor,$context,[[$a,$same['code']],[$a,$same['code']],[$foreign,$same['code']]]);
        $this->assertSame([200,200],array_column($r,'status'));
        $this->assertSame(1,count(array_filter($r,fn ($x)=>$x['replayed']===true)));
        $this->assertSame(1,count(array_filter($r,fn ($x)=>$x['replayed']===false)));
        foreach ($r as $result) {
            $this->assertFalse($result['error']);
            $this->assertSame($same['id'],$result['receipt']);
        }
        $this->assertSame(1,DB::table('mcp_oauth_draft_receipts')->where('id',$same['id'])->count());
        $this->assertSame(2,$this->successCount());
        $this->assertSame($before+2,SocialPublishingPost::where('status','scheduled')->count());
        $this->assertSame(4,SocialPublishingPost::count());
        $this->assertSame(0,SocialPublishingPost::whereNotNull('attempted_at')->orWhereNotNull('published_at')->orWhereNotNull('remote_id')->count());
        $this->rpc($education,'tools/list',[],'/api/mcp/oauth')->assertOk()->assertJsonPath('result.tools',$catalog);
        Http::assertNothingSent();
        fwrite(STDOUT,"\nSIGNED_RESOURCE_CONTENTION=PASS\nOVERLAPPING_APPROVAL_ATOMICITY=PASS\nSINGLE_MUTATION_RECEIPT=PASS\nCONCURRENT_REPLAY=PASS\nCROSS_CLIENT_ISOLATION=PASS\nLEGACY_CATALOG=PASS\nNO_PROVIDER_OPERATIONS=PASS\n");
    }

    private function rpc(string $bearer,string $method,array $params=[],string $path=Fixture::PATH)
    {
        $this->app['auth']->forgetGuards();
        return $this->withToken($bearer)->postJson($path,['jsonrpc'=>'2.0','id'=>1,'method'=>$method,'params'=>$params]);
    }

    private function socialCall(string $bearer,string $name,array $args)
    {
        return $this->rpc($bearer,'tools/call',['name'=>$name,'arguments'=>$args]);
    }

    private function selection(User $actor,SocialPublishingPage $page,int $count): array
    {
        $rows=[];
        for ($i=0;$i<$count;$i++) {
            $post=SocialPublishingPost::create(['public_id'=>(string)Str::ulid(),'social_publishing_page_id'=>$page->id,
                'created_by'=>$actor->id,'body'=>'Disposable contention fixture '.$i,'status'=>'draft']);
            $rows[]=['post_id'=>$post->public_id,'expected_revision'=>$post->revision(),
                'scheduled_at'=>now()->addDay()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i')];
        }
        return $rows;
    }

    private function approve(User $actor,string $bearer,array $rows): array
    {
        $preview=$this->socialCall($bearer,'preview_social_post_schedule',['posts'=>$rows])
            ->assertOk()->assertJsonPath('result.isError',false)->json('result.structuredContent');
        $this->assertSame('approval_required',$preview['status']);
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization'=>'']);
        $this->actingAs($actor,'web')->withSession(['auth.password_confirmed_at'=>time()]);
        $url='/dashboard/social-media/mcp-schedule-approval/';
        $this->post($url.'review',['preview_code'=>$preview['preview_code']])->assertOk();
        $approved=$this->post($url.'approve',['preview_code'=>$preview['preview_code'],'confirm'=>'yes'])->assertOk();
        return ['id'=>$preview['preview_id'],'code'=>$approved->viewData('approval')];
    }

    private function successCount(): int
    {
        return DB::table('mcp_action_audits')->where('tool','schedule_social_posts')
            ->where('operation','UPDATE')->where('result','success')->count();
    }

    private function race(User $actor,array $context,array $requests): array
    {
        $dir=sys_get_temp_dir().'/smm7d5c-'.bin2hex(random_bytes(12));
        $this->assertTrue(mkdir($dir,0700));
        $workers=[];
        try {
            DB::beginTransaction();
            User::query()->lockForUpdate()->findOrFail($actor->id);
            foreach ($requests as $i=>[$bearer,$code]) {
                $p=new Process([PHP_BINARY,__DIR__.'/mcp-independent-social-worker.php'],base_path());
                $p->setTimeout(35);
                $p->setInput(json_encode($context+['barrier'=>$dir,'index'=>$i,'fixture_bearer'=>$bearer,
                    'approval'=>$code],JSON_THROW_ON_ERROR));
                $p->start();
                $workers[]=$p;
            }
            $deadline=microtime(true)+10;
            while (!is_file($dir.'/ready-0')||!is_file($dir.'/ready-1')||!is_file($dir.'/ready-2')) {
                foreach ($workers as $p) $this->assertTrue($p->isRunning(),'Worker exited before barrier.');
                if (microtime(true)>$deadline) $this->fail('Worker barrier timed out.');
                usleep(20000);
            }
            $ids=[(int)file_get_contents($dir.'/ready-0'),(int)file_get_contents($dir.'/ready-1')];
            $this->assertGreaterThan(0,min($ids));
            $this->assertNotSame($ids[0],$ids[1]);
            file_put_contents($dir.'/go','go');
            $deadline=microtime(true)+8;
            do {
                $this->assertTrue($workers[0]->isRunning()&&$workers[1]->isRunning(),'Contender exited before release.');
                $queries=DB::select('SELECT ID, INFO FROM information_schema.PROCESSLIST WHERE ID IN (?,?)',$ids);
                $waiting=array_filter($queries,fn ($q)=>is_string($q->INFO)&&preg_match('/\bfor\s+update\b/i',$q->INFO)
                    &&preg_match('/\b(users|oauth_clients)\b/i',$q->INFO));
                if (count($waiting)===2) break;
                if (microtime(true)>$deadline) $this->fail('Both MySQL locking queries were not observed.');
                usleep(30000);
            } while (true);
            while ($workers[2]->isRunning()) {
                if (microtime(true)>$deadline) $this->fail('Foreign client did not reject during contention.');
                usleep(20000);
            }
            $this->assertTrue($workers[2]->isSuccessful(),'Foreign worker failed.');
            $foreign=json_decode(trim($workers[2]->getOutput()),true,512,JSON_THROW_ON_ERROR);
            $this->assertSame(403,$foreign['http']);
            $this->assertNull($foreign['receipt']);
            DB::commit();
            $results=[];
            foreach (array_slice($workers,0,2) as $p) {
                $p->wait();
                $this->assertTrue($p->isSuccessful(),'Signed contention worker failed.');
                $results[]=json_decode(trim($p->getOutput()),true,512,JSON_THROW_ON_ERROR);
            }
            return $results;
        } finally {
            if (DB::transactionLevel()>0) DB::rollBack();
            foreach ($workers as $p) if ($p->isRunning()) $p->stop(1);
            foreach (glob($dir.'/*')?:[] as $file) unlink($file);
            rmdir($dir);
        }
    }
}
