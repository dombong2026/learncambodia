#!/usr/bin/env python3
"""Pinned incremental social-manager preview. No migrations, publishing or scheduler invocation."""
import fcntl
import hashlib
import json
import os
from pathlib import Path
import shutil
import stat
import subprocess
import tempfile

REPO = 'dombong2026/learncambodia'
HEAD = '017d2b0113066d7e8633a7a010acb20ac3087740'
BASE = '9c3aa02177103bee75183b83cf8f8819e8fb0899'
SITE = Path('/www/wwwroot/learncambodia.com')
PHP = '/www/server/php/85/bin/php'
CRON = Path('/etc/cron.d/learncambodia-scheduler')
CONTROLLER = 'app/Http/Controllers/Workspace/AdminSocialPublishingController.php'
CSS = 'public/css/social-publishing.css'
INDEX = 'resources/views/workspace/admin/social-media/index.blade.php'
REVIEW = 'resources/views/workspace/admin/social-media/review.blade.php'
# Accepted prior blob IDs from the verified PR history; never overwrite unknown live files.
# New files first; controller, views and routes last.
MANIFEST = {
    'app/Support/SocialFeaturedPhoto.php': ([None], '5034f9463657a768b279168970b51d6f6a9c8f92', 'app/Support/SocialPostPhotos.php'),
    'app/Support/SocialPostPhotos.php': (['bf401d8b5637dae9b1a4870dcf6a187421f1d4f9'], 'f95d7ccd8813d99f68f0ecb6d82fb13270de62eb', None),
    'app/Http/Controllers/Workspace/SocialPublishingContentController.php': (['89f4986b0285f83fa5ae25f96b871c2213694a1b'], '6ebf5664d61d3234f9ea307a085e51d818a2a4ca', None),
    'resources/views/workspace/admin/social-media/tool-icon.blade.php': ([None], 'f896e194aff750e3b3c662cab1b3583bfa88344f', INDEX),
    'public/js/social-publishing-composer.js': (['2cc8815dd062c7fa2dbbd87d86d2254205a8db70','888547a80ee277771d853db6c4dc7f2b2a063544'], '45dea788bba57f6c9b849132d1473480e19f0379', None),
    'public/js/social-publishing-editor.js': (['c1a42908828879647df3dd3938e05a5bd244b216','635335a8460cafed65c2407ecaa5efa976a44202'], '8b7ef62462ad81fdd054325fe2f5792ca1c17bc1', None),
    CSS: (['ee4e76bbd2b2b4c0901b49be3a3c4cdec50a0517','872f234ec8544790166fe19b4e796c9bfedd9c5c'], '594f19d01e645440cb35c71556d4d55b736bf6f8', None),
    CONTROLLER: (['bf40f87f0ca51a5fd20fb891727a7fc624e302a8','65813c3bcd6b6f722ab52be9e5b6aafd5b21b981'], '28c397a9b91812bb6468a5275e961b94ab5ef37f', None),
    'resources/views/workspace/admin/social-media/composer.blade.php': (['28533892dbc9f7e8ccd3723692ebab2998266b65','f0f4a1f1aae3cc185848417b08f9f9db8d9c5fb4'], '0867a4bab8834afaf9728ce1d29c40233a70e014', None),
    'resources/views/workspace/admin/social-media/editor.blade.php': (['93ebfeeb5a9afdbf8779385aeec60f7ac369d052','9b250c6894b8c74a390f48e7b3553f6767fbac25'], '57043fb65c2c38e81eee2c2cdb9a7fa890a88e3d', None),
    INDEX: (['0365bc7440c5b56ae988e4bffc68eb2ae85396d9','de26936a21de5ce5c59de976d93fc5107b329c2c'], '393c65c4ed5a44911ae988b52eeb669666b66240', None),
    REVIEW: (['ecc19146e69efe88b65b33aa1d7297434888c302','b1102695d5041d3375d85d49b573cb54533391e4'], '7ef8582dfbb5f67fc2b667317c2fe553f724c443', None),
    'routes/admin-social-media.php': (['3bd4bbd6ee06f2307e715c8d81a024a4460a1515'], 'fe1e34a60f0a2dac7424e83749b169ddf627fa62', None),
}
SHARED = set()
NEW_ROUTES = {'admin.social-media.create':'dashboard/social-media/create','admin.social-media.posts.index':'dashboard/social-media/posts','admin.social-media.calendar':'dashboard/social-media/calendar','admin.social-media.destinations':'dashboard/social-media/destinations','admin.social-media.content.search':'dashboard/social-media/content-search','admin.social-media.media.search':'dashboard/social-media/media-search'}

def require(condition, message):
    if not condition:
        raise RuntimeError(message)

def blob(data):
    return hashlib.sha1(b'blob '+str(len(data)).encode()+b'\0'+data).hexdigest()

def fingerprint(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None

def target(rel):
    p = SITE / rel
    require(p.parent.is_dir() and p.parent.resolve() == p.parent, 'UNSAFE_PARENT:'+rel)
    require(not p.is_symlink() and (not p.exists() or p.is_file()), 'UNSAFE_TARGET:'+rel)
    return p

def state(rel):
    p = target(rel)
    return blob(p.read_bytes()) if p.exists() else None

os.umask(0o077)
require(os.geteuid() == 0, 'RUN_AS_ROOT')
require(SITE.is_dir() and SITE.resolve() == SITE, 'INVALID_SITE')
lock = open('/var/lock/learncambodia-pr186-incremental.lock','a')
fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
report = Path(tempfile.mkdtemp(prefix='pr186-ui29-preview.',dir='/var/backups/learncambodia'))
print('REPORT='+str(report),flush=True)
env = os.environ.copy()
if Path('/root/learncambodia-github-auth/gh').is_dir():
    env['GH_CONFIG_DIR'] = '/root/learncambodia-github-auth/gh'
env.update({'GH_PAGER':'cat','GH_PROMPT_DISABLED':'1'})
seq = 0

def run(args, label='command', timeout=120):
    global seq
    seq += 1
    p = subprocess.run(args,cwd=SITE,env=env,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout)
    (report/f'{seq:03d}-{label}.stderr').write_bytes(p.stderr)
    if p.returncode:
        (report/f'{seq:03d}-{label}.stdout').write_bytes(p.stdout)
        raise RuntimeError(label.upper()+'_FAILED_EXIT_'+str(p.returncode))
    return p.stdout

def php(code):
    return run(['runuser','-u','www','--',PHP,'-d','display_errors=0','-r',code],'runtime')

def artisan(*args):
    return run(['runuser','-u','www','--',PHP,'artisan',*args],'artisan')

BOOT = r"""require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();"""

def runtime():
    return json.loads(php(BOOT+r"""
$columns=['social_publishing_pages'=>['provider','page_id','name','access_token','verified_at','connected_by','token_expires_at'], 'social_publishing_posts'=>['status','remote_id','scheduled_at','published_at','video','batch_id','video_asset_id']];
$ok=true; foreach($columns as $table=>$names){foreach($names as $column){$ok=$ok && Illuminate\Support\Facades\Schema::hasColumn($table,$column);}}
echo json_encode(['down'=>$app->isDownForMaintenance(),'schema'=>$ok,'version'=>$app->version(),'live'=>(bool)config('social-publishing.enabled'),'scheduler'=>(bool)config('social-publishing.scheduler_enabled'),'oauth'=>(bool)config('social-page-oauth.enabled'),'member'=>(bool)config('social-publishing.linkedin_member_enabled'),'timezone'=>config('social-publishing.timezone'),'config_cached'=>$app->configurationIsCached(),'routes_cached'=>$app->routesAreCached()], JSON_THROW_ON_ERROR);"""))

def routes():
    r = json.loads(artisan('route:list','--json'))
    require(isinstance(r,list) and r,'INVALID_ROUTE_INVENTORY')
    return {json.dumps({k:x.get(k) for k in ('domain','method','uri','name','action','middleware')},sort_keys=True) for x in r}

def clear():
    artisan('route:clear')
    artisan('view:clear')

def install(data,p,metadata):
    fd,name = tempfile.mkstemp(prefix='.pr186-',dir=p.parent)
    try:
        with os.fdopen(fd,'wb') as f:
            f.write(data)
            f.flush()
            os.fsync(f.fileno())
        os.chown(name,metadata.st_uid,metadata.st_gid)
        os.chmod(name,stat.S_IMODE(metadata.st_mode))
        os.replace(name,p)
    finally:
        if os.path.exists(name):
            os.unlink(name)

def verify_snapshot():
    pr = json.loads(run(['gh','api',f'repos/{REPO}/pulls/186'],'pr'))
    require(pr['state']=='open' and pr['head']['repo']['full_name']==REPO and pr['head']['ref']=='feature/social-media-page-manager','PR_STATE_OR_SOURCE_CHANGED')
    current = pr['head']['sha']
    if current != HEAD:
        comparison = json.loads(run(['gh','api',f'repos/{REPO}/compare/{HEAD}...{current}'],'ancestry'))
        require(comparison['status']=='ahead' and comparison['behind_by']==0 and comparison['merge_base_commit']['sha']==HEAD,'ACCEPTED_SNAPSHOT_NOT_ANCESTOR')
    print('ACCEPTED_SNAPSHOT='+HEAD,flush=True)
    print('CURRENT_DEVELOPMENT_HEAD='+current,flush=True)
    print('SNAPSHOT_ANCESTRY=PASS',flush=True)

try:
    verify_snapshot()
    runs = json.loads(run(['gh','api','--method','GET',f'repos/{REPO}/actions/runs','-f','head_sha='+HEAD,'-f','event=pull_request','-F','per_page=100'],'ci'))['workflow_runs']
    require(len(runs)==21 and all(r['head_sha']==HEAD and r['status']=='completed' and r['conclusion']=='success' for r in runs),'CI_NOT_21_OF_21')
    print('CI_21_OF_21=PASS',flush=True)
    before = runtime()
    require(not before['down'] and before['schema'],'RUNTIME_OR_SCHEMA_NOT_READY')
    require(before['timezone']=='Asia/Phnom_Penh','PUBLISHING_TIMEZONE_MISMATCH')
    print('PRESERVE_EXISTING_PUBLISHING_FLAGS=YES',flush=True)
    protected = {str(p):fingerprint(p) for p in (SITE/'.env',CRON,SITE/'composer.json',SITE/'composer.lock',SITE/'routes/web.php',SITE/'routes/console.php')}
    require(all(protected.values()),'PRESERVED_FILE_MISSING')
    oldroutes = routes()
    original = {rel:state(rel) for rel in MANIFEST}
    (report/'original-state.json').write_text(json.dumps(original))
    conflicts = []
    for rel,(allowed,new,ref) in MANIFEST.items():
        current = original[rel]
        label = 'MATCH' if current == new else ('UPDATE' if current in allowed else ('RECONCILE' if rel in SHARED and current is not None else 'CONFLICT'))
        print('LIVE_INVENTORY='+label+':'+rel+':'+str(current),flush=True)
        if label == 'CONFLICT':
            conflicts.append(rel)
    require(not conflicts,'LIVE_BASELINE_MISMATCHES:'+str(len(conflicts)))
    staged, metadata, expected = {}, {}, {}
    for rel,(allowed,new,ref) in MANIFEST.items():
        p = target(rel)
        current = original[rel]
        expected[rel] = new
        if current == new:
            continue
        data = run(['gh','api','-H','Accept: application/vnd.github.raw+json',f'repos/{REPO}/contents/{rel}?ref={HEAD}'],'fetch')
        require(blob(data)==new,'CANDIDATE_BLOB_MISMATCH:'+rel)
        sp = report/'stage'/rel
        sp.parent.mkdir(parents=True,exist_ok=True)
        sp.write_bytes(data)
        if current not in allowed and rel in SHARED:
            base = run(['gh','api','-H','Accept: application/vnd.github.raw+json',f'repos/{REPO}/contents/{rel}?ref={BASE}'],'fetch-base')
            require(blob(base)==allowed[0],'SHARED_BASE_BLOB_MISMATCH:'+rel)
            basepath=sp.with_name(sp.name+'.base')
            livepath=sp.with_name(sp.name+'.live')
            candidatepath=sp.with_name(sp.name+'.candidate')
            basepath.write_bytes(base)
            livepath.write_bytes(p.read_bytes())
            candidatepath.write_bytes(data)
            data=run(['git','merge-file','-p',str(livepath),str(basepath),str(candidatepath)],'shared-merge')
            sp.write_bytes(data)
            if data==livepath.read_bytes():
                expected[rel]=current
                print('SHARED_ALREADY_CONTAINS_RELEASE='+rel,flush=True)
                continue
            reverse=run(['git','merge-file','-p',str(sp),str(candidatepath),str(basepath)],'shared-roundtrip')
            require(reverse==livepath.read_bytes(),'SHARED_ROUNDTRIP_MISMATCH:'+rel)
            expected[rel]=blob(data)
            print('SHARED_RECONCILED='+rel+':'+expected[rel],flush=True)
        if rel.endswith('.php') and not rel.endswith('.blade.php'):
            run([PHP,'-n','-l',str(sp)],'php-lint')
        if rel.endswith('.js') and shutil.which('node'):
            run(['node','--check',str(sp)],'js-lint')
        staged[rel]=data
        metadata[rel]=(p if p.exists() else target(ref)).stat()
        if p.exists():
            bp=report/'original'/rel
            bp.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(p,bp)
    print('BASELINE_AND_PINNED_BLOBS=PASS')
    print('RUNTIME_FILES='+str(len(MANIFEST)))
    print('FILES_TO_UPDATE='+str(len(staged)),flush=True)
    (report/'original-state.json').write_text(json.dumps(original))
    (report/'expected-state.json').write_text(json.dumps(expected))
    require(all(state(r)==v for r,v in original.items()),'LIVE_SOURCE_CHANGED_DURING_STAGING')
    require(all(fingerprint(Path(p))==v for p,v in protected.items()),'PRESERVED_FILE_CHANGED')
    require(runtime()==before,'RUNTIME_CHANGED_DURING_STAGING')
    changed=[]
    maintenance=False
    try:
        verify_snapshot()
        if staged:
            artisan('down','--retry=15')
            maintenance=True
            for rel,data in staged.items():
                require(state(rel)==original[rel],'LIVE_SOURCE_CHANGED:'+rel)
                install(data,target(rel),metadata[rel])
                changed.append(rel)
            clear()
            for rel in MANIFEST:
                if rel.endswith('.blade.php'):
                    code=php(BOOT+'echo app("blade.compiler")->compileString(file_get_contents('+json.dumps(str(SITE/rel))+'));')
                    fp=report/'compiled.php'
                    fp.write_bytes(code)
                    run([PHP,'-n','-l',str(fp)],'blade-lint')
            if before['routes_cached']:
                artisan('route:cache')
        newroutes=routes()
        added=[json.loads(x) for x in newroutes-oldroutes]
        require(not oldroutes-newroutes,'EXISTING_ROUTE_CHANGED')
        require(len(added)<=len(NEW_ROUTES) and all(x['name'] in NEW_ROUTES and x['uri']==NEW_ROUTES[x['name']] and x['method']=='GET|HEAD' for x in added),'UNEXPECTED_NEW_ROUTES')
        names={json.loads(x)['name'] for x in newroutes}
        require(set(NEW_ROUTES)|{'courses.show','articles.show','library.show'}<=names,'CONTENT_ROUTE_MISSING')
        php(BOOT+r"""
if (!class_exists(App\Support\SocialPromotionCopy::class) || !class_exists(App\Support\SocialFeaturedPhoto::class)) exit(1);
App\Models\EditorMedia::where('context','library')->limit(1)->get(['id','original_name','mime','size']);
App\Models\Course::discoverable()->limit(1)->get(['id','public_id','title','slug','summary','content_language','cefr_level']);
App\Models\ContentEntry::publishedArticles()->limit(1)->get(['id','public_id','title','slug','summary','content_language']);
App\Models\LibraryItem::published()->where('kind','book')->limit(1)->get(['id','public_id','title','description','language','author','page_count']);
foreach(['quiz','exam'] as $kind){App\Support\AssessmentCatalog::published($kind)->select(['id','public_id','title','kind','content_language','time_limit','attempt_limit','passing_percent'])->selectRaw('CASE WHEN JSON_VALID(questions) THEN JSON_LENGTH(questions) ELSE NULL END AS public_question_count')->limit(1)->get();}
""")
        require(all(state(r)==v for r,v in expected.items()),'FINAL_BLOB_MISMATCH')
        require(all(fingerprint(Path(p))==v for p,v in protected.items()),'PRESERVED_FILE_CHANGED')
        after=runtime()
        require(all(after[k]==before[k] for k in before if k!='down'),'RUNTIME_CONFIGURATION_CHANGED')
        if maintenance:
            artisan('up')
            maintenance=False
        require(runtime()==before,'FINAL_RUNTIME_MISMATCH')
        print('EXISTING_ROUTES_PRESERVED=PASS')
        print('CONTENT_SEARCH_DEPENDENCIES=PASS')
        print('LIVE_PUBLISHING='+('ENABLED' if before['live'] else 'DISABLED'))
        print('SCHEDULED_PUBLISHING='+('ENABLED' if before['scheduler'] else 'DISABLED'))
        print('CONFIG_CRON_COMPOSER_SHARED_ROUTES=UNCHANGED')
        print('NO_MIGRATIONS_NO_SCHEDULER_RUN_NO_POSTS_PUBLISHED_BY_OPERATOR')
        print('FILES_INSTALLED='+str(len(changed)))
        print('UI29_INCREMENTAL_PREVIEW=PASS')
    except BaseException:
        if changed:
            if not maintenance:
                artisan('down','--retry=15')
                maintenance=True
            for rel in reversed(changed):
                if original[rel] is None:
                    target(rel).unlink()
                else:
                    install((report/'original'/rel).read_bytes(),target(rel),metadata[rel])
            clear()
            if before['routes_cached']:
                artisan('route:cache')
            require(all(state(r)==v for r,v in original.items()),'ROLLBACK_SOURCE_MISMATCH')
            print('ROLLBACK_SOURCE=PASS',flush=True)
        if maintenance:
            artisan('up')
        raise
except BaseException as exc:
    print('PREVIEW_BLOCKED='+str(exc) if isinstance(exc,RuntimeError) else 'PREVIEW_BLOCKED='+type(exc).__name__,flush=True)
    print('PRIVATE_REPORT='+str(report),flush=True)
    raise SystemExit(1)
