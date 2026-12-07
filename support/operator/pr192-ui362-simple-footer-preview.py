#!/usr/bin/env python3
"""UI.36 pinned footer-only preview; no database writes, Vite rebuild or provider actions."""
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
HEAD = '4056dd67dc6fe690f7c9de0c1b39775a272daa27'
BASE = '6473dc44f8a6f7ad4d32e388e8b7b977cec73ab7'
SITE = Path('/www/wwwroot/learncambodia.com')
PHP = '/www/server/php/85/bin/php'
CRON = Path('/etc/cron.d/learncambodia-scheduler')
MANIFEST = {
    "app/Http/Controllers/Workspace/AdminAppearanceController.php": {
        "before": "a787523078817358fd587feae765ab456426c3e3",
        "after": "ef9b71df719ffd8b7af405e3190806b5d0a736e2"
    },
    "app/Http/Controllers/Workspace/AdminReviewController.php": {
        "before": "c0c8e4253f3e09f0048780322ca897013da573f5",
        "after": "e81972ed792bd85410bbf48ffd63e7b5a368ea6e"
    },
    "resources/views/workspace/admin/appearance-form.blade.php": {
        "before": "128a923ae1e0ec0ed3a5cc04ed13db330cdbb5c5",
        "after": "94183ea8679cdc421cd10b14e63ca603897dddd9"
    },
    "resources/views/workspace/admin/appearance-index.blade.php": {
        "before": "9fa728823ada006b6a9f5dde25339914ac62fbc6",
        "after": "0d76de58ec6881a22aa3c3d7c1037496442cac04"
    },
    "resources/views/workspace/admin/footer-columns-editor.blade.php": {
        "before": "be0726bb107d53dde52d1f2a7c86a51cca41a6ee",
        "after": "575c0a5bdd7a02441da5b7961bc1e927723b9df2"
    }
}

BOOT = r"""require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();"""

def require(ok, reason):
    if not ok:
        raise RuntimeError(reason)

def blob(data):
    return hashlib.sha1(b'blob '+str(len(data)).encode()+b'\0'+data).hexdigest()

def fingerprint(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None

def target(rel):
    p=SITE/rel
    require(p.parent.is_dir() and p.parent.resolve()==p.parent,'UNSAFE_PARENT:'+rel)
    require(not p.is_symlink() and (not p.exists() or p.is_file()),'UNSAFE_TARGET:'+rel)
    return p

def state(rel):
    p=target(rel)
    return blob(p.read_bytes()) if p.exists() else None

os.umask(0o077)
require(os.geteuid()==0,'RUN_AS_ROOT')
require(SITE.is_dir() and SITE.resolve()==SITE,'INVALID_SITE')
lock=open('/var/lock/learncambodia-pr186-incremental.lock','a')
fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
report=Path(tempfile.mkdtemp(prefix='ui36-2-footer-simple-publishing-preview.',dir='/var/backups/learncambodia'))
print('REPORT='+str(report),flush=True)
env=os.environ.copy()
if Path('/root/learncambodia-github-auth/gh').is_dir():
    env['GH_CONFIG_DIR']='/root/learncambodia-github-auth/gh'
env.update({'GH_PAGER':'cat','GH_PROMPT_DISABLED':'1'})
seq=0

def run(args,label='command',timeout=120):
    global seq
    seq+=1
    p=subprocess.run(args,cwd=SITE,env=env,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout)
    (report/f'{seq:03d}-{label}.stderr').write_bytes(p.stderr)
    if p.returncode:
        (report/f'{seq:03d}-{label}.stdout').write_bytes(p.stdout)
        raise RuntimeError(label.upper()+'_FAILED_EXIT_'+str(p.returncode))
    return p.stdout

def php(code):
    return run(['runuser','-u','www','--',PHP,'-d','display_errors=0','-r',BOOT+code],'runtime')

def artisan(*args):
    return run(['runuser','-u','www','--',PHP,'artisan',*args],'artisan')

def pr_check():
    p=json.loads(run(['gh','api',f'repos/{REPO}/pulls/192'],'pr'))
    require(p['state']=='open' and p['head']['sha']==HEAD and p['base']['sha']==BASE and p['base']['ref']=='release/mcp-phase5c1-deployed','PR_HEAD_BASE_OR_STATE_CHANGED')

def runtime():
    return json.loads(php(r"""
$rows=App\Models\AppearanceRevision::where('section','footer')->orderBy('id')->get()->toArray();
$pending=App\Models\AppearanceRevision::where('section','footer')->find(9);
$latest=App\Models\AppearanceRevision::where('section','footer')->whereIn('status',['draft','pending_review','approved'])->latest('id')->first();
if (!$pending || $pending->status!=='pending_review' || $latest?->id!==9 ||
    !is_array($pending->settings['footer_columns']??null)) exit(67);
echo json_encode(['down'=>$app->isDownForMaintenance(),'version'=>$app->version(),'config_cached'=>$app->configurationIsCached(),'routes_cached'=>$app->routesAreCached(),'revision9_sha256'=>hash('sha256',json_encode($pending->toArray(),JSON_THROW_ON_ERROR)),'revision9_status'=>$pending->status,'footer_revisions_sha256'=>hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR)),'live'=>(bool)config('social-publishing.enabled'),'scheduler'=>(bool)config('social-publishing.scheduler_enabled'),'oauth'=>(bool)config('social-page-oauth.enabled'),'member'=>(bool)config('social-publishing.linkedin_member_enabled')],JSON_THROW_ON_ERROR);
"""))

def routes():
    r=json.loads(artisan('route:list','--json'))
    require(isinstance(r,list) and r,'INVALID_ROUTE_INVENTORY')
    return sorted(json.dumps({k:x.get(k) for k in ('domain','method','uri','name','action','middleware')},sort_keys=True) for x in r)

def footer_render():
    # Hash rendered markup, ignoring whitespace-only Blade branch changes.
    # No response bodies or stored appearance text are printed or saved.
    return json.loads(php(r"""
$results=[];
foreach (['en','km','zh'] as $locale) {
    app()->setLocale($locale);
    $html=view('partials.footer')->render();
    $html=preg_replace('/>\s+</u','><',trim($html));
    if (!is_string($html) || !str_contains($html,'data-footer-columns') ||
        !str_contains($html,'data-footer-bottom') || !str_contains($html,'data-footer-social') ||
        !str_contains($html,'<img data-footer-heritage') || !str_contains($html,'footer-angkor-photo-v2.css') || !str_contains($html,'angkor-wat-ambralina-9b34b81e.jpg')) exit(64);
    $results[$locale]=hash('sha256',$html);
}
echo json_encode($results,JSON_THROW_ON_ERROR);
"""))

def install(data,p,meta):
    fd,name=tempfile.mkstemp(prefix='.ui36-',dir=p.parent)
    try:
        with os.fdopen(fd,'wb') as f:
            f.write(data)
            f.flush()
            os.fsync(f.fileno())
        os.chown(name,meta.st_uid,meta.st_gid)
        os.chmod(name,stat.S_IMODE(meta.st_mode))
        os.replace(name,p)
    finally:
        if os.path.exists(name):
            os.unlink(name)

def clear_views():
    artisan('view:clear')

def protected_inventory():
    paths=[SITE/'.env',CRON,SITE/'composer.json',SITE/'composer.lock',SITE/'routes/web.php',
        SITE/'routes/console.php',SITE/'routes/admin-social-media.php',SITE/'app/Support/Appearance.php',
        SITE/'app/Models/AppearanceRevision.php',SITE/'app/Support/ApprovalAudit.php',
        SITE/'resources/views/partials/footer.blade.php',SITE/'app/Support/FooterColumns.php',
        SITE/'public/js/footer-columns-editor.js',SITE/'resources/views/workspace/admin/reviews.blade.php',
        SITE/'app/Support/PlatformBranding.php',SITE/'app/Support/WorkspaceMenu.php',
        SITE/'resources/views/layouts/workspace.blade.php',SITE/'resources/views/components/workspace-icon.blade.php',
        SITE/'config/social-publishing.php',SITE/'config/social-page-oauth.php',
        SITE/'app/Support/PagePublishing.php',SITE/'app/Support/SocialPostDelivery.php',
        SITE/'public/build/manifest.json',SITE/'public/css/footer-angkor-photo-v2.css',
        SITE/'public/images/heritage/angkor-wat-ambralina-9b34b81e.jpg']
    paths.extend(sorted(p for d in [SITE/'public/css',SITE/'public/build',SITE/'database/migrations'] if d.is_dir() for p in d.rglob('*') if p.is_file()))
    return {str(p):fingerprint(p) for p in paths}

try:
    pr_check()
    runs=json.loads(run(['gh','api','--method','GET',f'repos/{REPO}/actions/runs','-f','head_sha='+HEAD,'-f','event=pull_request','-F','per_page=100'],'ci'))['workflow_runs']
    require(len(runs)==21 and all(r['head_sha']==HEAD and r['status']=='completed' and r['conclusion']=='success' for r in runs),'CI_NOT_21_OF_21')
    print('CI_21_OF_21=PASS',flush=True)
    before=runtime()
    require(not before['down'],'SITE_ALREADY_IN_MAINTENANCE')
    print('PENDING_FOOTER_REVISION_9_BASELINE=PASS',flush=True)
    oldroutes=routes()
    oldfooter=footer_render()
    protected=protected_inventory()
    for rel in ('public/css/footer-angkor-photo-v2.css','public/images/heritage/angkor-wat-ambralina-9b34b81e.jpg'):
        require(protected.get(str(SITE/rel)) is not None,'LIVE_HERITAGE_ASSET_MISSING:'+rel)
    print('LIVE_ANGKOR_PHOTO_AND_CSS_BASELINE=PASS',flush=True)
    preserved = {
        'resources/views/partials/footer.blade.php':'145eb6d7e0e168725eccd9f530912120afd2d17c',
        'app/Support/FooterColumns.php':'40f17542cbd6e78da7c1af9bd990032887c06b46',
        'public/js/footer-columns-editor.js':'49dfe8180b2b6a3f5ec6a195a6cfb0a49c9949ef',
        'resources/views/workspace/admin/reviews.blade.php':'14e19726b93c7823002e295197d5c853fdcd1d88',
    }
    require(all(state(rel)==sha for rel,sha in preserved.items()),'UI361_PRESERVED_SOURCE_MISMATCH')
    require(len(MANIFEST)==5,'RUNTIME_SCOPE_COUNT')
    original,staged,metadata={},{},{}
    for rel,pin in MANIFEST.items():
        p=target(rel)
        current=state(rel)
        require(current in (pin['before'],pin['after']),'LIVE_BASELINE_MISMATCH:'+rel+':'+str(current))
        original[rel]=current
        if current==pin['after']:
            continue
        data=run(['gh','api','-H','Accept: application/vnd.github.raw+json',f'repos/{REPO}/contents/{rel}?ref={HEAD}'],'fetch')
        require(blob(data)==pin['after'],'CANDIDATE_BLOB_MISMATCH:'+rel)
        sp=report/'stage'/rel
        sp.parent.mkdir(parents=True,exist_ok=True)
        sp.write_bytes(data)
        if rel.endswith('.php') and not rel.endswith('.blade.php'):
            run([PHP,'-n','-l',str(sp)],'php-lint')
        if rel.endswith('.js'):
            if shutil.which('node'):
                run(['node','--check',str(sp)],'js-lint')
            else:
                print('LOCAL_NODE_UNAVAILABLE; PINNED_JS_AND_CI_ACCEPTED',flush=True)
        metadata[rel]=p.stat()
        if p.exists():
            bp=report/'original'/rel
            bp.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(p,bp)
        staged[rel]=data
    (report/'original-state.json').write_text(json.dumps(original,indent=2))
    (report/'public-footer-before.json').write_text(json.dumps(oldfooter,indent=2))
    print('BASELINE_AND_PINNED_BLOBS=PASS',flush=True)
    print('RUNTIME_FILES=5; FILES_TO_UPDATE='+str(len(staged)),flush=True)
    require(all(state(r)==v for r,v in original.items()),'SOURCE_CHANGED_DURING_STAGING')
    require(protected_inventory()==protected,'PROTECTED_FILES_CHANGED_DURING_STAGING')
    require(runtime()==before and routes()==oldroutes and footer_render()==oldfooter,'RUNTIME_CHANGED_DURING_STAGING')
    changed=[]
    maintenance=False
    try:
        pr_check()
        if staged:
            artisan('down','--retry=15')
            maintenance=True
            for rel in sorted(staged,key=lambda r:0 if original[r] is None else 2 if r.startswith('app/Http/') else 1):
                require(state(rel)==original[rel],'LIVE_SOURCE_CHANGED:'+rel)
                install(staged[rel],target(rel),metadata[rel])
                changed.append(rel)
            clear_views()
        for rel in MANIFEST:
            if rel.endswith('.blade.php'):
                compiled=php('echo app("blade.compiler")->compileString(file_get_contents('+json.dumps(str(SITE/rel))+'));')
                fp=report/'compiled.php'
                fp.write_bytes(compiled)
                run([PHP,'-n','-l',str(fp)],'blade-lint')
        print('BLADE_COMPILATION=PASS',flush=True)
        php(r"""
$pending=App\Models\AppearanceRevision::where('section','footer')->findOrFail(9);
$data=app(App\Http\Controllers\Workspace\AdminAppearanceController::class)->edit('footer')->getData();
if (($data['revision']?->id??null)!==9 || ($data['footerVersion']??null)!==9 ||
    ($data['pendingRevision']??null)!==null ||
    $data['footerColumns']!==$pending->settings['footer_columns']) exit(68);
App\Support\FooterColumns::validate($data['footerColumns']);
""")
        form=(SITE/'resources/views/workspace/admin/appearance-form.blade.php').read_text()
        require('name="footer_action" value="save"' in form and 'name="footer_action" value="publish"' in form and '>Go Live<' in form,'SIMPLE_PUBLISHING_ACTIONS_MISSING')
        print('REVISION_9_EDITABLE_WITHOUT_PUBLICATION=PASS',flush=True)
        print('SAVE_AND_GO_LIVE_ACTIONS=PASS',flush=True)
        require(routes()==oldroutes,'ROUTE_INVENTORY_CHANGED')
        require(all(state(r)==v['after'] for r,v in MANIFEST.items()),'FINAL_BLOB_MISMATCH')
        require(protected_inventory()==protected,'PROTECTED_FILES_CHANGED')
        after=runtime()
        require(all(after[k]==before[k] for k in before if k!='down'),'RUNTIME_OR_FOOTER_REVISION_CHANGED')
        require(footer_render()==oldfooter,'PUBLIC_FOOTER_RENDER_CHANGED')
        print('PUBLIC_FOOTER_RENDER_EN_KM_ZH_UNCHANGED=PASS',flush=True)
        print('LIVE_ANGKOR_PHOTO_AND_CSS_UNCHANGED=PASS',flush=True)
        print('REVISION_9_AND_ALL_FOOTER_REVISIONS_UNCHANGED=PASS',flush=True)
        if maintenance:
            artisan('up')
            maintenance=False
        require(runtime()==before,'FINAL_RUNTIME_MISMATCH')
        js='public/js/footer-columns-editor.js'
        asset=run(['curl','-fsS','--max-time','20','--max-filesize','1048576','https://learncambodia.com/js/footer-columns-editor.js?v=1'],'public-asset',timeout=30)
        require(blob(asset)==state(js),'PUBLIC_JS_FINGERPRINT_MISMATCH')
        print('FOOTER_EDITOR_JS_DELIVERY=PASS',flush=True)
        print('EXISTING_ROUTES_SETTINGS_CSS_VITE_AND_CRON_UNCHANGED=PASS',flush=True)
        print('NO_DATABASE_MIGRATIONS_NO_FOOTER_REVISION_WRITES_NO_PROVIDER_REQUESTS',flush=True)
        print('UI362_FOOTER_PREVIEW=PASS',flush=True)
    except BaseException:
        if changed:
            if not maintenance:
                artisan('down','--retry=15')
                maintenance=True
            for rel in reversed(changed):
                require(state(rel)==MANIFEST[rel]['after'],'ROLLBACK_SOURCE_DRIFT:'+rel)
                if original[rel] is None:
                    target(rel).unlink()
                else:
                    install((report/'original'/rel).read_bytes(),target(rel),metadata[rel])
            clear_views()
            require(all(state(r)==v for r,v in original.items()),'ROLLBACK_SOURCE_MISMATCH')
            require(routes()==oldroutes and footer_render()==oldfooter,'ROLLBACK_RENDER_OR_ROUTE_MISMATCH')
            print('ROLLBACK_SOURCE_AND_FOOTER=PASS',flush=True)
        if maintenance:
            artisan('up')
        raise
except BaseException as exc:
    print('UI362_FOOTER_PREVIEW_BLOCKED='+str(exc) if isinstance(exc,RuntimeError) else 'UI36_FOOTER_PREVIEW_BLOCKED='+type(exc).__name__,flush=True)
    print('PRIVATE_REPORT='+str(report),flush=True)
    raise SystemExit(1)
