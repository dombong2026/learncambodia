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
HEAD = 'f05f6a19f86c13206bed0ae589f9240087179f54'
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
    'app/Http/Controllers/Workspace/SocialPublishingContentController.php': ([None], '56bc4b6373658be6e320962959ae110e6896ee74', CONTROLLER),
    'public/js/social-publishing-composer.js': ([None], '2cc8815dd062c7fa2dbbd87d86d2254205a8db70', CSS),
    'public/js/social-publishing-editor.js': ([None], 'e22359119bfd044429a2e01287d79327c6cb09cc', CSS),
    'resources/views/workspace/admin/social-media/calendar.blade.php': ([None], 'cb6d3abba621865d1315fe2e9ae8b905d02cefc8', INDEX),
    'resources/views/workspace/admin/social-media/editor.blade.php': ([None], 'aaf7886677b7df54ead05ae5460bbb3a2b41309f', INDEX),
    CSS: (['681104fdd5b237895f2be88e404fdf821a534926','fd1d8396c2b974cfe66ad3835f715d03fd32a9bc'], 'c96ece2be4d99c29e3d6774f09867b81bc91f5a8', None),
    CONTROLLER: (['8a9cfb191158cc8d0056f46b9ffafd590f8d3bd7','f80b7e959486cbc84ad305efed64c152e8200fb9'], '5ae37630a359328ddcc9921ca58a444c400fd756', None),
    INDEX: (['a15e57becc4d33f1a2e56702fffb89dca0251c84','9218b0a5986da13022f87ec73e27d302d6355223','963e635c00a8d3e6ee2ffd560ea9864ef5915ed7'], 'c0ea6cc9e8b7687802581c647c97127de9b0ebb4', None),
    REVIEW: (['be7fb10b07e5e0cce4a2973285c04515d5c7d0c2','8773085b6e7cb6e10ced8c010e19b6ab1f6d9566'], '7bf2ca9757245289abde9c2a5406c7c12c87bfde', None),
    'routes/admin-social-media.php': (['15d250b3db5b120e948a20fcd2bf5f8ddd76cec4'], '7398770f7a3b9d732b56c9a18d71e7bd68180175', None),
}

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
report = Path(tempfile.mkdtemp(prefix='pr186-ui23-28-preview.',dir='/var/backups/learncambodia'))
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

try:
    pr = json.loads(run(['gh','api',f'repos/{REPO}/pulls/186'],'pr'))
    require(pr['head']['sha'] == HEAD and pr['state'] == 'open','PR_HEAD_OR_STATE_CHANGED')
    runs = json.loads(run(['gh','api','--method','GET',f'repos/{REPO}/actions/runs','-f','head_sha='+HEAD,'-f','event=pull_request','-F','per_page=100'],'ci'))['workflow_runs']
    require(len(runs)==21 and all(r['head_sha']==HEAD and r['status']=='completed' and r['conclusion']=='success' for r in runs),'CI_NOT_21_OF_21')
    print('CI_21_OF_21=PASS',flush=True)
    before = runtime()
    require(not before['down'] and before['schema'],'RUNTIME_OR_SCHEMA_NOT_READY')
    require(before['live'] and before['scheduler'] and before['timezone']=='Asia/Phnom_Penh','PUBLISHING_CONFIGURATION_MISMATCH')
    protected = {str(p):fingerprint(p) for p in (SITE/'.env',CRON,SITE/'composer.json',SITE/'composer.lock',SITE/'routes/web.php',SITE/'routes/console.php')}
    require(all(protected.values()),'PRESERVED_FILE_MISSING')
    oldroutes = routes()
    original, staged, metadata = {}, {}, {}
    for rel,(allowed,new,ref) in MANIFEST.items():
        p = target(rel)
        current = state(rel)
        require(current in allowed+[new],'LIVE_BASELINE_MISMATCH:'+rel+':'+str(current))
        original[rel] = current
        if current == new:
            continue
        data = run(['gh','api','-H','Accept: application/vnd.github.raw+json',f'repos/{REPO}/contents/{rel}?ref={HEAD}'],'fetch')
        require(blob(data)==new,'CANDIDATE_BLOB_MISMATCH:'+rel)
        sp = report/'stage'/rel
        sp.parent.mkdir(parents=True,exist_ok=True)
        sp.write_bytes(data)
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
    require(all(state(r)==v for r,v in original.items()),'LIVE_SOURCE_CHANGED_DURING_STAGING')
    require(all(fingerprint(Path(p))==v for p,v in protected.items()),'PRESERVED_FILE_CHANGED')
    require(runtime()==before,'RUNTIME_CHANGED_DURING_STAGING')
    changed=[]
    maintenance=False
    try:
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
        require(len(added)<=1 and all(x['name']=='admin.social-media.content.search' and x['uri']=='dashboard/social-media/content-search' and 'GET' in x['method'] for x in added),'UNEXPECTED_NEW_ROUTES')
        names={json.loads(x)['name'] for x in newroutes}
        require({'admin.social-media.content.search','courses.show','articles.show','library.show'}<=names,'CONTENT_ROUTE_MISSING')
        php(BOOT+r"""
$required=[App\Models\Course::class=>'discoverable', App\Models\ContentEntry::class=>'publishedArticles', App\Models\LibraryItem::class=>'published'];
foreach($required as $class=>$scope){$class::query()->{$scope}()->limit(1)->get(['id']);}
foreach(['quiz','exam'] as $kind){App\Support\AssessmentCatalog::published($kind)->limit(1)->get(['id']);}
""")
        require(all(state(r)==v[1] for r,v in MANIFEST.items()),'FINAL_BLOB_MISMATCH')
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
