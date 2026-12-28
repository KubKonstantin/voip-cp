<?php
declare(strict_types=1);

use function Voip\Asterisk\{snapshot, allowed, address};

require __DIR__ . '/../voip-cp/integrations/asterisk/realtime.php';

function check(bool $ok): void
{
    if (!$ok) throw new RuntimeException('Check failed at line ' . debug_backtrace()[0]['line']);
}

check(!allowed('admin', ''));
check(!allowed('op', 'operator'));
check(allowed('operator', 'admin, operator'));
check(address('sips:alice:secret@[2001:db8::1]:5061;transport=tls') === '[2001:db8::1]:5061');
check(address('invalid secret') === 'Адрес скрыт');
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec("CREATE TABLE ps_endpoints(id TEXT, context, transport, aors, auth, outbound_auth, allow, direct_media);
    CREATE TABLE ps_aors(id TEXT, contact, max_contacts, qualify_frequency);
    CREATE TABLE ps_auths(id TEXT, auth_type, password, md5_cred);
    CREATE TABLE ps_contacts(id, endpoint, uri, expiration_time, reg_server);
    INSERT INTO ps_endpoints VALUES ('100','internal','udp','desk, mobile','100',NULL,'alaw,opus','no');
    INSERT INTO ps_aors VALUES ('desk','sip:user:secret@pbx.example.org:5060',1,30),('mobile',NULL,2,60);
    INSERT INTO ps_auths VALUES ('100','userpass','secret','secret');
    INSERT INTO ps_contacts VALUES ('mobile;@abc',NULL,'sip:100:secret@192.0.2.1:5060;param=secret',1700000050,'pbx1');");
$result = snapshot($db, 1700000000);
check($result['endpoints'][0]['aors'] === ['desk','mobile']);
check($result['endpoints'][0]['outbound_auth'] === []);
check($result['contacts'][0]['aor'] === 'mobile');
check($result['contacts'][0]['host'] === '192.0.2.1:5060');
check($result['aors']->desk['static'] === ['pbx.example.org:5060']);
check(!str_contains(json_encode($result), 'secret'));
$db->exec('DELETE FROM ps_contacts');
check(snapshot($db, 1700000000)['contacts'] === []);
$db->exec("WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i+1 FROM n WHERE i < 5000)
    INSERT INTO ps_auths(id) SELECT 'test-' || i FROM n");
try {
    snapshot($db, 1700000000);
    check(false);
} catch (RuntimeException $e) {
    check($e->getCode() === 413 && $e->getMessage() === 'ps_auths');
}
echo "Realtime OK\n";
