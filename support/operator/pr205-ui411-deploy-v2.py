#!/usr/bin/env python3
"""UI.41.1: incremental header and four locked security updates."""
import ctypes
import fcntl
import hashlib
import json
import os
from pathlib import Path
import runpy
import shutil
import stat
import subprocess
import sys
import tempfile

HEAD='7856a50ce845fe2ca9a9aac79cc390761d882c7b'
BASE='f502f992d19908a1fd4dcf17ca0460df45b44760'
FILES={
 'public/css/lesson-player-ui41.css':('87049a6d8072c7c49828f72f626b6ef8715c3d30','928bd7ca7ec3e5f41b692e02dc2673a11a2b5661'),
 'public/js/lesson-player-ui41.js':('79b0614e75380485f883494bd1c693c7ab3e608d','2a69986bf64b9ff0ee0546b911f6c33dd49e00d9'),
 'resources/views/layouts/focused-learning.blade.php':('96bd71beeea8fb356adf740f8561edd80e19458a','7b331bbd2d380561b400ca3dba8c97e00748bd27'),
 'resources/views/learning/lesson.blade.php':('c35031dcf58a6525eb6d9a38b6f952665bb5e12c','d627e67919814bd5be677a9ed10ea893fcb6b742'),
}
LOCK_OLD='c364563fa0c81e2e62745319ec5c1643c2c8cdd5'
LOCK_NEW='6282990b2e8991f3d9c98c774a153eee5596bbfb'
UPDATES={
 'guzzlehttp/guzzle':(('8.6.0','ba6574fd975ab16f87dc356729a36777c03851e8'),('8.6.4','f2ac974d8335478af49fe4a1dc201e5a338b990d')),
 'guzzlehttp/psr7':(('3.6.0','1fa0f8319c046b7dec80030460254283d851388e'),('3.6.1','6f23394b2526b93712bd77d2036243304c90beaa')),
 'laravel/framework':(('v13.45.0','d511e1f6376ba37d2de4bd30cefc4acbd1b800ea'),('v13.46.0','7129f8a374a0fa604800440050edb827a3d9113e')),
 'league/commonmark':(('2.10.7','8eb53e906fd60c67038d22f1f1cab420ed58b8be'),('2.10.9','ab5ff8c80fd69abaeb4d57d7711d389248f219e4')),
}
EXCLUDED=set(UPDATES)|{'composer','autoload.php'}

def manifest(root,exclude=()):
    result={}
    for base,dirs,names in os.walk(root,followlinks=False):
        for name in sorted(dirs+names):
            p=Path(base)/name
            rel=p.relative_to(root).as_posix()
            if rel in exclude:
                if name in dirs: dirs.remove(name)
                continue
            s=p.lstat()
            if p.is_symlink():
                if not p.resolve().is_relative_to(root):
                    raise RuntimeError('External vendor symlink: '+rel)
                data=('link',os.readlink(p))
            elif p.is_dir(): data=('dir',)
            elif p.is_file():
                h=hashlib.sha256()
                with p.open('rb') as stream:
                    for chunk in iter(lambda:stream.read(1024*1024),b''): h.update(chunk)
                data=('file',h.hexdigest())
            else: raise RuntimeError('Unexpected vendor entry: '+rel)
            result[rel]=(stat.S_IMODE(s.st_mode),s.st_uid,s.st_gid,data)
    return result

def exchange(a,b):
    # Atomic directory exchange, avoiding a moment with no live vendor directory.
    libc=ctypes.CDLL(None,use_errno=True)
    fn=libc.renameat2
    fn.argtypes=[ctypes.c_int,ctypes.c_char_p,ctypes.c_int,ctypes.c_char_p,ctypes.c_uint]
    fn.restype=ctypes.c_int
    if fn(-100,os.fsencode(a),-100,os.fsencode(b),2)!=0:
        err=ctypes.get_errno()
        raise OSError(err,os.strerror(err))

def main():
    if os.geteuid()!=0 or len(sys.argv)!=2: raise RuntimeError('Root and verified helper required')
    os.umask(0o077)
    helper=Path(sys.argv[1])
    if hashlib.sha256(helper.read_bytes()).hexdigest()!='17a67d82fae4e2ec734d4b63f35f309ae7609e108dffe034c10ed8de97ef74b5':
        raise RuntimeError('Helper fingerprint mismatch')
    m=runpy.run_path(str(helper))
    SITE,PHP,REPO=m['SITE'],m['PHP'],m['REPO']
    require,api,blob=m['require'],m['api'],m['blob']
    safe_path,fingerprint,meta,atomic,run=(m[k] for k in ('safe_path','fingerprint','meta','atomic','run'))
    installed,packages=m['installed'],m['packages']
    require(SITE.is_dir() and SITE.resolve()==SITE,'Unexpected live site')
    if Path('/root/learncambodia-github-auth/gh').is_dir(): os.environ['GH_CONFIG_DIR']='/root/learncambodia-github-auth/gh'
    os.environ.update(GH_PROMPT_DISABLED='1',GH_PAGER='cat',GIT_TERMINAL_PROMPT='0')
    with open('/run/lock/learncambodia-ui40-deploy.lock','a') as lock40, open('/run/lock/learncambodia-ui41-deploy.lock','a') as lock41:
        for lock in (lock40,lock41): fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        pr=json.loads(api(f'repos/{REPO}/pulls/205'))
        require(pr['head']['sha']==HEAD and pr['base']['sha']==BASE and pr['base']['ref']=='release/mcp-phase5c1-deployed' and pr['state']=='open' and not pr['draft'],'PR pin changed')
        require(json.loads(api(f'repos/{REPO}/git/ref/heads/release/mcp-phase5c1-deployed'))['object']['sha']==BASE,'Release baseline moved')
        runs=json.loads(api(f'repos/{REPO}/actions/runs?head_sha={HEAD}&event=pull_request&per_page=100'))['workflow_runs']
        require(len(runs)==21 and {r['name'] for r in runs}==m['EXPECTED_RUNS'] and all(r['head_sha']==HEAD and r['status']=='completed' and r['conclusion']=='success' for r in runs),'CI not 21/21')
        print('PINNED_CANDIDATE=PASS\nCI_21_OF_21=PASS',flush=True)
        vendor=safe_path('vendor')
        lockpath=safe_path('composer.lock')
        require(vendor.is_dir(),'Missing live vendor')
        require(fingerprint(safe_path('composer.json'))=='77ff457c5c13e1a433ad7fda0ccdc8d00aa23a21','Composer manifest drift')
        oldlock=api(f'repos/{REPO}/contents/composer.lock?ref=0343d5341218231083d4a35aa76ea3d425c96e3f',raw=True)
        newlock=api(f'repos/{REPO}/contents/composer.lock?ref={HEAD}',raw=True)
        require(blob(oldlock)==LOCK_OLD and blob(newlock)==LOCK_NEW,'Lock fingerprint mismatch')
        old,new=packages(json.loads(oldlock),False),packages(json.loads(newlock),False)
        require(len(old)==len(new)==116 and old.keys()==new.keys(),'Unexpected package inventory size')
        require({k for k in old if old[k]!=new[k]}==set(UPDATES),'Unexpected package changes')
        require(all((old[k],new[k])==v for k,v in UPDATES.items()),'Unexpected security version pins')
        require(old['nesbot/carbon']==new['nesbot/carbon']==('3.15.2',m['CARBON_REF']),'Carbon pin changed')
        live_lock=fingerprint(lockpath)
        require(live_lock in (LOCK_OLD,LOCK_NEW),'Unexpected live lock')
        already_updated=live_lock==LOCK_NEW
        baseline=new if already_updated else old
        original_lock=lockpath.read_bytes()
        def verify_inventory(v,expected):
            require(installed(v)==(False,expected),'Installed package metadata mismatch: '+str(v))
            php=r"""require $argv[1]; $names=['laravel/framework','guzzlehttp/guzzle','guzzlehttp/psr7','league/commonmark','nesbot/carbon']; $out=[]; foreach($names as $n) {$out[$n]=[Composer\InstalledVersions::getPrettyVersion($n),Composer\InstalledVersions::getReference($n)];} foreach(['Illuminate\Foundation\Application','GuzzleHttp\Client','GuzzleHttp\Psr7\Request','League\CommonMark\Environment\Environment','Carbon\CarbonImmutable'] as $c) {if (!class_exists($c)) exit(2);} if (Illuminate\Foundation\Application::VERSION !== ltrim($out['laravel/framework'][0],'v')) exit(3); echo json_encode($out,JSON_THROW_ON_ERROR);"""
            values=json.loads(run(PHP,'-r',php,str(v/'autoload.php')))
            require(all(tuple(values[k])==expected[k] for k in list(UPDATES)+['nesbot/carbon']),'Autoloaded package version/reference mismatch')
        verify_inventory(vendor,baseline)
        print('LIVE_DEPENDENCY_BASELINE=116/116_PASS',flush=True)
        if already_updated: print('SECURITY_UPGRADE_ALREADY_PRESENT=PASS',flush=True)
        def verify_files(index):
            for p,pins in FILES.items(): require(fingerprint(safe_path(p))==pins[index],f'Live fingerprint mismatch: {p}')
        verify_files(0)
        print('LIVE_APP_BASELINE=4/4_PASS',flush=True)
        guard_paths=set(m['GUARDS'])|{
          'resources/views/learning/partials/viewer.blade.php','resources/views/learning/partials/outline.blade.php',
          'resources/views/learning/partials/lesson-resources.blade.php','resources/views/learning/partials/lesson-details.blade.php',
          'resources/views/partials/learning-reader-toolbar.blade.php','public/css/learning-reader.css','public/js/learning-reader.js',
          'public/css/focused-learning.css','public/js/focused-learning.js','lang/en/focused_learning.php','lang/km/focused_learning.php','lang/zh/focused_learning.php',
          'app/Http/Controllers/Workspace/StudentEnrollmentController.php','app/Http/Controllers/Workspace/StudentProgressController.php',
          'app/Http/Controllers/Workspace/StudentLessonQuizController.php','app/Http/Controllers/Workspace/StudentCourseResourceController.php','app/Support/LessonMaterials.php',
          'resources/views/workspace/student/enrollments.blade.php','resources/views/workspace/student/course-catalog.blade.php','resources/views/courses/show.blade.php',
        }
        require(not guard_paths.intersection(FILES),'Protected file overlaps deployment')
        guards={p:fingerprint(safe_path(p)) for p in sorted(guard_paths)}
        require(all(guards.values()),'Missing protected application file')
        def verify_guards():
            for p,h in guards.items(): require(fingerprint(safe_path(p))==h,'Protected application changed: '+p)
        root=Path('/var/backups/learncambodia')
        require(root.is_dir() and root.resolve()==root,'Missing secure recovery root')
        work=Path(tempfile.mkdtemp(prefix='ui411.',dir=root))
        print('RECOVERY='+str(work),flush=True)
        originals={}; metadata={}; staged={}
        compile_php=r"""require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"""
        for i,(path,(prev,target)) in enumerate(FILES.items()):
            p=safe_path(path); originals[path]=p.read_bytes(); metadata[path]=meta(p)
            require(blob(originals[path])==prev,'Concurrent source change: '+path)
            data=api(f'repos/{REPO}/contents/{path}?ref={HEAD}',raw=True)
            require(blob(data)==target,'Candidate source mismatch: '+path)
            staged[path]=data
            for folder,contents in [('original',originals[path]),('candidate',data)]:
                out=work/folder/path; out.parent.mkdir(parents=True,exist_ok=True); out.write_bytes(contents)
            if path.endswith('.blade.php'):
                compiled=work/f'compiled-{i}.php'; run(PHP,'-r',compile_php,str(work/'candidate'/path),str(compiled)); run(PHP,'-l',str(compiled))
        (work/'original/composer.lock').write_bytes(original_lock)
        (work/'candidate/composer.lock').write_bytes(newlock)
        lockmeta=meta(lockpath)
        (work/'manifest.json').write_text(json.dumps({'candidate':HEAD,'previous_live_lock':live_lock,'files':FILES,'metadata':metadata,'lock_metadata':lockmeta,'guards':guards,'updates':UPDATES},indent=2))
        print('CANDIDATE_FINGERPRINTS=5/5_PASS\nCOMPILED_BLADE_LINT=2/2_PASS\nJAVASCRIPT_CI_EVIDENCE=REUSED',flush=True)
        m['fpm_preflight']()
        course=m['smoke'](work,'preflight')
        before=manifest(vendor)
        unrelated={k:v for k,v in before.items() if not any(k==x or k.startswith(x+'/') for x in EXCLUDED)}
        sv=None
        if not already_updated:
            require(vendor.stat().st_dev==work.stat().st_dev,'Recovery root and vendor need same filesystem for atomic exchange')
            one=work/'exchange-a'; two=work/'exchange-b'; one.mkdir(); two.mkdir()
            exchange(one,two); exchange(one,two); one.rmdir(); two.rmdir()
            stage=work/'stage'; stage.mkdir()
            shutil.copy2(SITE/'composer.json',stage/'composer.json')
            (stage/'composer.lock').write_bytes(newlock)
            for name in ['app','database/factories','database/seeders']:
                src=safe_path(name); require(src.is_dir(),'Missing autoload root: '+name)
                require(not any(p.is_symlink() for p in src.rglob('*')),'Unexpected autoload root symlink: '+name)
                dst=stage/name; dst.parent.mkdir(parents=True,exist_ok=True)
                subprocess.run(['cp','-a','--',str(src),str(dst)],check=True,timeout=180)
            sv=stage/'vendor'
            subprocess.run(['cp','-a','--',str(vendor),str(sv)],check=True,timeout=600)
            require(manifest(sv)==before,'Private vendor copy differs from live')
            for rel in EXCLUDED-{'autoload.php'}:
                require((sv/rel).is_dir() and (sv/rel).resolve()==sv/rel,'Unexpected linked package: '+rel)
                require(not any(p.is_symlink() for p in (sv/rel).rglob('*')),'Unexpected package symlink: '+rel)
            # Download a pinned standalone release into the private recovery directory.
            # Never execute aaPanel/global Composer wrappers or install globally.
            phar=work/'composer.phar'
            subprocess.run(['curl','-q','--fail','--silent','--show-error','--location',
                            '--proto','=https','--proto-redir','=https','--max-time','120',
                            '--output',str(phar),'https://getcomposer.org/download/2.11.4/composer.phar'],
                           cwd=work,check=True,timeout=130)
            require(hashlib.sha256(phar.read_bytes()).hexdigest()=='564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de',
                    'Official Composer PHAR checksum mismatch; no live changes')
            os.chmod(phar,0o600)
            print('COMPOSER_2_11_4_PHAR_FINGERPRINT=PASS',flush=True)
            home=work/'composer-home'; home.mkdir()
            cache=work/'composer-cache'; cache.mkdir()
            env={'PATH':'/usr/local/bin:/usr/bin:/bin','HOME':str(home),'LANG':'C.UTF-8','COMPOSER':'composer.json','COMPOSER_HOME':str(home),'COMPOSER_CACHE_DIR':str(cache),'COMPOSER_VENDOR_DIR':str(sv),'COMPOSER_BIN_DIR':str(sv/'bin'),'COMPOSER_ALLOW_SUPERUSER':'1','COMPOSER_NO_INTERACTION':'1','COMPOSER_PROCESS_TIMEOUT':'300','GIT_TERMINAL_PROMPT':'0'}
            prefix=[PHP,str(phar),'--working-dir='+str(stage),'--no-interaction','--no-plugins']
            for setting,target in [('vendor-dir',sv),('bin-dir',sv/'bin')]:
                r=subprocess.run(prefix+['config',setting,'--absolute'],cwd=stage,env=env,capture_output=True,text=True,timeout=60)
                require(r.returncode==0 and Path(r.stdout.strip()).resolve()==target,'Composer isolation failed: '+setting)
            print('COMPOSER_STAGE_ISOLATION=PASS',flush=True)
            m['command'](prefix+['install','--no-dev','--no-scripts','--prefer-dist','--no-progress','--optimize-autoloader'],stage,work/'composer-stage.log',timeout=900,env=env)
            require((stage/'composer.lock').read_bytes()==newlock,'Staged lock changed')
            verify_inventory(sv,new)
            for p in (sv/'composer').glob('*.php'):
                require(str(stage).encode() not in p.read_bytes(),'Absolute staging path in '+p.name)
            for rel in EXCLUDED:
                target=sv/rel; source=vendor/rel
                if not target.exists(): continue
                for p in [target]+(list(target.rglob('*')) if target.is_dir() else []):
                    if p.is_symlink(): continue
                    original=vendor/p.relative_to(sv)
                    if original.exists() and not original.is_symlink(): info=meta(original)
                    else:
                        owner=meta(source if source.exists() else vendor)
                        info=(owner[0],owner[1],stat.S_IMODE(p.stat().st_mode))
                    os.chown(p,info[0],info[1]); os.chmod(p,info[2])
            require(manifest(sv,EXCLUDED)==unrelated,'Unrelated vendor content or metadata changed')
            m['command'](prefix+['audit','--locked','--no-dev'],stage,work/'composer-audit.log',env=env)
            print('SECURITY_PACKAGES_STAGED=4/4_PASS\nUNRELATED_VENDOR_FILES=UNCHANGED\nCOMPOSER_AUDIT=PASS',flush=True)
        else:
            print('COMPOSER_INSTALL=NOT_REQUIRED; ACCEPTED_CI_AUDIT=REUSED',flush=True)
        require(fingerprint(lockpath)==live_lock,'Concurrent live lock change')
        verify_files(0); verify_guards(); verify_inventory(vendor,baseline)
        require(manifest(vendor)==before,'Live vendor changed during staging')
        touched=[]; swapped=False; lock_changed=False
        try:
            if sv is not None:
                exchange(vendor,sv); swapped=True
                atomic(lockpath,newlock,lockmeta); lock_changed=True
            for path in FILES:
                atomic(safe_path(path),staged[path],metadata[path]); touched.append(path)
            run(PHP,'artisan','view:clear')
            verify_files(1); verify_guards(); verify_inventory(vendor,new)
            require(fingerprint(lockpath)==LOCK_NEW,'Live lock mismatch')
            require(manifest(vendor,EXCLUDED)==unrelated,'Unrelated live vendor changed')
            m['reload_fpm']('post'); m['smoke'](work,'post',course)
            for path in list(FILES)[:2]:
                url='https://learncambodia.com/'+path.removeprefix('public/')+'?v=2'
                require(blob(run('curl','--fail','--silent','--show-error','--compressed','--max-time','30',url))==FILES[path][1],'Public asset mismatch: '+path)
            print('PUBLIC_ASSETS=2/2_PASS',flush=True)
            verify_files(1); verify_guards(); verify_inventory(vendor,new)
            require(fingerprint(lockpath)==LOCK_NEW,'Live lock changed')
        except BaseException:
            print('DEPLOYMENT_FAILED; ROLLING_BACK',flush=True)
            for path in reversed(touched): atomic(safe_path(path),originals[path],metadata[path])
            if lock_changed: atomic(lockpath,original_lock,lockmeta)
            if swapped: exchange(vendor,sv)
            run(PHP,'artisan','view:clear')
            verify_files(0); verify_guards(); verify_inventory(vendor,baseline)
            require(fingerprint(lockpath)==live_lock and manifest(vendor)==before,'Rollback dependency fingerprint mismatch')
            m['reload_fpm']('rollback'); m['smoke'](work,'rollback',course)
            print('ROLLBACK=PASS',flush=True)
            raise
        if swapped: print('ORIGINAL_VENDOR_RECOVERY='+str(sv),flush=True)
        print('LIVE_APP_FINGERPRINTS=4/4_PASS\nLIVE_DEPENDENCIES=116/116_PASS\nLIVE_SECURITY_PACKAGES=4/4_PASS\nLIVE_CARBON=3.15.2',flush=True)
        print(f'PROTECTED_APPLICATION_FILES={len(guards)}/{len(guards)}_UNCHANGED',flush=True)
        print('UI411_DEPLOYMENT=PASS\nNO_DATABASE_MIGRATION; NO_FRONTEND_BUILD; NO_PR_MERGE',flush=True)

if __name__=='__main__':
    try: main()
    except Exception as e:
        print('STOP='+str(e),flush=True); raise SystemExit(1)
