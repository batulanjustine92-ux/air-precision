from pathlib import Path
import subprocess,sys
root=Path(__file__).resolve().parents[1]
def run(*args):subprocess.run(args,cwd=root,check=True)
run(sys.executable,'scripts/build_static.py')
run(sys.executable,'scripts/build_lab.py')
for test in sorted((root/'tests').glob('*_test.py')):run(sys.executable,str(test.relative_to(root)))
run('node','--check','backend/lab/lab.js')
run('node','--test','tests/baseline.test.mjs','tests/lab-route-contract.test.cjs','tests/lab-controls.test.cjs')
if '--browser' in sys.argv:run('node','--test','tests/lab-ui.test.cjs','tests/lab-staff-ui.test.cjs')
print('Local staging regression suite passed.')
