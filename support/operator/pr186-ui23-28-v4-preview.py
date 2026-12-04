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
HEAD = '9c3aa02177103bee75183b83cf8f8819e8fb0899'
BASE = '4d79f31f1f76982eb9bdf6ac8a89bccaa2f90208'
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
    'app/Support/SocialPromotionCopy.php': ([None], '99f95b063e311dfcd342f136606cc8bf5d2984d5', 'app/Support/WorkspaceMenu.php'),
    'app/Http/Controllers/Workspace/SocialPublishingContentController.php': ([None,'56bc4b6373658be6e320962959ae110e6896ee74'], '89f4986b0285f83fa5ae25f96b871c2213694a1b', CONTROLLER),
    'public/js/social-publishing-composer.js': ([None], '2cc8815dd062c7fa2dbbd87d86d2254205a8db70', CSS),
    'public/js/social-publishing-editor.js': ([None,'e22359119bfd044429a2e01287d79327c6cb09cc'], 'c1a42908828879647df3dd3938e05a5bd244b216', CSS),
    'resources/views/workspace/admin/social-media/calendar.blade.php': ([None,'cb6d3abba621865d1315fe2e9ae8b905d02cefc8'], '43834b59ea2a5aeec750ddc5c37fe05e3a45b09c', INDEX),
    'resources/views/workspace/admin/social-media/editor.blade.php': ([None,'aaf7886677b7df54ead05ae5460bbb3a2b41309f'], '93ebfeeb5a9afdbf8779385aeec60f7ac369d052', INDEX),
    'resources/views/workspace/admin/social-media/composer.blade.php': ([None], '28533892dbc9f7e8ccd3723692ebab2998266b65', INDEX),
    'resources/views/workspace/admin/social-media/destinations.blade.php': ([None], 'efdc499fb9b89a4aa00f963d0dfe46fb695239a2', INDEX),
    'resources/views/workspace/admin/social-media/history.blade.php': ([None], 'dd62a5b4927f77536b787fcb1022acbb3c590422', INDEX),
    'app/Support/WorkspaceMenu.php': (['e0bd40db528e8c38ebac36858838142048ea7089'], 'fcd4b1f851602dbd5295b29064f6f46d90c56897', None),
    'resources/views/components/workspace-icon.blade.php': (['a70885ef61722c28df47d3997921d74a99170a6d'], '0b9250e6db2f82cce54bf2ef580cc1bc1bdfb0bf', None),
    'resources/views/layouts/workspace.blade.php': (['caf5e3c9533fb6b816b683cdec73d406aea6a6e9'], 'd3494cb374e1a35a3603f1bcaf2a907ac1d4cd72', None),
    CSS: (['681104fdd5b237895f2be88e404fdf821a534926','fd1d8396c2b974cfe66ad3835f715d03fd32a9bc','c96ece2be4d99c29e3d6774f09867b81bc91f5a8'], 'ee4e76bbd2b2b4c0901b49be3a3c4cdec50a0517', None),
    CONTROLLER: (['8a9cfb191158cc8d0056f46b9ffafd590f8d3bd7','f80b7e959486cbc84ad305efed64c152e8200fb9','5ae37630a359328ddcc9921ca58a444c400fd756'], 'bf40f87f0ca51a5fd20fb891727a7fc624e302a8', None),
    INDEX: (['a15e57becc4d33f1a2e56702fffb89dca0251c84','9218b0a5986da13022f87ec73e27d302d6355223','963e635c00a8d3e6ee2ffd560ea9864ef5915ed7','c0ea6cc9e8b7687802581c647c97127de9b0ebb4','e8fdd113269e445d518c006cf8045ec4180e2bdb'], '0365bc7440c5b56ae988e4bffc68eb2ae85396d9', None),
    REVIEW: (['be7fb10b07e5e0cce4a2973285c04515d5c7d0c2','8773085b6e7cb6e10ced8c010e19b6ab1f6d9566','7bf2ca9757245289abde9c2a5406c7c12c87bfde'], 'ecc19146e69efe88b65b33aa1d7297434888c302', None),
    'routes/admin-social-media.php': (['15d250b3db5b120e948a20fcd2bf5f8ddd76cec4','7398770f7a3b9d732b56c9a18d71e7bd68180175'], '3bd4bbd6ee06f2307e715c8d81a024a4460a1515', None),
}
SHARED = {'app/Support/WorkspaceMenu.php','resources/views/components/workspace-icon.blade.php','resources/views/layouts/workspace.blade.php'}
NEW_ROUTES = {'admin.social-media.create':'dashboard/social-media/create','admin.social-media.posts.index':'dashboard/social-media/posts','admin.social-media.calendar':'dashboard/social-media/calendar','admin.social-media.destinations':'dashboard/social-media/destinations','admin.social-media.content.search':'dashboard/social-media/content-search'}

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
report = Path(tempfile.mkdtemp(prefix='pr186-ui23-28-v4-preview.',dir='/var/backups/learncambodia'))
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
    require(before['live'] and before['scheduler'] and before['timezone']=='Asia/Phnom_Penh','PUBLISHING_CONFIGURATION_MISMATCH')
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
if (!class_exists(App\Support\SocialPromotionCopy::class)) exit(1);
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
        print('LIVE_PUBLISHING=ENABLED')
        print('SCHEDULED_PUBLISHING=ENABLED')
        print('CONFIG_CRON_COMPOSER_SHARED_ROUTES=UNCHANGED')
        print('NO_MIGRATIONS_NO_SCHEDULER_RUN_NO_POSTS_PUBLISHED_BY_OPERATOR')
        print('FILES_INSTALLED='+str(len(changed)))
        print('PR186_INCREMENTAL_PREVIEW=PASS')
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
