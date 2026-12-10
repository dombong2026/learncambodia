#!/usr/bin/env python3
"""UI.41 application-only deployment; reuse fingerprinted UI.40 operator helpers."""
import os
import sys
import json
import runpy
import fcntl
import tempfile
import hashlib
from pathlib import Path

HEAD = '0343d5341218231083d4a35aa76ea3d425c96e3f'
BASE = 'f502f992d19908a1fd4dcf17ca0460df45b44760'
FILES = {
    'public/css/lesson-player-ui41.css': (None, '87049a6d8072c7c49828f72f626b6ef8715c3d30', 'public/css/focused-learning.css'),
    'public/js/lesson-player-ui41.js': (None, '79b0614e75380485f883494bd1c693c7ab3e608d', 'public/js/focused-learning.js'),
    'lang/en/focused_learning.php': ('0eaf52c7e9448551bfe5e7003a1962b25ab46a5e', '40ce583397fffdc0974f6680d3e6885b667d8fbe', None),
    'lang/km/focused_learning.php': ('52adb842b85d0a5d7e3927babbd04ef655e680d3', '4a572e5e8a73a0d601382f612153061ec6c7a874', None),
    'lang/zh/focused_learning.php': ('72d1942d00528314e778a882c29e0d2853afe272', 'bec427961ea231a43f8bb3c55ec695fd6d3ee5f6', None),
    'resources/views/learning/partials/outline.blade.php': ('acf56f4fa69d07bef92cdb3e23ea0b489dc5de11', '36328778e9b34eea0cf387d21b1377320d9f6f89', None),
    'resources/views/learning/lesson.blade.php': ('5146b9065a5fe8e4dbd2720ea525e55d2cfbfb9c', 'c35031dcf58a6525eb6d9a38b6f952665bb5e12c', None),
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
            require(fingerprint(safe_path('composer.lock'))=='c364563fa0c81e2e62745319ec5c1643c2c8cdd5', 'Composer lock drift')
            require(fingerprint(safe_path('composer.json'))=='77ff457c5c13e1a433ad7fda0ccdc8d00aa23a21', 'Composer manifest drift')
            vendor=safe_path('vendor')
            dev, actual=m['installed'](vendor)
            require(not dev and len(actual)==116 and actual==m['packages'](json.loads((SITE/'composer.lock').read_text()),dev), 'Installed dependency mismatch')
            m['check_carbon'](vendor,('3.15.2',m['CARBON_REF']))
        dependencies()
        print('LIVE_DEPENDENCIES=116/116_PASS\nLIVE_CARBON=3.15.2',flush=True)
        guard_paths = set(m['GUARDS']) | {
            'composer.lock','vendor/composer/installed.json','vendor/composer/installed.php','vendor/autoload.php',
            'resources/views/layouts/focused-learning.blade.php','resources/views/learning/partials/viewer.blade.php',
            'resources/views/learning/partials/lesson-resources.blade.php','resources/views/learning/partials/lesson-details.blade.php',
            'public/css/focused-learning.css','public/js/focused-learning.js',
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
        print('LIVE_BASELINE=7/7_PASS',flush=True)
        root=Path('/var/backups/learncambodia'); root.mkdir(mode=0o700,parents=True,exist_ok=True)
        work=Path(tempfile.mkdtemp(prefix='ui41.',dir=root))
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
                require(path == 'public/js/lesson-player-ui41.js' and blob(data) == '79b0614e75380485f883494bd1c693c7ab3e608d', 'JavaScript CI artifact fingerprint mismatch')
        (work/'manifest.json').write_text(json.dumps({'candidate':HEAD,'baseline':BASE,'files':FILES,'metadata':metadata,'guards':guards},indent=2))
        print('CANDIDATE_FINGERPRINTS=7/7_PASS\nPHP_AND_COMPILED_BLADE_LINT=5/5_PASS\nJAVASCRIPT_CI_EVIDENCE=REUSED',flush=True)
        m['fpm_preflight']()
        course=smoke(work,'preflight')
        verify_files(0); verify_guards(); dependencies()
        touched=[]
        try:
            # Add new assets first, then translations, curriculum and lesson view.
            for path in FILES:
                atomic(safe_path(path),staged[path],metadata[path])
                touched.append(path)
            run(PHP,'artisan','view:clear')
            verify_files(1); verify_guards(); dependencies()
            reload_fpm('post')
            smoke(work,'post',course)
            for path in ('public/css/lesson-player-ui41.css','public/js/lesson-player-ui41.js'):
                url='https://learncambodia.com/'+path.removeprefix('public/')+'?v=1'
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
        print('LIVE_FINGERPRINTS=7/7_PASS\nLIVE_DEPENDENCIES=116/116_PASS\nLIVE_CARBON=3.15.2',flush=True)
        print(f'PROTECTED_FILES={len(guards)}/{len(guards)}_UNCHANGED',flush=True)
        print('UI41_DEPLOYMENT=PASS\nNO_COMPOSER_INSTALL; NO_VENDOR_REPLACEMENT; NO_DATABASE_MIGRATION; NO_FRONTEND_BUILD; NO_PR_MERGE',flush=True)

if __name__=='__main__':
    try: main()
    except Exception as e:
        print('STOP='+str(e),flush=True)
        raise SystemExit(1)
