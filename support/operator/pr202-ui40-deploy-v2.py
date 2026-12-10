#!/usr/bin/env python3
"""UI.40: verified source and Carbon-only staged dependency upgrade.
"""
import fcntl
import hashlib
import json
import os
from pathlib import Path
import stat
import signal
import time
import subprocess
import tempfile
import shutil
from html.parser import HTMLParser
from urllib.parse import urlsplit

SITE = Path('/www/wwwroot/learncambodia.com')
PHP = '/www/server/php/85/bin/php'
FPM = Path('/www/server/php/85/sbin/php-fpm')
FPM_CONFIG = Path('/www/server/php/85/etc/php-fpm.conf')
REPO = 'dombong2026/learncambodia'
HEAD = '935caa86f84d85087b9db460eafcd4f2f19765b2'
BASE = 'f9d5e14f2888113e7806ffe5ec9b9b3e441c5f9e'
FILES = {
    'app/Http/Controllers/Workspace/StudentEnrollmentController.php': ('2b5d9f758c624916102bd2e88c97c14a28638862', 'e086d2e256054e0658171e78ebff7c0e889fada1'),
    'resources/views/components/learning-manager-row.blade.php': ('bdc18151546941d58eea4ed016c3b6674905c632', '4be707e5b85cd175547c6f943ea75349d562fc51'),
    'resources/views/workspace/student/enrollments.blade.php': ('5564099f84473582660dca585601f38522052cd5', '7f50d108d50730db9fa86dc386e23b9d1a3ae5df'),
    'resources/views/workspace/student/course-catalog.blade.php': ('78a1be327f61fd886d62356b295cff5ebdd1227a', '23e322418dae7d57e1a1df97d2827c7562a5e876'),
    'resources/views/courses/show.blade.php': ('d146df5709771051109c7944fb0aba7a52acccb2', '2aae73806185a5225dcbef69a6d4ecad3e8fcd60'),
    'lang/en/enrollment.php': (None, '64c986823b077a49402164a04a418906bf174ab5'),
    'lang/km/enrollment.php': (None, '51268cf5f16bc70901bf96b581ff099eecc3a679'),
    'lang/zh/enrollment.php': (None, 'c48b502779160ff01b5f41f339a502df317d80f8'),
    'composer.lock': ('12d20ef1d53afe26f776d121932103abcdbb6a55', 'c364563fa0c81e2e62745319ec5c1643c2c8cdd5'),
}
GUARDS = ['composer.json', 'routes/web.php', 'app/Http/Controllers/LearningHubController.php',
          'resources/views/learning/recommendations.blade.php', 'app/Support/CoursePricing.php',
          'app/Support/LearningAccess.php', 'app/Http/Controllers/Workspace/AdminReviewController.php',
          'app/Http/Controllers/Workspace/AdminSmtpController.php', 'resources/views/workspace/admin/smtp.blade.php',
          'resources/views/partials/header.blade.php', 'resources/views/components/assessment-result-layout.blade.php']
CARBON_REF = '43b160763c066ffa86450b215fde6253e5c866b1'
CARBON_OLD = 'ce0e5636fae7d1e99856eb70cae4c719a284aa08'
EXPECTED_RUNS = {
 'Release acceptance - isolated MySQL, browser engines and security',
 'MCP Analytics READ Regression', 'QA Vite asset artifact - pinned source (no deployment)',
 'MCP OAuth Live Overlay Operator Safety', 'MCP Passport Phase 2B Live Code Safety',
 'MCP OAuth Phase 2A Operator Safety', 'MCP Passport Phase 2B Operator Preflight Safety',
 'MCP OAuth Discovery Phase 2A Preflight', 'MCP OAuth Passport Compatibility (Isolated)',
 'MCP Direct Bridge Menu Password Acceptance', 'Campaign Course Builder UX regression',
 'Campaign Module Duplicate Media acceptance', 'Campaign Course Workspace acceptance',
 'MCP Passport Phase 2B Isolated Regression', 'MCP Browser Admin CRUD Bridge acceptance',
 'Campaign Unit Assessment acceptance', 'MCP Management foundation acceptance',
 'v0.0.1 Foundation Quality', 'MCP Passport Phase 2B MySQL Acceptance',
 'Multi-Campaign homepage preflight', 'Campaign Studio premium UI preflight',
}

def require(ok, message):
    if not ok:
        raise RuntimeError(message)

def run(*args):
    return subprocess.check_output(args, cwd=SITE, stderr=subprocess.PIPE, timeout=180)

def api(path, raw=False):
    return run('gh', 'api', '-H', 'Accept: application/vnd.github.raw+json' if raw else 'Accept: application/vnd.github+json', path)

def blob(data):
    return hashlib.sha1(b'blob '+str(len(data)).encode()+b'\0'+data).hexdigest()

def safe_path(path):
    p = SITE/path
    require(p.resolve(strict=False) == p, 'Unexpected symlink: '+str(p))
    require(p.parent.is_dir(), 'Missing parent: '+str(p.parent))
    return p

def fingerprint(p):
    require(not p.is_symlink(), 'Symlink: '+str(p))
    if not p.exists(): return None
    require(p.is_file(), 'Not regular file: '+str(p))
    return blob(p.read_bytes())

def meta(p):
    s=p.stat()
    return (s.st_uid, s.st_gid, stat.S_IMODE(s.st_mode))

def atomic(p, data, info):
    fd, tmp = tempfile.mkstemp(prefix='.ui40-', dir=p.parent)
    try:
        with os.fdopen(fd, 'wb') as f:
            f.write(data); f.flush(); os.fsync(f.fileno())
        os.chown(tmp, info[0], info[1]); os.chmod(tmp, info[2]); os.replace(tmp,p)
    finally:
        if os.path.exists(tmp): os.unlink(tmp)

def fpm_masters():
    """Identify only aaPanel PHP 8.5's root-owned master, never other PHP services."""
    executable = FPM.resolve(strict=True)
    config = str(FPM_CONFIG)
    masters = []
    for proc in Path('/proc').iterdir():
        if not proc.name.isdigit():
            continue
        try:
            if proc.stat().st_uid != 0 or (proc/'exe').resolve(strict=True) != executable:
                continue
            title = (proc/'cmdline').read_bytes().replace(b'\0', b' ').strip().decode(errors='replace')
            if title == 'php-fpm: master process ('+config+')':
                masters.append(int(proc.name))
        except (FileNotFoundError, ProcessLookupError, PermissionError, OSError):
            continue
    return masters

def fpm_preflight():
    require(FPM.is_file() and FPM_CONFIG.is_file(), 'Expected PHP 8.5 FPM binary/config missing')
    require(FPM.resolve().is_relative_to(Path('/www/server/php/85')), 'Unexpected FPM executable')
    require(FPM_CONFIG.resolve().is_relative_to(Path('/www/server/php/85')), 'Unexpected FPM config')
    require(FPM.stat().st_uid==0 and FPM_CONFIG.stat().st_uid==0, 'Unexpected FPM ownership')
    masters=fpm_masters()
    require(len(masters)==1, 'Cannot uniquely identify running PHP 8.5 FPM master; no live changes')
    run(str(FPM), '-t', '-y', str(FPM_CONFIG))
    print('PHP85_FPM_PREFLIGHT=PASS', flush=True)

def fpm_children(pid):
    try:
        return {int(x) for x in Path(f'/proc/{pid}/task/{pid}/children').read_text().split()}
    except FileNotFoundError:
        return set()

def reload_fpm(stage):
    masters=fpm_masters()
    require(len(masters)==1, 'Cannot uniquely identify PHP 8.5 FPM master for '+stage)
    pid=masters[0]
    old_workers=fpm_children(pid)
    # Recheck identity immediately before signalling. SIGUSR2 is FPM's graceful reload.
    require(fpm_masters()==[pid], 'FPM master changed before reload')
    os.kill(pid, signal.SIGUSR2)
    deadline=time.monotonic()+45
    time.sleep(2)
    while time.monotonic()<deadline:
        current=fpm_masters()
        if len(current)==1 and not any(Path(f'/proc/{worker}').exists() for worker in old_workers):
            print(stage.upper()+'_PHP85_FPM_GRACEFUL_RELOAD=PASS',flush=True)
            return
        time.sleep(1)
    raise RuntimeError('PHP 8.5 FPM workers did not drain/reload within 45 seconds: '+stage)


def command(args, cwd, log, timeout=600, env=None):
    with log.open('wb') as stream:
        result = subprocess.run(args, cwd=cwd, env=env, umask=0o022, stdout=stream, stderr=subprocess.STDOUT, timeout=timeout)
    require(result.returncode == 0, 'Command failed; private diagnostic: '+str(log))


def packages(lock, dev):
    return {p['name']: (p['version'], p.get('source', {}).get('reference') or p.get('dist', {}).get('reference'))
            for p in lock['packages'] + (lock['packages-dev'] if dev else [])}


def installed(vendor):
    data=json.loads((vendor/'composer/installed.json').read_text())
    require(isinstance(data, dict) and isinstance(data.get('dev'), bool), 'Unsupported installed.json structure')
    return data['dev'], {p['name']: (p['version'], p.get('source', {}).get('reference') or p.get('dist', {}).get('reference')) for p in data['packages']}


def vendor_manifest(vendor):
    # Every unrelated vendor file, directory and symlink must survive byte-for-byte.
    # Composer-generated metadata and the Carbon executable proxy are allowed to change.
    excluded={'composer','nesbot/carbon','autoload.php','bin/carbon'}
    result={}
    for root, dirs, names in os.walk(vendor, followlinks=False):
        for name in sorted(dirs+names):
            p=Path(root)/name; rel=p.relative_to(vendor).as_posix()
            if rel in excluded:
                if name in dirs: dirs.remove(name)
                continue
            st=p.lstat(); mode=stat.S_IMODE(st.st_mode)
            if p.is_symlink(): digest=('link',os.readlink(p))
            elif p.is_dir(): digest=('dir',)
            elif p.is_file():
                h=hashlib.sha256()
                with p.open('rb') as f:
                    for chunk in iter(lambda: f.read(1024*1024), b''): h.update(chunk)
                digest=('file',h.hexdigest())
            else: raise RuntimeError('Unexpected vendor entry: '+rel)
            result[rel]=(mode,st.st_uid,st.st_gid,digest)
    return result


def check_carbon(vendor, expected):
    p=vendor/'autoload.php'
    php="require $argv[1]; echo Composer\\InstalledVersions::getPrettyVersion('nesbot/carbon').' '.Composer\\InstalledVersions::getReference('nesbot/carbon'); if (!class_exists(Carbon\\CarbonImmutable::class)) exit(2);"
    actual=run(PHP,'-r',php,str(p)).decode().strip()
    require(actual==' '.join(expected), 'Carbon autoload version/reference mismatch')


def stage_dependencies(work, newlock):
    vendor=safe_path('vendor'); require(vendor.is_dir(),'Missing production vendor directory')
    require(vendor.stat().st_dev==work.stat().st_dev,'Recovery directory and vendor must share filesystem')
    for rel in ['composer','nesbot','nesbot/carbon']:
        p=vendor/rel
        require(p.is_dir() and p.resolve()==p,'Unexpected linked dependency directory: '+rel)
    for rel in ['composer','nesbot/carbon']:
        require(not any(p.is_symlink() for p in (vendor/rel).rglob('*')),'Unexpected symlink in updated dependency tree: '+rel)
    original=json.loads((SITE/'composer.lock').read_text()); candidate=json.loads(newlock)
    dev, live=installed(vendor)
    require(live==packages(original,dev),'Installed dependency baseline differs from live lock; no live changes')
    old=packages(original,dev); new=packages(candidate,dev)
    require(old.get('nesbot/carbon')==('3.15.1',CARBON_OLD) and new.get('nesbot/carbon')==('3.15.2',CARBON_REF),'Unexpected Carbon package pin')
    require({k:v for k,v in old.items() if k!='nesbot/carbon'}=={k:v for k,v in new.items() if k!='nesbot/carbon'},'Unexpected dependency changes')
    require(fingerprint(safe_path('composer.json'))=='77ff457c5c13e1a433ad7fda0ccdc8d00aa23a21','Composer manifest drift')
    check_carbon(vendor,old['nesbot/carbon'])
    print('LIVE_DEPENDENCY_BASELINE=PASS',flush=True)
    stage=work/'stage'; stage.mkdir()
    shutil.copy2(SITE/'composer.json',stage/'composer.json'); (stage/'composer.lock').write_bytes(newlock)
    # No environment files, database, public assets or credentials copied.
    # Preserve app autoload roots for Composer optimized class maps.
    for name in ['app','database/factories','database/seeders']+(['tests'] if dev else []):
        src=SITE/name; dst=stage/name
        require(src.is_dir() and not src.is_symlink(),'Missing or linked autoload root: '+name)
        dst.parent.mkdir(parents=True,exist_ok=True); subprocess.run(['cp','-a','--',str(src),str(dst)],check=True,timeout=180)
    sv=stage/'vendor'; subprocess.run(['cp','-a','--',str(vendor),str(sv)],check=True,timeout=600)
    before=vendor_manifest(vendor)
    require(before==vendor_manifest(sv),'Staged vendor copy differs from live vendor')
    composer=next((Path(p) for p in ['/www/server/php/85/bin/composer','/usr/local/bin/composer','/usr/bin/composer',shutil.which('composer') or '/nonexistent'] if Path(p).is_file()),None)
    require(composer is not None,'Composer executable not found')
    # Do not inherit Composer manifest, vendor, bin, cache or global-config overrides.
    # Bind both the process working directory and manifest to this private stage.
    home=work/'composer-home'; home.mkdir(mode=0o700)
    cache=work/'composer-cache'; cache.mkdir(mode=0o700)
    env={k:v for k,v in os.environ.items() if not k.startswith('COMPOSER')}
    env.update(COMPOSER=str(stage/'composer.json'),COMPOSER_VENDOR_DIR='vendor',
               COMPOSER_BIN_DIR='vendor/bin',COMPOSER_HOME=str(home),COMPOSER_CACHE_DIR=str(cache),
               COMPOSER_ALLOW_SUPERUSER='1',COMPOSER_NO_INTERACTION='1',COMPOSER_PROCESS_TIMEOUT='300')
    prefix=[PHP,str(composer),'--working-dir='+str(stage),'--no-interaction','--no-plugins']
    for setting,expected in [('vendor-dir',sv),('bin-dir',sv/'bin')]:
        result=subprocess.run(prefix+['config',setting,'--absolute'],cwd=stage,env=env,
                              capture_output=True,text=True,timeout=60)
        require(result.returncode==0 and Path(result.stdout.strip()).resolve()==expected.resolve(),
                'Composer isolation preflight failed: '+setting)
    require(blob((stage/'composer.lock').read_bytes())==FILES['composer.lock'][1],'Staged lock pin changed')
    print('COMPOSER_STAGE_ISOLATION=PASS',flush=True)
    args=prefix+['install','--no-scripts','--prefer-dist','--no-progress','--optimize-autoloader']
    if not dev: args.append('--no-dev')
    command(args,stage,work/'composer-stage.log',env=env)
    require((stage/'composer.lock').read_bytes()==newlock,'Composer changed the accepted lock')
    afterdev, after=installed(sv)
    if afterdev!=dev or after!=new:
        print('EXPECTED_DEV_MODE='+str(dev)+' STAGED_DEV_MODE='+str(afterdev),flush=True)
        for name in sorted(new.keys() | after.keys()):
            if new.get(name)!=after.get(name):
                print('STAGED_PACKAGE_MISMATCH='+name+' EXPECTED='+str(new.get(name))+' ACTUAL='+str(after.get(name)),flush=True)
        raise RuntimeError('Unexpected staged dependency versions; private diagnostic: '+str(work/'composer-stage.log'))
    aftermanifest=vendor_manifest(sv)
    require(before==aftermanifest,'Unexpected unrelated vendor changes; no live changes')
    # Check Composer generated code does not reference the temporary stage path.
    for file in (sv/'composer').glob('*.php'):
        require(str(stage).encode() not in file.read_bytes(),'Absolute staging path in generated Composer file: '+file.name)
    # Match ownership and permissions of the previous package/metadata trees for existing files.
    for rel in ['nesbot/carbon','composer','autoload.php','bin/carbon']:
        src=vendor/rel; dst=sv/rel
        if not dst.exists(): continue
        items=[dst]+(list(dst.rglob('*')) if dst.is_dir() else [])
        for q in items:
            if q.is_symlink(): continue
            p=vendor/q.relative_to(sv)
            if p.exists() and not p.is_symlink(): info=meta(p)
            else:
                owner=meta(src if src.exists() and not src.is_symlink() else vendor)
                info=(owner[0],owner[1],stat.S_IMODE(q.stat().st_mode))
            os.chown(q,info[0],info[1]); os.chmod(q,info[2])
    check_carbon(sv,new['nesbot/carbon'])
    command(prefix+['audit','--locked','--no-dev'],stage,work/'composer-audit.log',env=env)
    print('CARBON_3_15_2_STAGED=PASS\nUNRELATED_VENDOR_FILES=UNCHANGED\nCOMPOSER_AUDIT=PASS',flush=True)
    return sv, before, dev


class CourseLinks(HTMLParser):
    def __init__(self): super().__init__(); self.paths=[]
    def handle_starttag(self,tag,attrs):
        if tag!='a': return
        href=dict(attrs).get('href') or ''; url=urlsplit(href)
        if url.netloc not in ('','learncambodia.com') or url.scheme not in ('','https'): return
        parts=url.path.strip('/').split('/')
        if len(parts)==2 and parts[0]=='courses' and parts[1]: self.paths.append(url.path+'?lang=en')


def smoke(work,stage,course=None):
    def get(label,path,login=False):
        headers=work/(stage+'-'+label+'.headers'); body=work/(stage+'-'+label+'.html')
        info=run('curl','--silent','--show-error','--location','--max-time','30','--max-redirs','3','-D',str(headers),'-o',str(body),'-w','%{http_code}\n%{url_effective}','https://learncambodia.com'+path).decode().splitlines()
        require(len(info)==2 and info[0]=='200' and body.stat().st_size>500,'HTTP smoke failed: '+label+' status='+str(info[:1]))
        final=urlsplit(info[1]); require(final.scheme=='https' and final.netloc=='learncambodia.com','Unexpected redirect: '+label)
        require(final.path==('/login' if login else urlsplit(path).path),'Unexpected final path: '+label)
        return body.read_text(errors='replace')
    catalog=get('catalog','/courses?lang=en')
    if course is None:
        parser=CourseLinks(); parser.feed(catalog); require(parser.paths,'No public course link found in catalog'); course=parser.paths[0]
    get('course',course); get('recommendations','/recommendations?lang=en'); get('login','/login?lang=en'); get('private-enrollments','/account/enrollments?lang=en',True)
    print(stage.upper()+'_HTTP_SMOKE=5/5_PASS',flush=True)
    return course


def main():
    require(os.geteuid()==0,'Run with sudo'); require(SITE.resolve()==SITE and SITE.is_dir(),'Unexpected site path')
    os.umask(0o077)
    if Path('/root/learncambodia-github-auth/gh').is_dir(): os.environ['GH_CONFIG_DIR']='/root/learncambodia-github-auth/gh'
    os.environ.update(GH_PROMPT_DISABLED='1',GH_PAGER='cat',GIT_TERMINAL_PROMPT='0')
    with open('/run/lock/learncambodia-ui40-deploy.lock','a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        pr=json.loads(api(f'repos/{REPO}/pulls/202'))
        require(pr['head']['sha']==HEAD and pr['base']['sha']==BASE and pr['state']=='open' and pr['base']['ref']=='release/mcp-phase5c1-deployed','PR pin changed')
        runs=json.loads(api(f'repos/{REPO}/actions/runs?head_sha={HEAD}&event=pull_request&per_page=100'))['workflow_runs']
        require(len(runs)==21 and {r['name'] for r in runs}==EXPECTED_RUNS and all(r['head_sha']==HEAD and r['status']=='completed' and r['conclusion']=='success' for r in runs),'CI not exactly 21/21 success')
        print('PINNED_CANDIDATE=PASS\nCI_21_OF_21=PASS',flush=True)
        root=Path('/var/backups/learncambodia'); root.mkdir(mode=0o700,parents=True,exist_ok=True)
        if root.stat().st_dev!=safe_path('vendor').stat().st_dev: root=SITE.parent
        work=Path(tempfile.mkdtemp(prefix='ui40.',dir=root)); print('RECOVERY='+str(work),flush=True)
        originals={}; staged={}; metadata={}; mismatches=[]
        for path,(before,after) in FILES.items():
            actual=fingerprint(safe_path(path))
            if actual!=before: mismatches.append(f'{path} EXPECTED={before} ACTUAL={actual}')
        if mismatches:
            for x in mismatches: print('BASELINE_DRIFT='+x,flush=True)
            print('NO_LIVE_FILE_CHANGES',flush=True); raise RuntimeError('Unreviewed live drift; stop')
        print('LIVE_BASELINE=9/9_PASS',flush=True)
        guards={path:fingerprint(safe_path(path)) for path in GUARDS}; require(all(guards.values()),'Missing guarded file')
        compile_php=r'''require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); file_put_contents($argv[2], $app->make('blade.compiler')->compileString(file_get_contents($argv[1])));'''
        for i,(path,(before,after)) in enumerate(FILES.items()):
            p=safe_path(path); originals[path]=p.read_bytes() if before else None; metadata[path]=meta(p if before else p.with_name('frontend.php'))
            if before:
                backup=work/'original'/path; backup.parent.mkdir(parents=True,exist_ok=True); backup.write_bytes(originals[path])
            data=api(f'repos/{REPO}/contents/{path}?ref={HEAD}',raw=True); require(blob(data)==after,'Candidate blob mismatch: '+path)
            staged[path]=data; out=work/'candidate'/path; out.parent.mkdir(parents=True,exist_ok=True); out.write_bytes(data)
            if path.endswith('.blade.php'):
                compiled=work/f'compiled-{i}.php'; run(PHP,'-r',compile_php,str(out),str(compiled)); run(PHP,'-l',str(compiled))
            elif path.endswith('.php'): run(PHP,'-l',str(out))
        (work/'manifest.json').write_text(json.dumps({'candidate':HEAD,'baseline':BASE,'files':FILES,'metadata':metadata,'guards':guards,'old_carbon':CARBON_OLD,'new_carbon':CARBON_REF},indent=2))
        print('CANDIDATE_FINGERPRINTS=9/9_PASS\nPHP_AND_COMPILED_BLADE_LINT=8/8_PASS',flush=True)
        fpm_preflight(); course=smoke(work,'preflight')
        sv, vendor_before, dev=stage_dependencies(work,staged['composer.lock'])
        for path,(before,_) in FILES.items(): require(fingerprint(safe_path(path))==before,'Concurrent live drift: '+path)
        for path,h in guards.items(): require(fingerprint(safe_path(path))==h,'Concurrent guard drift: '+path)
        vendor=safe_path('vendor'); require(vendor_manifest(vendor)==vendor_before,'Concurrent vendor drift')
        require(installed(vendor)==(dev,packages(json.loads(originals['composer.lock']),dev)),'Concurrent installed metadata drift')
        oldvendor=work/'original-vendor'; touched=[]; vendor_moved=False; newvendor_moved=False
        try:
            # Stage is on the same filesystem; retain the original complete vendor tree.
            os.rename(vendor,oldvendor); vendor_moved=True
            os.rename(sv,vendor); newvendor_moved=True
            for path in sorted(FILES,key=lambda p:0 if p.startswith('lang/') else 2 if p=='composer.lock' else 1):
                atomic(safe_path(path),staged[path],metadata[path]); touched.append(path)
            run(PHP,'artisan','view:clear')
            check_carbon(vendor,('3.15.2',CARBON_REF))
            require(installed(vendor)==(dev,packages(json.loads(staged['composer.lock']),dev)),'Installed package drift after deployment')
            for path,(_,after) in FILES.items(): require(fingerprint(safe_path(path))==after,'Live fingerprint mismatch: '+path)
            for path,h in guards.items(): require(fingerprint(safe_path(path))==h,'Protected file changed: '+path)
            reload_fpm('post'); smoke(work,'post',course)
        except BaseException:
            print('DEPLOYMENT_FAILED; ROLLING_BACK',flush=True)
            if newvendor_moved: os.rename(vendor,work/'failed-vendor')
            if vendor_moved: os.rename(oldvendor,vendor)
            for path in reversed(touched):
                p=safe_path(path)
                if originals[path] is None: p.unlink(missing_ok=True)
                else: atomic(p,originals[path],metadata[path])
            run(PHP,'artisan','view:clear')
            check_carbon(vendor,('3.15.1',CARBON_OLD))
            for path,(before,_) in FILES.items(): require(fingerprint(safe_path(path))==before,'Rollback fingerprint mismatch: '+path)
            for path,h in guards.items(): require(fingerprint(safe_path(path))==h,'Rollback protected file drift: '+path)
            reload_fpm('rollback'); smoke(work,'rollback',course); print('ROLLBACK=PASS',flush=True); raise
        print('LIVE_CARBON=3.15.2\nLIVE_FINGERPRINTS=9/9_PASS\nPROTECTED_FILES=11/11_UNCHANGED\nUI40_DEPLOYMENT=PASS\nNO_DATABASE_MIGRATION; NO_FRONTEND_BUILD; NO_PR_MERGE',flush=True)


if __name__=='__main__':
    try: main()
    except Exception as e:
        print('STOP='+str(e),flush=True); raise SystemExit(1)
