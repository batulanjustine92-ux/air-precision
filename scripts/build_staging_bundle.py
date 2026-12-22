from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import hashlib,json,subprocess,sys
root=Path(__file__).resolve().parents[1]
for script in ['build_static.py','build_lab.py']:
    subprocess.run([sys.executable,'scripts/'+script],cwd=root,check=True)
dist=root/'dist'
mapping={'index.html':dist/'index.html','air-preview.html':dist/'index.html'}
for name in ('index.php','guard.php','api.php','lab.js'):
    mapping['air-lab/'+name]=dist/'air-lab'/name
if '--verify' in sys.argv:
    mapping['air-lab/verify-release.php']=dist/'air-lab'/'verify-release.php'
manifest={path:{'bytes':source.stat().st_size,'sha256':hashlib.sha256(source.read_bytes()).hexdigest()} for path,source in mapping.items()}
bundle=dist/('Air-Protected-Beta-Verification.zip' if '--verify' in sys.argv else 'Air-Protected-Beta.zip')
with ZipFile(bundle,'w',ZIP_DEFLATED) as z:
    for path,source in mapping.items():z.write(source,path)
with ZipFile(bundle) as z:
    assert z.testzip() is None and set(z.namelist())==set(mapping)
    for path in mapping:assert hashlib.sha256(z.read(path)).hexdigest()==manifest[path]['sha256']
(dist/'staging-manifest.json').write_text(json.dumps(manifest,indent=2)+'\n')
print('Staging package validated. Files:',', '.join(mapping))
