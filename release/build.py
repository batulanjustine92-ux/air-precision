from pathlib import Path
import zipfile,hashlib,json,sys
root=Path(__file__).resolve().parent
out=root.parent/'dist';out.mkdir(exist_ok=True)
allow={'routing.htaccess','private/SmmReadOnlyClient.php','private/smm-readonly-check.php','private/SmmWorldAdapter.php','private/migration-8.sql','private/AriGroq.php','private/ari-groq-config.php','private/migration-7.sql','private/AirProviderExercise.php','private/migration-6.sql','upgrade-staging.sh','public/admin-plus.js','private/migration-5.sql','private/AdminAccounts.php','private/AdminOperations.php','private/AdminCatalog.php','private/AdminFinance.php','private/AdminBrand.php','private/AdminRewards.php','public/index.html','public/admin.html','public/favicon.svg','public/favicon.png','public/air.css','public/air.js','public/concierge.js','public/api.php','private/App.php','private/schema.sql','private/config.example.php','private/install.php','private/bootstrap-owner.php','private/backup.php','private/migrate.php','private/migration-2.sql','private/migration-3.sql','private/migration-4.sql','private/CreativeRenderer.php','private/README.md','DEPLOY.md'}
files={p:(root/p).read_bytes() for p in sorted(allow)}
manifest={p:{'sha256':hashlib.sha256(b).hexdigest(),'bytes':len(b)} for p,b in files.items()}
target=out/'Air-Release-Candidate.zip'
with zipfile.ZipFile(target,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=9) as z:
    for name,body in files.items():z.writestr(name,body)
    z.writestr('MANIFEST.json',json.dumps(manifest,indent=2))
with zipfile.ZipFile(target) as z:
    assert set(z.namelist())==allow|{'MANIFEST.json'}
    assert z.testzip() is None
    assert all(hashlib.sha256(z.read(k)).hexdigest()==v['sha256'] for k,v in manifest.items())
print(target, target.stat().st_size,hashlib.sha256(target.read_bytes()).hexdigest())
