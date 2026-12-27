#!/usr/bin/env python3
"""Offline PHP CLI-server smoke test. No production traffic or credentials."""
import http.server, json, os, re, shutil, socket, subprocess, tempfile, threading, time
from pathlib import Path
from urllib.parse import parse_qs, urlencode, urlsplit
import urllib.request, urllib.error, http.cookiejar
ROOT = Path(__file__).resolve().parents[2]

def check(cond, message):
    if not cond: raise AssertionError(message)

class IdP(http.server.BaseHTTPRequestHandler):
    def log_message(self, *_): pass
    def reply(self, status, data):
        self.send_response(status); self.send_header('Content-Type','application/json'); self.end_headers(); self.wfile.write(json.dumps(data).encode())
    def do_POST(self):
        form=parse_qs(self.rfile.read(int(self.headers['Content-Length'])).decode()); code=form['code'][0]
        if self.path!='/api/login/oauth/access_token' or form.get('client_secret')!=['test-secret-not-real']: self.reply(400,{}); return
        if code=='bad-status': self.reply(401,{'access_token':'test-token'}); return
        if code=='bad-token': self.reply(200,{'access_token':[],'secret':'do-not-log-this'}); return
        self.reply(200,{'access_token':'test-token-'+code})
    def do_GET(self):
        token=self.headers.get('Authorization','')
        if token=='Bearer test-token-bad-info': self.reply(403,{'preferred_username':'tester'}); return
        if token=='Bearer test-token-bad-claim': self.reply(200,{'preferred_username':[],'email':'private-test@example.test'}); return
        self.reply(200,{'preferred_username':'unknown' if token=='Bearer test-token-unknown' else 'tester','email':'private-test@example.test'})

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**kw): return None

with tempfile.TemporaryDirectory() as td:
    tmp=Path(td); app=tmp/'opensips-cp'; shutil.copytree(ROOT/'opensips-cp',app); sessions=tmp/'sessions'; sessions.mkdir()
    # Replace only the real DB connector in this temporary copy, leaving application code intact.
    (app/'web/db_connect.php').write_text('''<?php
    class MockLink { function prepare($sql) { return new MockStmt($sql); } }
    class MockStmt { private $sql; private $args; function __construct($s) {$this->sql=$s;} function execute($a=null) {$this->args=$a;return true;} function fetchAll() { if (str_contains($this->sql,'ocp_dashboard')) return [['panel_no'=>1]]; if ($this->args[0]!=='tester') return []; return [['available_tools'=>'dashboard','permissions'=>'read-only','secret'=>null]]; } }
    $link=new MockLink();
    ''')
    (app/'web/test_session.php').write_text('''<?php session_start(); if (isset($_GET['seed'])) {$_SESSION['user_login']='previous'; $_SESSION['cached_box']='old';} header('Content-Type: application/json'); echo json_encode(['id'=>session_id(),'data'=>$_SESSION]);''')
    idp=http.server.ThreadingHTTPServer(('127.0.0.1',0),IdP); threading.Thread(target=idp.serve_forever,daemon=True).start()
    with socket.socket() as sock: sock.bind(('127.0.0.1',0)); port=sock.getsockname()[1]
    base=f'http://127.0.0.1:{port}'; env=os.environ.copy(); env.update(OCP_AUTH_MODE='casdoor',CASDOOR_ENDPOINT=f'http://127.0.0.1:{idp.server_port}',CASDOOR_CLIENT_ID='test-id',CASDOOR_ORGANIZATION='test-org',CASDOOR_APPLICATION='test-app',CASDOOR_CLIENT_SECRET='test-secret-not-real',CASDOOR_REDIRECT_URI=base+'/casdoor_callback.php')
    with (tmp/'php.log').open('w+') as log:
        proc=subprocess.Popen(['php','-d',f'session.save_path={sessions}','-d','display_errors=1','-d','error_reporting=32767','-S',f'127.0.0.1:{port}','-t',str(app/'web')],cwd=app/'web',env=env,stdout=log,stderr=log)
        try:
            jar=http.cookiejar.CookieJar(); opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPCookieProcessor(jar))
            def req(path):
                try: r=opener.open(base+path,timeout=4)
                except urllib.error.HTTPError as ex: r=ex
                with r: return r.code,r.headers,r.read().decode()
            for i in range(50):
                try: req('/index.php'); break
                except urllib.error.URLError: time.sleep(.05)
            status,_,body=req('/index.php'); check(status==200 and 'Single Sign-On (Casdoor)' in body and 'Fatal error' not in body,'SSO login form'); print('PASS: PHP 8.4 index / SSO form')
            def start():
                status,h,_=req('/login.php'); check(status==302,'authorize redirect'); u=urlsplit(h['Location']); q=parse_qs(u.query); check(u.path=='/login/oauth/authorize' and q['client_id']==['test-id'] and q['redirect_uri']==[base+'/casdoor_callback.php'],'authorize query'); state=q['state'][0]; check(bool(re.fullmatch('[0-9a-f]{32}',state)),'state random format'); return state
            def callback(code,state): return req('/casdoor_callback.php?'+urlencode({'code':code,'state':state}))
            def err(result): check(result[0]==302 and result[1]['Location']=='index.php?err=1','expected rejected callback')
            err(req('/casdoor_callback.php')); err(req('/casdoor_callback.php?code=x&state[]=x')); err(callback('ok','wrong')); print('PASS: missing, malformed and mismatched state rejected')
            for c in ['bad-status','bad-token','bad-info','bad-claim','unknown']:
                err(callback(c,start())); print('PASS: rejected '+c)
            before=json.loads(req('/test_session.php?seed=1')[2]); state=start(); status,h,_=callback('ok',state); check(status==302 and h['Location']=='main.php','successful callback')
            after=json.loads(req('/test_session.php')[2]); check(before['id']!=after['id'],'session ID rotation'); d=after['data']; check(d['user_login']=='tester' and d['user_tabs']=='dashboard' and d['user_priv']=='read-only' and d['path']=='tools/system/dashboard/dashboard.php' and 'cached_box' not in d and 'casdoor_oauth_state' not in d,'session data / permissions / default path'); print('PASS: SSO success, permission mapping, dashboard, clean regenerated session')
            err(callback('ok',state)); print('PASS: replay rejected')
        finally:
            proc.terminate(); proc.wait(timeout=5); idp.shutdown(); log.seek(0); contents=log.read()
        for bad in ['test-secret-not-real','test-token-ok','do-not-log-this','private-test@example.test','PHP Fatal error','PHP Warning','PHP Deprecated']:
            check(bad not in contents,'unexpected log content: '+bad)
        print('PASS: no test secrets, tokens, profile PII or PHP warnings in logs')
