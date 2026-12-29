<?php
declare(strict_types=1);

namespace Voip\Asterisk;

use PDO;
use PDOException;
use Throwable;

require_once __DIR__ . '/schema.php';

function connect(bool $write = false): PDO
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
        throw new Problem("Проверьте параметры ASTERISK_DB_* и путь к CA.", 503);
    }
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 3,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if ($ca !== '') {
        if (!is_file($ca) || !is_readable($ca)) {
            throw new Problem("Проверьте параметры ASTERISK_DB_* и путь к CA.", 503);
        }
        $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
    $db = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, $options);
    $maria = stripos($db->getAttribute(PDO::ATTR_SERVER_VERSION), 'mariadb') !== false;
    $db->exec($maria ? 'SET SESSION max_statement_time=3' : 'SET SESSION max_execution_time=3000');
    if ($write) {
        $db->exec("SET SESSION sql_mode=CONCAT_WS(',', NULLIF(@@sql_mode,''), 'STRICT_ALL_TABLES')");
        $db->exec('SET SESSION innodb_lock_wait_timeout=4');
    } else {
        $db->exec('SET TRANSACTION READ ONLY');
    }
    return $db;
}

final class Repository
{
    private bool $mysql;

    public function __construct(private PDO $db)
    {
        $this->mysql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    private function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    private function lock(): string
    {
        return $this->mysql ? ' FOR UPDATE' : '';
    }

    private function projection(string $type): string
    {
        return 'SELECT `' . implode('`,`', FIELDS[$type]) . '` FROM ' . SECTIONS[$type][2];
    }

    private function publicRow(array $row): array
    {
        $row['_version'] = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        // URIs containing credentials, parameters we cannot parse, or headers
        // are never copied into HTML. Untouched hidden values survive edits.
        $row['_hidden'] = [];
        foreach (['uri','contact','client_uri','server_uri'] as $key) {
            if (empty($row[$key])) continue;
            $uris = $key === 'contact' ? ids($row[$key]) : [$row[$key]];
            if (!$uris || array_filter($uris, fn($v)=>!validUri($v))) {
                $row[$key] = null;
                $row['_hidden'][] = $key;
            }
        }
        return $row;
    }

    // Limit registration lookups to the current page. A dynamic contact's
    // Sorcery ID starts with "<AOR>;@". Shared AORs need not match endpoint.
    private function activity(array &$rows, int $now): void
    {
        $keys = [];
        foreach ($rows as $row) {
            foreach (ids($row['aors']) as $id) $keys[$id] = $id;
        }
        $status = [];
        foreach (array_chunk(array_values($keys), 100) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '?'));
            $static = $this->query("SELECT id FROM ps_aors WHERE id IN ($marks)
                AND contact IS NOT NULL AND contact <> ''", $chunk);
            foreach ($static as $item) $status[$item['id']] = 'fixed';
            $where = implode(' OR ', array_fill(0, count($chunk), "id LIKE ? ESCAPE '!'"));
            $params = array_map(fn($id)=>strtr($id, ['!'=>'!!','%'=>'!%','_'=>'!_']).';@%', $chunk);
            $dynamic = $this->query("SELECT id,expiration_time FROM ps_contacts WHERE $where", $params);
            foreach ($dynamic as $contact) {
                $id = explode(';@', $contact['id'], 2)[0];
                if ((int)$contact['expiration_time'] > $now) $status[$id] = 'valid';
                elseif ((int)$contact['expiration_time'] > 0) $status[$id] ??= 'expired';
            }
        }
        foreach ($rows as &$row) {
            $links = ids($row['aors']);
            $states = array_map(fn($id)=>$status[$id] ?? 'empty', $links);
            $row['_contact'] = !$links ? 'none' : (in_array('valid',$states,true) ? 'valid' :
                (in_array('fixed',$states,true) ? 'fixed' : (in_array('expired',$states,true) ? 'expired' : 'empty')));
        }
    }

    public function page(string $type, string $search = '', int $offset = 0): array
    {
        if (!isset(SECTIONS[$type])) throw new Problem('Раздел не найден.', 404);
        $columns = match ($type) {
            'endpoints'=>['id','callerid','context','aors','auth','outbound_auth'],
            'auths'=>['id','username','realm'],
            'identify'=>['id','endpoint','match'],
            'registrations'=>['id','endpoint','outbound_auth','contact_user'],
            'contacts'=>['id','endpoint','reg_server'],
            default=>['id'],
        };
        $sql = $this->projection($type);
        $params = [];
        if ($search !== '') {
            $like = '%' . strtr($search, ['!'=>'!!','%'=>'!%','_'=>'!_']) . '%';
            $sql .= ' WHERE ' . implode(' OR ', array_map(fn($f)=>"`$f` LIKE ? ESCAPE '!'", $columns));
            $params = array_fill(0, count($columns), $like);
        }
        $order = $type === 'contacts' ? 'id, reg_server' : 'id';
        $offset = max(0, $offset);
        $rows = $this->query("$sql ORDER BY $order LIMIT 26 OFFSET $offset", $params)->fetchAll(PDO::FETCH_ASSOC);
        $more = count($rows) > 25;
        if ($more) array_pop($rows);
        $now = time();
        $rows = array_map($this->publicRow(...), $rows);
        if ($type === 'endpoints') {
            try {
                $this->activity($rows, $now);
            } catch (PDOException $e) {
                // Some installations keep contacts outside Realtime.
                error_log('Asterisk contacts unavailable SQLSTATE '.$e->getCode());
            }
        }
        return ['rows'=>$rows, 'more'=>$more, 'time'=>$now];
    }

    private function find(string $type, string $id): ?array
    {
        $row = $this->query($this->projection($type).' WHERE id = ?'.$this->lock(), [$id])->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function references(string $type, array $values): void
    {
        foreach (LINKS[$type] ?? [] as $field=>$target) {
            foreach (ids($values[$field] ?? null) as $id) {
                if (($this->find($target,$id)['id'] ?? null) !== $id) {
                    throw new Problem("В Realtime не найден $field с ID $id. Проверьте регистр и привязку.", 422);
                }
            }
        }
    }

    private function ensureUnused(string $type, string $id): void
    {
        foreach (LINKS as $source=>$links) {
            foreach ($links as $key=>$target) {
                if ($type !== $target) continue;
                $table = SECTIONS[$source][2];
                $where = $this->mysql ? "FIND_IN_SET(?, REPLACE(`$key`, ' ', '')) > 0"
                    : "instr(',' || replace(`$key`, ' ', '') || ',', ',' || ? || ',') > 0";
                try {
                    $ref = $this->query("SELECT id FROM $table WHERE $where LIMIT 1".$this->lock(), [$id])->fetchColumn();
                } catch (PDOException $e) {
                    // These two families may be configured exclusively in pjsip.conf.
                    if (in_array($source, ['identify','registrations'], true) && $e->getCode() === '42S02') continue;
                    throw $e;
                }
                if ($ref !== false) {
                    throw new Problem("Удаление заблокировано. Сначала измените $table · $ref ($key).", 409);
                }
            }
        }
        if ($type === 'aors' || $type === 'endpoints') {
            $condition = $type === 'aors' ? "id LIKE ? ESCAPE '!'" : 'endpoint = ?';
            $needle = $type === 'aors' ? strtr($id, ['!'=>'!!','%'=>'!%','_'=>'!_']).';@%' : $id;
            $sql = "SELECT id FROM ps_contacts WHERE $condition AND expiration_time > ? LIMIT 1";
            if ($this->query($sql, [$needle,time()])->fetchColumn() !== false) {
                throw new Problem('Сначала снимите активную регистрацию устройства.', 409);
            }
        }
    }

    private function insert(string $type, array $input): void
    {
        $fields = validate($type, $input, null);
        $this->references($type, $fields);
        $table = SECTIONS[$type][2];
        $cols = '`'.implode('`,`', array_keys($fields)).'`';
        $placeholders = implode(',', array_fill(0, count($fields), '?'));
        $this->query("INSERT INTO $table ($cols) VALUES ($placeholders)", array_values($fields));
    }

    private function provision(string $action, string $id, array $fields): void
    {
        $phone = $action === 'subscriber';
        $endpoint = ['id'=>$id, 'context'=>$fields['context'] ?? '', 'aors'=>$id, 'disallow'=>'all',
            'allow'=>$fields['allow'] ?? 'alaw,ulaw', 'transport'=>$fields['transport'] ?? '',
            'direct_media'=>'no', 'callerid'=>$fields['callerid'] ?? ''];
        if (!is_string($endpoint['allow']) || !trim($endpoint['allow'])) throw new Problem('Укажите кодеки.', 422);
        if ($phone) {
            $limit = $fields['max_contacts'] ?? '1';
            if (!is_string($limit) || (int)$limit < 1) throw new Problem('Нужен хотя бы один контакт.', 422);
            $this->insert('auths', ['id'=>$id, 'username'=>$id, 'password'=>$fields['password'] ?? '']);
            $this->insert('aors', ['id'=>$id, 'max_contacts'=>$limit,'remove_existing'=>'yes']);
            $endpoint += ['auth'=>$id, 'rtp_symmetric'=>'yes','force_rport'=>'yes','rewrite_contact'=>'yes'];
        } else {
            if (empty($fields['contact'])) throw new Problem('Укажите SIP-адрес транка.', 422);
            $this->insert('aors', ['id'=>$id,'contact'=>$fields['contact'],'qualify_frequency'=>$fields['qualify_frequency'] ?? '60']);
            $endpoint['outbound_auth'] = $fields['outbound_auth'] ?? '';
        }
        $this->insert('endpoints', $endpoint);
        if (!$phone) {
            $this->insert('identify', ['id'=>$id,'endpoint'=>$id,'match'=>$fields['match'] ?? '']);
        }
    }

    public function change(string $type, array $request): void
    {
        $action = $request['action'] ?? '';
        $id = $request['id'] ?? '';
        $values = $request['values'] ?? [];
        if (!isset(REQUIRED[$type]) || !is_string($id) || $id === '' || !is_array($values) || isset($values['id'])) {
            throw new Problem('Неверные параметры записи.', 422);
        }
        $table = SECTIONS[$type][2];
        if ($this->mysql) {
            $targets = match ($action) {
                'subscriber' => ['ps_auths','ps_aors','ps_endpoints'],
                'trunk' => ['ps_aors','ps_endpoints','ps_endpoint_id_ips'],
                default => [$table],
            };
            $marks = implode(',', array_fill(0, count($targets), '?'));
            $safe = $this->query("SELECT COUNT(*) FROM information_schema.tables
                WHERE table_schema=DATABASE() AND table_name IN ($marks) AND engine='InnoDB'", $targets);
            if ((int)$safe->fetchColumn() !== count($targets)) {
                throw new Problem('Для записи нужны доступные таблицы InnoDB. Проверьте схему и права.', 409);
            }
        }
        $this->db->beginTransaction();
        try {
            if ($action === 'create') {
                $this->insert($type, ['id'=>$id] + $values);
            } elseif ($type === 'endpoints' && in_array($action, ['subscriber','trunk'], true)) {
                $this->provision($action, $id, $values);
            } elseif (in_array($action, ['update','delete'], true)) {
                $old = $this->find($type, $id);
                if (!$old || $old['id'] !== $id || ($request['version'] ?? '') !== $this->publicRow($old)['_version']) {
                    throw new Problem('Запись уже изменена или удалена. Обновите список.', 409);
                }
                if ($action === 'delete') {
                    if (($request['confirm'] ?? null) !== $id) throw new Problem('Подтвердите ID для удаления.', 422);
                    $this->ensureUnused($type, $id);
                    $this->query("DELETE FROM $table WHERE id = ?", [$id]);
                } else {
                    $fields = validate($type, $values, $old);
                    $this->references($type, $fields);
                    $set = implode(',', array_map(fn($key)=>"`$key` = ?", array_keys($fields)));
                    $this->query("UPDATE $table SET $set WHERE id = ?", [...array_values($fields), $id]);
                }
            } else {
                throw new Problem('Неизвестная операция.', 422);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
                throw new Problem('Конфликт данных. Проверьте, не занят ли ID в связанных таблицах.', 409);
            }
            throw $e;
        }
    }
}
