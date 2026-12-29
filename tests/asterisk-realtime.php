<?php
declare(strict_types=1);

use Voip\Asterisk\{Problem, Repository};
use function Voip\Asterisk\{checkRequest, role};
use const Voip\Asterisk\{FIELDS, SECTIONS};

require __DIR__.'/../voip-cp/integrations/asterisk/realtime.php';

function check(bool $ok): void {
    if (!$ok) throw new RuntimeException('Failed at line '.debug_backtrace()[0]['line']);
}

function reject(int $code, callable $call): void {
    try { $call(); } catch (Problem $e) {
        if ($e->getCode() !== $code) throw $e;
        return;
    }
    throw new RuntimeException('Unexpected success at line '.debug_backtrace()[0]['line']);
}

putenv('ASTERISK_READERS=viewer');
putenv('ASTERISK_EDITORS=editor, other');
check(role('admin') === '' && role('edit') === '' && role('other') === 'edit');
reject(403, fn()=>checkRequest('POST',role('viewer'),'ok','ok'));
reject(403, fn()=>checkRequest('POST','edit','ok','bad'));
reject(403, fn()=>checkRequest('POST','edit','',''));
checkRequest('POST',role('editor'),'ok','ok');
$db = new PDO('sqlite::memory:');
foreach (FIELDS as $key=>$columns) {
    if ($key === 'auths') $columns[] = 'password';
    $db->exec('CREATE TABLE '.SECTIONS[$key][2].' (`'.implode('` TEXT, `',$columns).'` TEXT, PRIMARY KEY(id))');
}
$repo = new Repository($db);
$create = fn($t,$id,$values,$action='create')=>$repo->change($t,compact('action','id','values'));
$get = fn($t,$q='')=>$repo->page($t,$q)['rows'][0] ?? null;
$edit = fn($t,$r,$v)=>$repo->change($t,['action'=>'update','id'=>$r['id'],'version'=>$r['_version'],'values'=>$v]);
$delete = fn($t,$r,$confirm)=>$repo->change($t,['action'=>'delete','id'=>$r['id'],'version'=>$r['_version'],'confirm'=>$confirm]);

$phone = ['context'=>'internal','password'=>'secret-test-01','max_contacts'=>'2'];
$create('endpoints','101',$phone,'subscriber');
$ep = $get('endpoints');
check($ep['aors']==='101' && $ep['auth']==='101' && $get('aors')['max_contacts']==='2');
check(!str_contains(json_encode($repo->page('auths')), 'secret'));
$edit('endpoints',$ep,['context'=>'office']);
reject(409, fn()=>$edit('endpoints',$ep,['context'=>'stale']));
check($get('endpoints')['context']==='office');
reject(422, fn()=>$edit('endpoints',$get('endpoints'),['auth'=>'missing']));
reject(422, fn()=>$edit('endpoints',$get('endpoints'),['unknown'=>'bad']));
reject(409, fn()=>$delete('auths',$get('auths'),'101'));
reject(409, fn()=>$delete('aors',$get('aors'),'101'));
reject(422, fn()=>$delete('endpoints',$get('endpoints'),'different'));
$edit('auths',$get('auths'),['realm'=>'example.org','password'=>'']);
check($db->query('SELECT password FROM ps_auths')->fetchColumn()===$phone['password']);
$edit('auths',$get('auths'),['password'=>'secret-test-02']);
check($db->query('SELECT password FROM ps_auths')->fetchColumn()==='secret-test-02');
$create('endpoints','102',['context'=>'internal']);
reject(409, fn()=>$create('endpoints','102',$phone,'subscriber'));
check(!$get('auths','102') && !$get('aors','102'));
$trunk = ['context'=>'inbound','contact'=>'sip:pbx.example.org:5060','match'=>'192.0.2.1/32'];
reject(422, fn()=>$create('endpoints','bad',['match'=>'0.0.0.0/0']+$trunk,'trunk'));
check(!$get('endpoints','bad') && !$get('aors','bad'));
$create('endpoints','carrier',$trunk,'trunk');
$edit('identify',$get('identify'),['match'=>'192.0.2.2']);
reject(409, fn()=>$delete('endpoints',$get('endpoints','carrier'),'carrier'));
$create('registrations','upstream',['outbound_auth'=>'101','client_uri'=>'sip:101@pbx.example.org','server_uri'=>'sip:pbx.example.org']);
$edit('registrations',$get('registrations'),['retry_interval'=>'45']);
reject(422, fn()=>$create('contacts','test',[]));
$db->exec("INSERT INTO ps_contacts(id,endpoint,uri,expiration_time) VALUES ('101;@hash','101','sip:a:secret@pbx.example.org', '2147483640')");
check($get('contacts')['uri']===null);
check($get('endpoints','101')['_contact'] === 'valid');
check($get('endpoints','carrier')['_contact'] === 'fixed');
reject(409, fn()=>$delete('endpoints',$get('endpoints','101'),'101'));
$db->exec('DELETE FROM ps_contacts');
$delete('endpoints',$get('endpoints','101'),'101');
reject(409, fn()=>$delete('auths',$get('auths'),'101'));
$delete('registrations',$get('registrations'),'upstream');
$delete('auths',$get('auths'),'101');
$delete('aors',$get('aors','101'),'101');
check(!$get('aors','101') && !$get('auths'));
for ($i=0; $i<30; ++$i) $create('aors','room_'.$i,['max_contacts'=>'1']);
check($repo->page('aors','room_')['more'] && count($repo->page('aors','room_',25)['rows'])===5);
check(!$get('aors','%'));
echo "Realtime CRUD, authorization, conflicts, rollback and pagination OK\n";
