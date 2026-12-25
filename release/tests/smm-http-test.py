"""Offline CGI acceptance of the real API entry plus actual CLI installer/migration.
Set AIR_PHP_CLI and AIR_PHP_CGI to PHP >=8.2 executables with PDO SQLite.
The script uses only a new private temporary fixture tree; no sockets or provider credentials.
"""
from pathlib import Path
from http.cookies import SimpleCookie
import os, subprocess, tempfile, shutil, sqlite3, json, re, hashlib, zipfile

release=Path(__file__).resolve().parents[1]
php=os.environ.get('AIR_PHP_CLI','php')
cgi=os.environ.get('AIR_PHP_CGI','php-cgi')
count=0
def ok(condition,name):
    global count
    if not condition: raise AssertionError(name)
    count+=1; print('PASS',name,flush=True)
def call(cmd, **kw):
    r=subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=20, **kw)
    if r.returncode: raise RuntimeError(f'Command failed ({r.returncode}): {r.stderr.decode(errors="replace")[:300]}')
    return r.stdout
def cfg(path,db,mode='sandbox'):
    # PHP single quoted string via JSON-encoded data, private fixture only.
    settings={'db':str(db),'mode':mode,'origin':'https://air.example.test','mail_enabled':False,'manual_payment_enabled':False,
              'policy_url':'','privacy_url':'','owner_approved':False,'smmworld':{'enabled':False}}
    path.write_text('<?php return json_decode('+json.dumps(json.dumps(settings))+',true);')
def db_assert(db,version):
    with sqlite3.connect(db) as c:
        return c.execute('PRAGMA user_version').fetchone()[0]==version and c.execute('PRAGMA integrity_check').fetchone()[0]=='ok' and not c.execute('PRAGMA foreign_key_check').fetchall()
def seed(db):
    # Everything below is fictional, generated solely for these tests.
    h=call([php,'-r','echo password_hash("fixture-password-1234",PASSWORD_DEFAULT);']).decode()
    with sqlite3.connect(db) as c:
        c.executemany('INSERT INTO users(id,email,name,password_hash,role,active,verified_at,session_version) VALUES(?,?,?,?,?,1,CURRENT_TIMESTAMP,1)',
            [(1,'owner@example.test','Owner',h,'owner'),(2,'operator@example.test','Operator',h,'operator'),(3,'customer@example.test','Customer',h,'customer')])
def php_script(path,*args): return call([php,str(path),*map(str,args)])

with tempfile.TemporaryDirectory(prefix='air-v13-offline-') as d:
    d=Path(d); private=d/'private'; public=d/'public'; sessions=d/'sessions'
    shutil.copytree(release/'private',private);public.mkdir();sessions.mkdir(mode=0o700)
    shutil.copy2(release/'public/api.php',public/'api.php')
    db=private/'fresh.sqlite'; config=private/'config.php';cfg(config,db)
    php_script(private/'install.php',config)
    ok(db_assert(db,8),'Actual fresh CLI installer: schema 8, integrity and FK checks')
    with sqlite3.connect(db) as c:
        tables={r[0] for r in c.execute("SELECT name FROM sqlite_master WHERE type='table'")}
        ok({'provider_service_map','provider_dispatch_jobs','provider_refills','exercise_jobs','users','requests'}<=tables,'Fresh DB includes existing and new tables')
    before=hashlib.sha256(db.read_bytes()).hexdigest()
    php_script(private/'migrate.php',config)
    ok(hashlib.sha256(db.read_bytes()).hexdigest()==before,'Actual migrate.php v8 no-op')
    seed(db)
    # Run actual old-v7-to-v8 migration on a distinct fixture preserving records.
    old=private/'v7.sqlite';oldcfg=private/'v7.php';cfg(oldcfg,old)
    with sqlite3.connect(old) as c:
        c.executescript((private/'schema.sql').read_text());c.executescript((private/'migration-6.sql').read_text())
    seed(old)
    with sqlite3.connect(old) as c:
        c.execute("INSERT INTO services(id,name,description,category,price,enabled) VALUES(101,'Synthetic service','Original creative fixture','Content',5000,1)")
        c.execute("INSERT INTO ledger(user_id,kind,amount,reference) VALUES(3,'sandbox_credit',20000,'fixture:seed')")
        expected={t:c.execute(f'SELECT * FROM {t}').fetchall() for t in ('users','services','ledger')}
    ok(db_assert(old,7),'Old fixture is healthy schema 7')
    php_script(private/'backup.php','backup',old,private/'rollback.sqlite')
    php_script(private/'backup.php','restore-check',private/'rollback.sqlite',private/'rehearsal.sqlite')
    ok(db_assert(private/'rehearsal.sqlite',7),'Actual backup and restore-check')
    php_script(private/'migrate.php',oldcfg)
    ok(db_assert(old,8),'Actual migrator upgrades v7 to v8')
    with sqlite3.connect(old) as c:
        ok(all(c.execute(f'SELECT * FROM {t}').fetchall()==rows for t,rows in expected.items()),'Existing fictional account, service, ledger rows unchanged')
    php_script(private/'backup.php','backup',old,private/'v8-backup.sqlite')
    ok(db_assert(private/'v8-backup.sqlite',8),'Actual backup helper accepts schema 8')
    # CGI executes unchanged api.php with web request environment, request body,
    # HTTP status, secure session cookie and CSRF header. No PHP built-in server
    # or public/local listener required; no network access.
    class Client:
        def __init__(self):self.cookie='';self.csrf=''
        def post(self,action,p=None,csrf=None,origin='https://air.example.test',auth=True):
            body=json.dumps({'action':action,**(p or {})}).encode()
            env={k:v for k,v in os.environ.items() if k in ['PATH','HOME','LD_LIBRARY_PATH','SYSTEMROOT','TMPDIR']}
            env.update({'REDIRECT_STATUS':'200','REQUEST_METHOD':'POST','SCRIPT_FILENAME':str(public/'api.php'),'SCRIPT_NAME':'/api.php',
              'DOCUMENT_ROOT':str(public),'SERVER_PROTOCOL':'HTTP/1.1','SERVER_NAME':'air.example.test','SERVER_PORT':'443',
              'HTTPS':'on','HTTP_HOST':'air.example.test','HTTP_ORIGIN':origin,'CONTENT_TYPE':'application/json',
              'CONTENT_LENGTH':str(len(body)),'REMOTE_ADDR':'127.0.0.1','AIR_CONFIG':str(config)})
            if auth:env.update({'AUTH_TYPE':'Basic','REMOTE_USER':'fixture'})
            if self.cookie:env['HTTP_COOKIE']=self.cookie
            token=self.csrf if csrf is None else csrf
            if token:env['HTTP_X_AIR_CSRF']=token
            out=call([cgi,'-d','session.save_path='+str(sessions)],input=body,env=env).decode()
            head,sep,raw=out.replace('\r\n','\n').partition('\n\n')
            if not sep:raise AssertionError('CGI missing response headers')
            status=200
            for line in head.splitlines():
                if line.lower().startswith('status:'):status=int(line.split(':',1)[1].strip().split()[0])
                if line.lower().startswith('set-cookie:'):
                    cookie=SimpleCookie();cookie.load(line.split(':',1)[1].strip())
                    if 'AIR_RC' in cookie:
                        morsel=cookie['AIR_RC'];self.cookie='AIR_RC='+morsel.value
                        ok(bool(morsel['secure']) and bool(morsel['httponly']),'Session cookie Secure and HttpOnly')
            obj=json.loads(raw)
            if action=='session' and status==200:self.csrf=obj['csrf']
            return status,obj
        def login(self,role):
            status,data=self.post('session');ok(status==200 and self.csrf,'Session CSRF issued for '+role)
            status,data=self.post('login',{'email':role+'@example.test','password':'fixture-password-1234'})
            ok(status==200 and data.get('ok') is True,'Actual login for '+role)
            status,data=self.post('session');ok(status==200 and data['user']['role']==role,'Session role verified for '+role)
    anon=Client()
    ok(anon.post('session',auth=False)[0]==403,'No outer Basic authentication denied')
    ok(anon.post('session',origin='https://outside.example.test')[0]==403,'Wrong origin denied')
    ok(anon.post('smm_status',csrf='')[0]==403,'Missing CSRF rejected before auth')
    ok(anon.post('session')[0]==200,'Anonymous session available')
    ok(anon.post('smm_status')[0]==401,'Signed-out with valid CSRF denied')
    for role in ('customer','operator'):
        c=Client();c.login(role)
        for action in ('smm_status','smm_balance','smm_services'):
            ok(c.post(action)[0]==403,role+' denied '+action)
    owner=Client();owner.login('owner')
    ok(owner.post('smm_status',csrf='')[0]==403,'Owner missing CSRF denied')
    ok(owner.post('smm_status',csrf='wrong')[0]==403,'Owner wrong CSRF denied')
    status,obj=owner.post('smm_status')
    ok(status==200 and obj=={'enabled':False,'jobs':[]},'Owner status disabled and empty')
    ok(owner.post('smm_balance')[0]==503,'Owner balance blocked without injected fixture')
    ok(owner.post('smm_services')[0]==503,'Owner services blocked without injected fixture')
    ok(owner.post('smm_add')[0]==404,'No live dispatch API route')
    with sqlite3.connect(db) as c:
        ok(c.execute('SELECT COUNT(*) FROM provider_dispatch_jobs').fetchone()[0]==0 and c.execute('SELECT COUNT(*) FROM ledger').fetchone()[0]==0,'No order or ledger writes')
print(f'{count} CLI, CGI HTTP-boundary and account-isolation checks passed; no external provider calls.')
