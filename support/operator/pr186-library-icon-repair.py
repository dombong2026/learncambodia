#!/usr/bin/env python3
"""Restore accepted Library Manager icon in the live shared navigation. One-file scoped repair."""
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
report = Path(tempfile.mkdtemp(prefix='pr186-library-icon.',dir='/var/backups/learncambodia'))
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
    rel='app/Support/WorkspaceMenu.php'
    p=target(rel)
    prior=Path('/var/backups/learncambodia/pr186-submenus-preview.43jdcyuk/expected-state.json')
    require(prior.is_file() and not prior.is_symlink(),'ACCEPTED_PREVIEW_REPORT_MISSING')
    expected=json.loads(prior.read_text())
    original=p.read_bytes()
    old=b"'route' => 'admin.library.index', 'icon' => 'library', 'section_title' => 'Content',"
    new=b"'route' => 'admin.library.index', 'icon' => 'library-big', 'section_title' => 'Content',"
    accepted=run(['gh','api','-H','Accept: application/vnd.github.raw+json',f'repos/{REPO}/contents/{rel}?ref={HEAD}'],'accepted-menu')
    require(blob(accepted)=='fcd4b1f851602dbd5295b29064f6f46d90c56897' and accepted.count(new)==1,'ACCEPTED_MENU_PIN')
    iconpath=target('resources/views/components/workspace-icon.blade.php')
    require(blob(iconpath.read_bytes())==expected['resources/views/components/workspace-icon.blade.php'] and b"'library-big' => " in iconpath.read_bytes(),'ICON_TEMPLATE_DRIFT')
    before=runtime()
    require(not before['down'] and before['schema'],'RUNTIME_NOT_READY')
    protected={str(q):fingerprint(q) for q in (SITE/'.env',CRON,SITE/'routes/web.php',SITE/'routes/console.php',iconpath)}
    require(all(protected.values()),'PRESERVED_FILE_MISSING')
    oldmenu=navigation_inventory()
    import copy
    expectedmenu=copy.deepcopy(oldmenu)
    match=[i for g in expectedmenu if g['key']=='content' for i in g['items'] if i['key']=='student-library' and i['route']=='admin.library.index']
    require(len(match)==1,'LIBRARY_MENU_NOT_UNIQUE')
    if match[0]['icon']=='library-big':
        require(not duplicate_icons(oldmenu),'EXISTING_ICON_DUPLICATES')
        print('LIBRARY_ICON_ALREADY_CORRECT=PASS',flush=True)
        raise SystemExit(0)
    require(blob(original)==expected[rel],'LIVE_MENU_DRIFT')
    require(original.count(old)==1 and original.count(new)==0,'EXACT_LIBRARY_ICON_ANCHOR_MISMATCH')
    require(match[0]['icon']=='library','LIVE_LIBRARY_ICON_MISMATCH')
    require(duplicate_icons(oldmenu)=={'library':[['content','student-library','admin.library.index'],['course-manager','catalog','admin.appearance.edit']]},'UNEXPECTED_DUPLICATE_INVENTORY')
    match[0]['icon']='library-big'
    require(not duplicate_icons(expectedmenu),'REPLACEMENT_ICON_COLLISION')
    data=original.replace(old,new,1)
    metadata=p.stat()
    (report/'original-menu.php').write_bytes(original)
    (report/'candidate-menu.php').write_bytes(data)
    run([PHP,'-n','-l',str(report/'candidate-menu.php')],'php-lint')
    require(p.read_bytes()==original and navigation_inventory()==oldmenu,'LIVE_DRIFT_DURING_STAGING')
    require(all(fingerprint(Path(q))==v for q,v in protected.items()),'PROTECTED_FILE_DRIFT')
    changed=False
    try:
        install(data,p,metadata)
        changed=True
        require(p.read_bytes()==data,'FINAL_MENU_FINGERPRINT')
        require(navigation_inventory()==expectedmenu,'UNRELATED_NAVIGATION_CHANGED')
        require(not duplicate_icons(navigation_inventory()),'GLOBAL_ADMIN_ICON_DUPLICATE')
        require(runtime()==before,'RUNTIME_CONFIGURATION_CHANGED')
        require(all(fingerprint(Path(q))==v for q,v in protected.items()),'PROTECTED_FILE_DRIFT')
        print('LIBRARY_MANAGER_ICON=library-big',flush=True)
        print('GLOBAL_ADMIN_ITEM_ICON_UNIQUENESS=PASS',flush=True)
        print('SOCIAL_SUBMENUS_AND_UNRELATED_NAVIGATION_UNCHANGED=PASS',flush=True)
        print('PUBLISHING_FLAGS_CRON_ROUTES_UNCHANGED=PASS',flush=True)
        print('RUNTIME_FILES_UPDATED=1',flush=True)
        print('LIBRARY_ICON_REPAIR=PASS',flush=True)
    except BaseException:
        if changed:
            require(p.read_bytes()==data,'ROLLBACK_SOURCE_DRIFT')
            install(original,p,metadata)
            require(p.read_bytes()==original and navigation_inventory()==oldmenu,'ROLLBACK_FAILED')
            print('ROLLBACK_SOURCE=PASS',flush=True)
        raise
except SystemExit:
    raise
except BaseException as exc:
    print('LIBRARY_ICON_REPAIR_BLOCKED='+str(exc) if isinstance(exc,RuntimeError) else 'LIBRARY_ICON_REPAIR_BLOCKED='+type(exc).__name__,flush=True)
    raise SystemExit(1)
