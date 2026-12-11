#!/usr/bin/env python3
"""UI.41.2 application-only deployment; reuse fingerprinted UI.40 operator helpers."""
import os
import sys
import json
import runpy
import fcntl
import tempfile
import hashlib
from pathlib import Path

HEAD = 'd113a652d146857bd377acdaa78cd14b9f03a384'
BASE = 'f502f992d19908a1fd4dcf17ca0460df45b44760'
FILES = {
    'public/css/lesson-player-ui41.css': ('928bd7ca7ec3e5f41b692e02dc2673a11a2b5661', '2c06ab310aed1041dac34f85f4bbffa581baf7fe', None),
    'public/js/lesson-player-ui41.js': ('2a69986bf64b9ff0ee0546b911f6c33dd49e00d9', '813e961dd9f8846adae6b70b1c008bf1bf793253', None),
    'resources/views/learning/lesson.blade.php': ('d627e67919814bd5be677a9ed10ea893fcb6b742', '7d80c0cc2d1839e394d079ec0daae1dd81311623', None),
}

def main():
    if os.geteuid() != 0 or len(sys.argv) != 2:
        raise RuntimeError('Root and verified helper file required')
    os.umask(0o077)
    helper = Path(sys.argv[1])
    if hashlib.sha256(helper.read_bytes()).hexdigest() != '17a67d82fae4e2ec734d4b63f35f309ae7609e108dffe034c10ed8de97ef74b5':
        raise RuntimeError('Helper fingerprint mismatch')
    m = runpy.run_path(str(helper))
    SITE, PHP, REPO = m['SITE'], m['PHP'], m['REPO']
    require, api, blob = m['require'], m['api'], m['blob']
    safe_path, fingerprint, meta, atomic, run = (m[k] for k in ('safe_path','fingerprint','meta','atomic','run'))
    smoke, reload_fpm = m['smoke'], m['reload_fpm']
    require(SITE.is_dir() and SITE.resolve() == SITE, 'Unexpected site path')
    if Path('/root/learncambodia-github-auth/gh').is_dir():
        os.environ['GH_CONFIG_DIR'] = '/root/learncambodia-github-auth/gh'
    os.environ.update(GH_PROMPT_DISABLED='1', GH_PAGER='cat', GIT_TERMINAL_PROMPT='0')
    # Also exclude the previous UI.40 operator while working.
    with open('/run/lock/learncambodia-ui40-deploy.lock','a') as previous_lock, open('/run/lock/learncambodia-ui41-deploy.lock','a') as lock:
        fcntl.flock(previous_lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        pr = json.loads(api(f'repos/{REPO}/pulls/205'))
        require(pr['head']['sha']==HEAD and pr['base']['sha']==BASE and pr['base']['ref']=='release/mcp-phase5c1-deployed' and pr['state']=='open' and not pr['draft'], 'PR pin changed')
        ref = json.loads(api(f'repos/{REPO}/git/ref/heads/release/mcp-phase5c1-deployed'))
        require(ref['object']['sha']==BASE, 'Release baseline moved')
        runs = json.loads(api(f'repos/{REPO}/actions/runs?head_sha={HEAD}&event=pull_request&per_page=100'))['workflow_runs']
        require(len(runs)==21 and {r['name'] for r in runs}==m['EXPECTED_RUNS'] and all(r['head_sha']==HEAD and r['status']=='completed' and r['conclusion']=='success' for r in runs), 'CI not exactly 21/21')
        print('PINNED_CANDIDATE=PASS\nCI_21_OF_21=PASS', flush=True)
        def dependencies():
            require(fingerprint(safe_path('composer.lock'))=='6282990b2e8991f3d9c98c774a153eee5596bbfb', 'Composer lock drift')
            require(fingerprint(safe_path('composer.json'))=='77ff457c5c13e1a433ad7fda0ccdc8d00aa23a21', 'Composer manifest drift')
            vendor=safe_path('vendor')
            dev, actual=m['installed'](vendor)
            require(not dev and len(actual)==116 and actual==m['packages'](json.loads((SITE/'composer.lock').read_text()),dev), 'Installed dependency mismatch')
            m['check_carbon'](vendor,('3.15.2',m['CARBON_REF']))
            pins = {
                'laravel/framework': ('v13.46.0','7129f8a374a0fa604800440050edb827a3d9113e'),
                'guzzlehttp/guzzle': ('8.6.4','f2ac974d8335478af49fe4a1dc201e5a338b990d'),
                'guzzlehttp/psr7': ('3.6.1','6f23394b2526b93712bd77d2036243304c90beaa'),
                'league/commonmark': ('2.10.9','ab5ff8c80fd69abaeb4d57d7711d389248f219e4'),
            }
            require(all(actual.get(k)==v for k,v in pins.items()),'Security package pins changed')
            php = r"""require $argv[1]; if (Illuminate\Foundation\Application::VERSION !== '13.46.0') exit(2);"""
            run(PHP,'-r',php,str(vendor/'autoload.php'))
        dependencies()
        print('LIVE_DEPENDENCIES=116/116_PASS\nLIVE_SECURITY_PACKAGES=4/4_PASS\nLIVE_CARBON=3.15.2',flush=True)
        guard_paths = set(m['GUARDS']) | {
            'composer.lock','vendor/composer/installed.json','vendor/composer/installed.php','vendor/autoload.php',
            'resources/views/layouts/focused-learning.blade.php','resources/views/learning/partials/viewer.blade.php',
            'resources/views/learning/partials/lesson-resources.blade.php','resources/views/learning/partials/lesson-details.blade.php',
            'public/css/focused-learning.css','public/js/focused-learning.js',
            'resources/views/learning/partials/outline.blade.php','resources/views/partials/learning-reader-toolbar.blade.php',
            'public/css/learning-reader.css','public/js/learning-reader.js',
            'lang/en/focused_learning.php','lang/km/focused_learning.php','lang/zh/focused_learning.php',
            'app/Http/Controllers/Workspace/StudentEnrollmentController.php','app/Http/Controllers/Workspace/StudentProgressController.php',
            'app/Http/Controllers/Workspace/StudentLessonQuizController.php','app/Http/Controllers/Workspace/StudentCourseResourceController.php',
            'app/Support/LessonMaterials.php','resources/views/workspace/student/enrollments.blade.php',
            'resources/views/workspace/student/course-catalog.blade.php','resources/views/courses/show.blade.php',
        }
        guards={p:fingerprint(safe_path(p)) for p in sorted(guard_paths)}
        require(all(guards.values()),'Missing protected file')
        def verify_guards():
            for path,h in guards.items():
                require(fingerprint(safe_path(path))==h,'Protected file changed: '+path)
        def verify_files(index):
            for path,pins in FILES.items():
                actual=fingerprint(safe_path(path))
                require(actual==pins[index], f'File fingerprint mismatch: {path}; expected {pins[index]}; actual {actual}')
        verify_files(0)
        print('LIVE_BASELINE=3/3_PASS',flush=True)
        root=Path('/var/backups/learncambodia'); root.mkdir(mode=0o700,parents=True,exist_ok=True)
        work=Path(tempfile.mkdtemp(prefix='ui412.',dir=root))
        print('RECOVERY='+str(work),flush=True)
        originals={}; metadata={}; staged={}
        compile_php=r"""require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); file_put_contents($argv[2], $app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"""
        for i,(path,(old,new,sibling)) in enumerate(FILES.items()):
            p=safe_path(path)
            originals[path]=p.read_bytes() if old else None
            metadata[path]=meta(p if old else safe_path(sibling))
            if old:
                backup=work/'original'/path; backup.parent.mkdir(parents=True,exist_ok=True); backup.write_bytes(originals[path])
            data=api(f'repos/{REPO}/contents/{path}?ref={HEAD}',raw=True)
            require(blob(data)==new,'Candidate blob mismatch: '+path)
            staged[path]=data
            out=work/'candidate'/path; out.parent.mkdir(parents=True,exist_ok=True); out.write_bytes(data)
            if path.endswith('.blade.php'):
                compiled=work/f'compiled-{i}.php'; run(PHP,'-r',compile_php,str(out),str(compiled)); run(PHP,'-l',str(compiled))
            elif path.endswith('.php'):
                run(PHP,'-l',str(out))
            elif path.endswith('.js'):
                # Exact candidate bytes were executed successfully by all five CI browser profiles.
                # CI was verified above; no Node runtime is required on production.
                require(path == 'public/js/lesson-player-ui41.js' and blob(data) == '813e961dd9f8846adae6b70b1c008bf1bf793253', 'JavaScript CI artifact fingerprint mismatch')
        (work/'manifest.json').write_text(json.dumps({'candidate':HEAD,'baseline':BASE,'files':FILES,'metadata':metadata,'guards':guards},indent=2))
        print('CANDIDATE_FINGERPRINTS=3/3_PASS\nCOMPILED_BLADE_LINT=1/1_PASS\nJAVASCRIPT_CI_EVIDENCE=REUSED',flush=True)
        m['fpm_preflight']()
        course=smoke(work,'preflight')
        verify_files(0); verify_guards(); dependencies()
        touched=[]
        try:
            # Replace accepted CSS and JS first, then update the lesson view cache version.
            for path in FILES:
                atomic(safe_path(path),staged[path],metadata[path])
                touched.append(path)
            run(PHP,'artisan','view:clear')
            verify_files(1); verify_guards(); dependencies()
            reload_fpm('post')
            smoke(work,'post',course)
            for path in ('public/css/lesson-player-ui41.css','public/js/lesson-player-ui41.js'):
                url='https://learncambodia.com/'+path.removeprefix('public/')+'?v=3'
                response=run('curl','--fail','--silent','--show-error','--compressed','--max-time','30',url)
                require(blob(response)==FILES[path][1],'Public asset bytes differ: '+path)
            print('PUBLIC_ASSETS=2/2_PASS',flush=True)
            verify_files(1); verify_guards(); dependencies()
        except BaseException:
            print('DEPLOYMENT_FAILED; ROLLING_BACK',flush=True)
            for path in reversed(touched):
                p=safe_path(path)
                if originals[path] is None: p.unlink(missing_ok=True)
                else: atomic(p,originals[path],metadata[path])
            run(PHP,'artisan','view:clear')
            verify_files(0); verify_guards(); dependencies()
            reload_fpm('rollback'); smoke(work,'rollback',course)
            print('ROLLBACK=PASS',flush=True)
            raise
        print('LIVE_FINGERPRINTS=3/3_PASS\nLIVE_DEPENDENCIES=116/116_PASS\nLIVE_SECURITY_PACKAGES=4/4_PASS\nLIVE_CARBON=3.15.2',flush=True)
        print(f'PROTECTED_FILES={len(guards)}/{len(guards)}_UNCHANGED',flush=True)
        print('UI412_DEPLOYMENT=PASS\nNO_COMPOSER_INSTALL; NO_VENDOR_REPLACEMENT; NO_DATABASE_MIGRATION; NO_FRONTEND_BUILD; NO_PR_MERGE',flush=True)

if __name__=='__main__':
    try: main()
    except Exception as e:
        print('STOP='+str(e),flush=True)
        raise SystemExit(1)
