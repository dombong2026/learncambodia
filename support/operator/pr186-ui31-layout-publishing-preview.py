#!/usr/bin/env python3
"""Pinned eight-file UI.31 layout and publishing diagnostic preview. No migrations, publishing or scheduler invocation."""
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
HEAD = 'd4c78eea04ff5a3ba61f430b4393c38c820fb975'
BASE = '0ae1d6b2ca79ef60b56667d5cd29a772d9e12060'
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
    "app/Http/Controllers/Workspace/AdminSocialPublishingController.php": {
        "before": "28c397a9b91812bb6468a5275e961b94ab5ef37f",
        "after": "2ff46be0d882b749888f9d295df56861f8f50dad"
    },
    "app/Support/PagePublishing.php": {
        "before": "81e3acde16c5764b1f7576ef5f8920c74cecb324",
        "after": "85a3599058b12305cb1792410c4caa16906cd3cf"
    },
    "app/Support/SocialPostDelivery.php": {
        "before": "7988a4ef848336e906e1d560958be2c932d392f1",
        "after": "1d30561afdf2793f7840378b525eeb97aad5fd60"
    },
    "public/css/social-publishing.css": {
        "before": "71d69de0c09906bd1ba146c79f635189d82474ad",
        "after": "b995c8faf80841e905251a9c5dca6827e5f1e1f7"
    },
    "resources/views/workspace/admin/social-media/batch-review.blade.php": {
        "before": "9f4af7b08fb1e263c4286c15a0b422ca2e7b3a63",
        "after": "c9931825acf73e63d6e3595327a83e5ef9368374"
    },
    "resources/views/workspace/admin/social-media/composer.blade.php": {
        "before": "0867a4bab8834afaf9728ce1d29c40233a70e014",
        "after": "b9734c6008ec18334612905e0a09cbba68dc41b6"
    },
    "resources/views/workspace/admin/social-media/index.blade.php": {
        "before": "e038f640d3f81a609d341941ce1a1a9661bbc264",
        "after": "cc7406c1d252e3ae00bba468f75daa8099b7470c"
    },
    "resources/views/workspace/admin/social-media/review.blade.php": {
        "before": "7c36053890a27e3aa73f0a777e66daadfacbed60",
        "after": "dfd57db6bae3bc3dc81a384ac4954b745c7be015"
    }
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
report = Path(tempfile.mkdtemp(prefix='pr186-ui31-layout-publishing-preview.',dir='/var/backups/learncambodia'))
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
    pr=json.loads(run(['gh','api',f'repos/{REPO}/pulls/186'],'pr'))
    require(pr['state']=='open' and pr['head']['sha']==HEAD,'PR_HEAD_OR_STATE_CHANGED')
    runs=json.loads(run(['gh','api','--method','GET',f'repos/{REPO}/actions/runs','-f','head_sha='+HEAD,'-f','event=pull_request','-F','per_page=100'],'ci'))['workflow_runs']
    require(len(runs)==21 and all(r['head_sha']==HEAD and r['status']=='completed' and r['conclusion']=='success' for r in runs),'CI_NOT_21_OF_21')
    print('CI_21_OF_21=PASS',flush=True)
    before=runtime()
    require(not before['down'] and before['schema'],'RUNTIME_OR_SCHEMA_NOT_READY')
    oldroutes=routes()
    oldmenu=navigation_inventory()
    require(not duplicate_icons(oldmenu),'ADMIN_ICON_BASELINE_DRIFT')
    protected={str(p):fingerprint(p) for p in (SITE/'.env',CRON,SITE/'composer.json',SITE/'composer.lock',SITE/'routes/web.php',SITE/'routes/console.php',SITE/'app/Support/WorkspaceMenu.php',SITE/'resources/views/components/workspace-icon.blade.php',SITE/'resources/views/layouts/workspace.blade.php',SITE/'app/Support/SocialPromotionCopy.php',SITE/'app/Support/SocialFeaturedPhoto.php',SITE/'app/Support/SocialPostPhotos.php',SITE/'app/Http/Controllers/Workspace/SocialPublishingContentController.php',SITE/'routes/admin-social-media.php',SITE/'public/js/social-publishing-composer.js',SITE/'public/js/social-publishing-editor.js',SITE/'resources/views/workspace/admin/social-media/editor.blade.php',SITE/'config/social-publishing.php',SITE/'resources/views/workspace/admin/social-media/tool-icon.blade.php')}
    require(all(protected.values()),'PRESERVED_FILE_MISSING')
    require(len(MANIFEST)==8,'SCOPE_COUNT')
    original,staged,metadata={}, {}, {}
    for rel,pins in MANIFEST.items():
        p=target(rel)
        current=state(rel)
        require(current in (pins['before'],pins['after']),'LIVE_BASELINE_MISMATCH:'+rel+':'+str(current))
        original[rel]=current
        if current==pins['after']:continue
        data=run(['gh','api','-H','Accept: application/vnd.github.raw+json',f'repos/{REPO}/contents/{rel}?ref={HEAD}'],'fetch')
        require(blob(data)==pins['after'],'CANDIDATE_BLOB_MISMATCH:'+rel)
        sp=report/'stage'/rel
        sp.parent.mkdir(parents=True,exist_ok=True)
        sp.write_bytes(data)
        if rel.endswith('.php') and not rel.endswith('.blade.php'):
            run([PHP,'-n','-l',str(sp)],'php-lint')
        if rel.endswith('.js'):
            if shutil.which('node'):run(['node','--check',str(sp)],'js-lint')
            else:print('JS_SYNTAX=LOCAL_NODE_UNAVAILABLE; CI_ACCEPTED',flush=True)
        staged[rel]=data
        metadata[rel]=(p if p.exists() else target('resources/views/workspace/admin/social-media/editor.blade.php' if rel.endswith('.blade.php') else 'app/Support/AssessmentCatalog.php')).stat()
        if p.exists():
            bp=report/'original'/rel
            bp.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(p,bp)
    print('BASELINE_AND_PINNED_BLOBS=PASS',flush=True)
    print('RUNTIME_FILES=8; FILES_TO_UPDATE='+str(len(staged)),flush=True)
    (report/'original-state.json').write_text(json.dumps(original,indent=2))
    require(all(state(r)==v for r,v in original.items()),'LIVE_SOURCE_CHANGED_DURING_STAGING')
    require(all(fingerprint(Path(p))==v for p,v in protected.items()),'PRESERVED_FILE_CHANGED')
    require(runtime()==before and navigation_inventory()==oldmenu,'BASELINE_CHANGED_DURING_STAGING')
    changed=[]
    maintenance=False
    try:
        pr=json.loads(run(['gh','api',f'repos/{REPO}/pulls/186'],'pr-recheck'))
        require(pr['state']=='open' and pr['head']['sha']==HEAD,'PR_HEAD_OR_STATE_CHANGED')
        if staged:
            artisan('down','--retry=15')
            maintenance=True
            # Install the new helper before exposing the updated controller.
            for rel in sorted(staged,key=lambda r:0 if r=='app/Support/PagePublishing.php' else 1 if r=='app/Support/SocialPostDelivery.php' else 3 if r.startswith('app/Http/') else 2):
                require(state(rel)==original[rel],'LIVE_SOURCE_CHANGED:'+rel)
                install(staged[rel],target(rel),metadata[rel])
                changed.append(rel)
            artisan('view:clear')
        for rel in MANIFEST:
            if rel.endswith('.blade.php'):
                code=php(BOOT+'echo app("blade.compiler")->compileString(file_get_contents('+json.dumps(str(SITE/rel))+'));')
                fp=report/'compiled.php'
                fp.write_bytes(code)
                run([PHP,'-n','-l',str(fp)],'blade-lint')
        print('BLADE_COMPILATION=PASS',flush=True)
        editor=(SITE/'public/js/social-publishing-editor.js').read_text()
        require("editor.closest('[data-sm-composer'])" not in editor and "editor.closest('[data-sm-composer]')" in editor,'EDITOR_SELECTOR_REGRESSION')
        print('EDITOR_SELECTOR_CORRECTED=PASS',flush=True)
        index=(SITE/INDEX).read_text()
        composer=(SITE/'resources/views/workspace/admin/social-media/composer.blade.php').read_text()
        css=(SITE/CSS).read_text()
        require('form="sm-create-post"' in index and 'id="sm-create-post"' in composer and 'Save and review' not in composer,'COMPOSER_ACTION_MISMATCH')
        require('.sm-preview-photos>img:only-child' in css and '.sm-compose-sidebar .sm-featured-grid>div:only-child' in css,'FEATURED_PREVIEW_LAYOUT_MISMATCH')
        php(BOOT+r"""
$provider=app(App\Support\PagePublishing::class);
$delivery=app(App\Support\SocialPostDelivery::class);
if(!method_exists($provider,'failureDetails') || !method_exists($delivery,'failureGuidance') || $provider->failureDetails()!==null || $delivery->failureGuidance()!==null)exit(61);
""")
        print('TOP_SAVE_ACTION_AND_MEDIA_LAYOUT=PASS',flush=True)
        print('PUBLISHING_DIAGNOSTIC_SERVICE=PASS',flush=True)
        require(routes()==oldroutes,'EXISTING_ROUTE_CHANGED')
        print('EXISTING_ROUTES_PRESERVED=PASS',flush=True)
        require(navigation_inventory()==oldmenu,'NAVIGATION_DRIFT')
        require(all(state(r)==v['after'] for r,v in MANIFEST.items()),'FINAL_BLOB_MISMATCH')
        require(all(fingerprint(Path(p))==v for p,v in protected.items()),'PRESERVED_FILE_CHANGED')
        after=runtime()
        require(all(after[k]==before[k] for k in before if k!='down'),'RUNTIME_CONFIGURATION_CHANGED')
        if maintenance:
            artisan('up')
            maintenance=False
        require(runtime()==before,'FINAL_RUNTIME_MISMATCH')
        for rel,version in [('public/js/social-publishing-editor.js',5),('public/css/social-publishing.css',10)]:
            asset=run(['curl','-fsS','--max-time','20','--max-filesize','1048576','https://learncambodia.com/'+rel.removeprefix('public/')+'?v='+str(version)],'public-asset',timeout=30)
            require(blob(asset)==state(rel),'PUBLIC_ASSET_FINGERPRINT_MISMATCH:'+rel)
        print('PUBLIC_ASSET_DELIVERY=2_OF_2',flush=True)
        print('NAVIGATION_EXISTING_ROUTES_PUBLISHING_FLAGS_CRON_UNCHANGED=PASS',flush=True)
        print('NO_MIGRATIONS_NO_SCHEDULER_RUN_NO_POSTS_PUBLISHED_BY_OPERATOR',flush=True)
        print('SOCIAL_UI31_PREVIEW=PASS',flush=True)
    except BaseException:
        if changed:
            if not maintenance:
                artisan('down','--retry=15')
                maintenance=True
            for rel in reversed(changed):
                require(state(rel)==MANIFEST[rel]['after'],'ROLLBACK_SOURCE_DRIFT:'+rel)
                if original[rel] is None:target(rel).unlink()
                else:install((report/'original'/rel).read_bytes(),target(rel),metadata[rel])
            artisan('view:clear')
            require(all(state(r)==v for r,v in original.items()),'ROLLBACK_SOURCE_MISMATCH')
            require(routes()==oldroutes,'ROLLBACK_ROUTE_MISMATCH')
            print('ROLLBACK_SOURCE=PASS',flush=True)
        if maintenance:artisan('up')
        raise
except BaseException as exc:
    print('SOCIAL_UI31_PREVIEW_BLOCKED='+str(exc) if isinstance(exc,RuntimeError) else 'SOCIAL_UI31_PREVIEW_BLOCKED='+type(exc).__name__,flush=True)
    print('PRIVATE_REPORT='+str(report),flush=True)
    raise SystemExit(1)
