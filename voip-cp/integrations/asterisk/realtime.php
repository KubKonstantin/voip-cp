<?php
declare(strict_types=1);

namespace Voip\Asterisk;

use PDO;
use RuntimeException;

// Asterisk 22.7.0, contrib/ast-db-manage/config/versions. Only the columns
// needed for this view. In particular, never fetch authentication secrets.
const FIELDS = [
    'ps_endpoints' => 'id, context, transport, aors, auth, outbound_auth, allow, direct_media',
    'ps_aors' => 'id, contact, max_contacts, qualify_frequency',
    'ps_auths' => 'id, auth_type',
    'ps_contacts' => 'id, endpoint, uri, expiration_time, reg_server',
];
const LIMIT = 5000;

function allowed(string $login, string $readers): bool
{
    return trim($login) !== '' && in_array($login, array_map('trim', explode(',', $readers)), true);
}

function ids(?string $value): array
{
    return array_values(array_unique(array_filter(array_map('trim', explode(',', $value ?? '')), 'strlen')));
}

// Keep only the SIP destination. Never expose URI credentials, headers or parameters.
function address(?string $uri): string
{
    if (!preg_match('~^sips?:(?:[^@]*@)?(\[[0-9a-f:.]+\]|[a-z0-9._-]+)(:\d+)?(?:[;?].*)?$~iD',
        trim($uri ?? ''), $parts)) {
        return 'Адрес скрыт';
    }
    return $parts[1] . ($parts[2] ?? '');
}

function snapshot(PDO $db, int $now): array
{
    $data = ['time' => $now, 'endpoints' => [], 'aors' => [], 'auths' => [], 'contacts' => []];
    foreach (FIELDS as $table => $columns) {
        $rows = $db->query("SELECT $columns FROM $table LIMIT " . (LIMIT + 1));
        $count = 0;
        foreach ($rows as $row) {
            if (++$count > LIMIT) {
                throw new RuntimeException($table, 413);
            }
            $id = (string) $row['id'];
            switch ($table) {
                case 'ps_endpoints':
                    foreach (['aors', 'auth', 'outbound_auth'] as $field) {
                        $row[$field] = ids($row[$field]);
                    }
                    $data['endpoints'][] = $row;
                    break;
                case 'ps_aors':
                    $data['aors'][$id] = [
                        'static' => array_map(__NAMESPACE__ . '\\address', ids($row['contact'])),
                        'max' => $row['max_contacts'],
                        'qualify' => $row['qualify_frequency'],
                    ];
                    break;
                case 'ps_auths':
                    $data['auths'][$id] = $row['auth_type'];
                    break;
                case 'ps_contacts':
                    // res/res_pjsip/location.c names dynamic contacts <aor>;@<hash>.
                    // A shared AOR can serve several endpoints, even if endpoint is null.
                    $parts = explode(';@', $id, 2);
                    $data['contacts'][] = [
                        'aor' => isset($parts[1]) ? $parts[0] : null,
                        'endpoint' => $row['endpoint'],
                        'host' => address($row['uri']),
                        'expires' => (int) $row['expiration_time'],
                        'server' => $row['reg_server'],
                    ];
                    break;
            }
        }
    }
    $data['aors'] = (object) $data['aors'];
    $data['auths'] = (object) $data['auths'];
    return $data;
}

function connect(): PDO
{
    $host = (string) getenv('ASTERISK_DB_HOST');
    $name = (string) getenv('ASTERISK_DB_NAME');
    $port = (string) getenv('ASTERISK_DB_PORT');
    $port = $port === '' ? '3306' : $port;
    $user = (string) getenv('ASTERISK_DB_USER');
    $pass = (string) getenv('ASTERISK_DB_PASSWORD');
    $ca = (string) getenv('ASTERISK_DB_SSL_CA');
    if ($user === '' || $pass === '' || !preg_match('/^[a-zA-Z0-9._:-]+$/D', $host)
        || !preg_match('/^[a-zA-Z0-9_-]+$/D', $name) || !ctype_digit($port)
        || (int) $port < 1 || (int) $port > 65535) {
        throw new RuntimeException();
    }
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 3,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
    ];
    if ($ca !== '') {
        if (!is_file($ca) || !is_readable($ca)) {
            throw new RuntimeException();
        }
        $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
    $db = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, $options);
    $maria = stripos($db->getAttribute(PDO::ATTR_SERVER_VERSION), 'mariadb') !== false;
    $db->exec($maria ? 'SET SESSION max_statement_time=3' : 'SET SESSION max_execution_time=3000');
    $db->exec('SET TRANSACTION READ ONLY');
    return $db;
}
