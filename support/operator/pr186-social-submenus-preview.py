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
HEAD = '7aa579f153582e35674de75b1b73b38e0785b901'
BASE = 'f05f6a19f86c13206bed0ae589f9240087179f54'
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
    "app/Http/Controllers/Workspace/AdminSocialPublishingController.php": [
        [
            "5ae37630a359328ddcc9921ca58a444c400fd756"
        ],
        "bf40f87f0ca51a5fd20fb891727a7fc624e302a8",
        None
    ],
    "app/Support/WorkspaceMenu.php": [
        [
            "e0bd40db528e8c38ebac36858838142048ea7089"
        ],
        "fcd4b1f851602dbd5295b29064f6f46d90c56897",
        None
    ],
    "public/css/social-publishing.css": [
        [
            "c96ece2be4d99c29e3d6774f09867b81bc91f5a8"
        ],
        "ee4e76bbd2b2b4c0901b49be3a3c4cdec50a0517",
        None
    ],
    "resources/views/components/workspace-icon.blade.php": [
        [
            "a70885ef61722c28df47d3997921d74a99170a6d"
        ],
        "0b9250e6db2f82cce54bf2ef580cc1bc1bdfb0bf",
        None
    ],
    "resources/views/layouts/workspace.blade.php": [
        [
            "caf5e3c9533fb6b816b683cdec73d406aea6a6e9"
        ],
        "d3494cb374e1a35a3603f1bcaf2a907ac1d4cd72",
        None
    ],
    "resources/views/workspace/admin/social-media/calendar.blade.php": [
        [
            "cb6d3abba621865d1315fe2e9ae8b905d02cefc8"
        ],
        "43834b59ea2a5aeec750ddc5c37fe05e3a45b09c",
        None
    ],
    "resources/views/workspace/admin/social-media/composer.blade.php": [
        [
            None
        ],
        "28533892dbc9f7e8ccd3723692ebab2998266b65",
        "resources/views/workspace/admin/social-media/index.blade.php"
    ],
    "resources/views/workspace/admin/social-media/destinations.blade.php": [
        [
            None
        ],
        "efdc499fb9b89a4aa00f963d0dfe46fb695239a2",
        "resources/views/workspace/admin/social-media/index.blade.php"
    ],
    "resources/views/workspace/admin/social-media/history.blade.php": [
        [
            None
        ],
        "dd62a5b4927f77536b787fcb1022acbb3c590422",
        "resources/views/workspace/admin/social-media/index.blade.php"
    ],
    "resources/views/workspace/admin/social-media/index.blade.php": [
        [
            "c0ea6cc9e8b7687802581c647c97127de9b0ebb4"
        ],
        "e8fdd113269e445d518c006cf8045ec4180e2bdb",
        None
    ],
    "routes/admin-social-media.php": [
        [
            "7398770f7a3b9d732b56c9a18d71e7bd68180175"
        ],
        "3bd4bbd6ee06f2307e715c8d81a024a4460a1515",
        None
    ]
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
report = Path(tempfile.mkdtemp(prefix='pr186-submenus-preview.',dir='/var/backups/learncambodia'))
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

def navigation_inventory():
    data=json.loads(php(BOOT+r"""
$groups=App\Support\WorkspaceMenu::groups('admin');
$result=[];
foreach($groups as $group){
    $items=[];
    foreach($group['items'] as $item){
        $items[]=['key'=>$item['key'],'label'=>$item['label'],'route'=>$item['route'],'icon'=>$item['icon'],'href'=>App\Support\WorkspaceMenu::href('admin',$group,$item)];
    }
    $result[]=['key'=>$group['key'],'title'=>$group['title'],'icon'=>$group['icon'],'items'=>$items];
}
echo json_encode($result,JSON_THROW_ON_ERROR);
"""))
    require(isinstance(data,list) and data,'NAVIGATION_INVENTORY_INVALID')
    return data

def duplicate_icons(groups):
    icons={}
    for group in groups:
        for item in group['items']:
            icons.setdefault(item['icon'],[]).append([group['key'],item['key'],item['route']])
    return {icon:sorted(items) for icon,items in icons.items() if len(items)>1}

def verify_navigation(before,after):
    # The shared live menu may contain unrelated pre-existing duplicates.
    # Preserve those entries exactly, but reject any newly introduced collision.
    require([g for g in before if g['key']!='social-media']==[g for g in after if g['key']!='social-media'],'UNRELATED_NAVIGATION_DRIFT')
    social=[g for g in after if g['key']=='social-media']
    require(len(social)==1,'SOCIAL_GROUP_COUNT')
    items=social[0]['items']
    expected_routes=['admin.social-media.index','admin.social-media.create','admin.social-media.posts.index','admin.social-media.calendar','admin.social-media.destinations']
    expected_icons=['social-overview','social-compose','social-posts','social-calendar','social-destinations']
    require([i['route'] for i in items]==expected_routes and [i['icon'] for i in items]==expected_icons,'SOCIAL_SUBMENU_INVENTORY')
    require([i['label'] for i in items]==['Overview','Create Post','All Posts','Content Calendar','Connected Destinations'],'SOCIAL_SUBMENU_LABELS')
    old_duplicates=duplicate_icons(before)
    new_duplicates=duplicate_icons(after)
    (report/'navigation-before.json').write_text(json.dumps(before,indent=2))
    (report/'navigation-after.json').write_text(json.dumps(after,indent=2))
    (report/'icon-duplicates.json').write_text(json.dumps({'before':old_duplicates,'after':new_duplicates},indent=2))
    require(not set(expected_icons).intersection(new_duplicates),'SOCIAL_ICON_COLLISION')
    require(all(icon in old_duplicates and all(entry in old_duplicates[icon] for entry in entries) for icon,entries in new_duplicates.items()),'NEW_GLOBAL_ICON_COLLISION')
    print('SOCIAL_ICONS_UNIQUE=5_OF_5',flush=True)
    print('UNRELATED_NAVIGATION_UNCHANGED=PASS',flush=True)
    print('PREEXISTING_ICON_DUPLICATE_GROUPS='+str(len(old_duplicates)),flush=True)
    print('REMAINING_LEGACY_ICON_DUPLICATE_GROUPS='+str(len(new_duplicates)),flush=True)
    for icon,entries in sorted(new_duplicates.items()):
        print('LEGACY_ICON_DUPLICATE='+json.dumps({'icon':icon,'items':entries},ensure_ascii=True),flush=True)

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
    require(before['timezone']=='Asia/Phnom_Penh','TIMEZONE_MISMATCH')
    protected = {str(p):fingerprint(p) for p in (SITE/'.env',CRON,SITE/'composer.json',SITE/'composer.lock',SITE/'routes/web.php',SITE/'routes/console.php')}
    require(all(protected.values()),'PRESERVED_FILE_MISSING')
    oldroutes = routes()
    oldmenu = navigation_inventory()
    (report/'navigation-baseline.json').write_text(json.dumps(oldmenu,indent=2))
    original, staged, metadata, expected = {}, {}, {}, {}
    shared = {'app/Support/WorkspaceMenu.php','resources/views/layouts/workspace.blade.php','resources/views/components/workspace-icon.blade.php'}
    require(len(MANIFEST)==11,'SCOPE_COUNT')
    for rel,(allowed,new,ref) in MANIFEST.items():
        p = target(rel)
        current = state(rel)
        require(current in allowed+[new] or (rel in shared and current is not None),'LIVE_BASELINE_MISMATCH:'+rel+':'+str(current))
        original[rel] = current
        if current == new:
            expected[rel]=new
            continue
        data = run(['gh','api','-H','Accept: application/vnd.github.raw+json',f'repos/{REPO}/contents/{rel}?ref={HEAD}'],'fetch')
        require(blob(data)==new,'CANDIDATE_BLOB_MISMATCH:'+rel)
        if rel in shared and current not in allowed:
            baseline=run(['gh','api','-H','Accept: application/vnd.github.raw+json',f'repos/{REPO}/contents/{rel}?ref={BASE}'],'base')
            require(blob(baseline)==allowed[0],'BASE_BLOB_MISMATCH:'+rel)
            # Preserve independent deployed changes with a conflict-free three-way merge.
            paths=[report/'merge-live',report/'merge-base',report/'merge-candidate']
            for tmp,content in zip(paths,[p.read_bytes(),baseline,data]):tmp.write_bytes(content)
            data=run(['git','merge-file','-p',*[str(tmp) for tmp in paths]],'shared-merge')
            print('RECONCILED='+rel,flush=True)
        expected[rel]=blob(data)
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
    (report/'expected-state.json').write_text(json.dumps(expected,indent=2))
    print('RUNTIME_FILES='+str(len(MANIFEST)))
    print('FILES_TO_UPDATE='+str(len(staged)),flush=True)
    (report/'original-state.json').write_text(json.dumps(original))
    require(all(state(r)==v for r,v in original.items()),'LIVE_SOURCE_CHANGED_DURING_STAGING')
    require(all(fingerprint(Path(p))==v for p,v in protected.items()),'PRESERVED_FILE_CHANGED')
    require(runtime()==before,'RUNTIME_CHANGED_DURING_STAGING')
    require(navigation_inventory()==oldmenu,'NAVIGATION_CHANGED_DURING_STAGING')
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
        allowed_routes={
            'admin.social-media.create':'dashboard/social-media/create',
            'admin.social-media.posts.index':'dashboard/social-media/posts',
            'admin.social-media.calendar':'dashboard/social-media/calendar',
            'admin.social-media.destinations':'dashboard/social-media/destinations',
        }
        require(all(x['name'] in allowed_routes and x['uri']==allowed_routes[x['name']] and 'GET' in x['method'] for x in added),'UNEXPECTED_NEW_ROUTES')
        names={json.loads(x)['name'] for x in newroutes}
        require(set(allowed_routes)|{'admin.social-media.content.search','courses.show','articles.show','library.show'}<=names,'CONTENT_ROUTE_MISSING')
        php(BOOT+r"""
$required=[App\Models\Course::class=>'discoverable', App\Models\ContentEntry::class=>'publishedArticles', App\Models\LibraryItem::class=>'published'];
foreach($required as $class=>$scope){$class::query()->{$scope}()->limit(1)->get(['id']);}
foreach(['quiz','exam'] as $kind){App\Support\AssessmentCatalog::published($kind)->limit(1)->get(['id']);}
""")
        verify_navigation(oldmenu,navigation_inventory())
        print('SOCIAL_SUBMENU_INVENTORY=PASS')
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
        print('PUBLISHING_FLAGS_UNCHANGED=PASS')
        print('SOCIAL_SUBMENU_ROUTES=4_OF_4')
        print('CONFIG_CRON_COMPOSER_SHARED_ROUTES=UNCHANGED')
        print('NO_MIGRATIONS_NO_SCHEDULER_RUN_NO_POSTS_PUBLISHED_BY_OPERATOR')
        print('SOCIAL_SUBMENUS_PREVIEW=PASS')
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
            require(navigation_inventory()==oldmenu,'ROLLBACK_NAVIGATION_MISMATCH')
            print('ROLLBACK_SOURCE=PASS',flush=True)
        if maintenance:
            artisan('up')
        raise
except BaseException as exc:
    print('PREVIEW_BLOCKED='+str(exc) if isinstance(exc,RuntimeError) else 'PREVIEW_BLOCKED='+type(exc).__name__,flush=True)
    print('PRIVATE_REPORT='+str(report),flush=True)
    raise SystemExit(1)
