<?php
declare(strict_types=1);

namespace Voip\Asterisk;

// Keys are the complete routing and SQL identifier allowlists. No table or
// column names from the request are used directly in a statement.
const SECTIONS = [
    'endpoints' => ['Устройства SIP', 'cdrviewer', 'ps_endpoints', 'Endpoint'],
    'aors' => ['Адреса AOR', 'addresses', 'ps_aors', 'AOR'],
    'auths' => ['Авторизация', 'admin', 'ps_auths', 'Auth'],
    'identify' => ['Привязки IP', 'drouting', 'ps_endpoint_id_ips', 'Identify'],
    'registrations' => ['Регистрации', 'siptrace', 'ps_registrations', 'Регистрация'],
    'contacts' => ['Контакты', 'users', 'ps_contacts', 'Контакт'],
];
const FIELDS = [
    'endpoints' => ['id','callerid','context','transport','aors','auth','outbound_auth','disallow','allow',
        'direct_media','rtp_symmetric','force_rport','rewrite_contact','from_user','from_domain'],
    'aors' => ['id','contact','max_contacts','remove_existing','qualify_frequency','default_expiration'],
    'auths' => ['id','username','auth_type','realm'],
    'identify' => ['id','endpoint','match'],
    'registrations' => ['id','server_uri','client_uri','outbound_auth','transport','contact_user','expiration',
        'retry_interval','max_retries','line','endpoint'],
    'contacts' => ['id','endpoint','uri','expiration_time','reg_server'],
];
const LINKS = [
    'endpoints' => ['aors'=>'aors','auth'=>'auths','outbound_auth'=>'auths'],
    'identify' => ['endpoint'=>'endpoints'],
    'registrations' => ['outbound_auth'=>'auths','endpoint'=>'endpoints'],
];
const REQUIRED = [
    'endpoints' => ['context'], 'aors' => [], 'auths' => ['username'],
    'identify' => ['endpoint','match'], 'registrations' => ['client_uri','server_uri'],
];
const BOOLEANS = ['direct_media','rtp_symmetric','force_rport','rewrite_contact','remove_existing','line'];
const NUMBERS = ['max_contacts','qualify_frequency','default_expiration','expiration','retry_interval','max_retries'];
const LENGTHS = ['id'=>255, 'aors'=>2048, 'auth'=>255, 'outbound_auth'=>255, 'endpoint'=>255,
    'contact'=>255, 'server_uri'=>255, 'client_uri'=>255, 'realm'=>255, 'match'=>80,
    'password'=>80, 'allow'=>200, 'disallow'=>200];

class Problem extends \RuntimeException {}

function role(string $login): string
{
    if (trim($login) !== '') {
        foreach (['edit'=>'ASTERISK_EDITORS', 'read'=>'ASTERISK_READERS'] as $mode=>$variable) {
            if (in_array($login, array_map('trim', explode(',', (string)getenv($variable))), true)) {
                return $mode;
            }
        }
    }
    return '';
}

function checkRequest(string $method, string $role, string $token, string $sent): void
{
    if ($role === '') throw new Problem('Нет доступа. Проверьте ASTERISK_EDITORS или ASTERISK_READERS.', 403);
    if ($method === 'GET') return;
    if ($method !== 'POST') throw new Problem('Метод не поддерживается.', 405);
    if ($role !== 'edit') throw new Problem('Нет прав на изменение Asterisk.', 403);
    if ($token === '' || !hash_equals($token, $sent)) throw new Problem('Обновите страницу и повторите действие.', 403);
}

function ids(?string $value): array
{
    return array_values(array_unique(array_filter(array_map('trim', explode(',', $value ?? '')), 'strlen')));
}

function validId(string $value): bool
{
    return (bool)preg_match('/^[a-zA-Z0-9_+@.:-]{1,255}$/D', $value);
}

function validNetwork(string $value): bool
{
    [$ip,$prefix] = array_pad(explode('/', $value, 2), 2, null);
    return filter_var($ip, FILTER_VALIDATE_IP) !== false && ($prefix === null ||
        (ctype_digit($prefix) && (int)$prefix >= 1 && (int)$prefix <= (str_contains($ip, ':') ? 128 : 32)));
}

function validUri(string $value): bool
{
    // Do not accept passwords, headers, newlines or lists in a single URI.
    return preg_match('~^sips?:(?:[a-z0-9_+.%*-]+@)?(?:[a-z0-9._-]+|\\[[0-9a-f:.]+\\])(?::([0-9]{1,5}))?(?:;[a-z0-9._=:+%-]+)*$~iD', $value, $m)
        && (!isset($m[1]) || ((int)$m[1] > 0 && (int)$m[1] <= 65535));
}

function validate(string $type, array $input, ?array $old): array
{
    $fields = FIELDS[$type];
    if ($type === 'auths') $fields[] = 'password';
    $values = [];
    foreach ($input as $key=>$raw) {
        if (!in_array($key, $fields, true) || !is_string($raw) || $key === 'auth_type' ||
            ($old && $key === 'id') || preg_match('/[\x00-\x1f\x7f]/', $raw)) {
            throw new Problem('Недопустимое поле или формат данных.', 422);
        }
        $v = $key === 'password' ? $raw : trim($raw);
        if ($key === 'password' && $v === '') continue;
        $max = LENGTHS[$key] ?? 40;
        if (strlen($v) > 4*$max || preg_match_all('/./us', $v) > $max) {
            throw new Problem("Поле $key допускает до $max символов.", 422);
        }
        if ($v === '') {
            $values[$key] = null;
            continue;
        }
        if (in_array($key, BOOLEANS, true) && !in_array($v, ['yes','no'], true)) {
            throw new Problem("Выберите yes или no для $key.", 422);
        }
        if (in_array($key, NUMBERS, true) && (!ctype_digit($v) || (int)$v > 2147483647)) {
            throw new Problem("Поле $key должно содержать целое неотрицательное число.", 422);
        }
        if ($key === 'match' && (!ids($v) || array_filter(ids($v), fn($ip)=>!validNetwork($ip)))) {
            throw new Problem('Укажите IP или подсеть CIDR с ненулевой маской.', 422);
        }
        if (in_array($key, ['contact','server_uri','client_uri'], true)) {
            $uris = $key === 'contact' ? ids($v) : [$v];
            if (!$uris || array_filter($uris, fn($uri)=>!validUri($uri))) {
                throw new Problem("Проверьте $key. Укажите адрес sip: или sips: без пароля.", 422);
            }
            $v = implode(',', $uris);
        }
        if (isset(LINKS[$type][$key])) {
            $parts = ids($v);
            if (!$parts || ($key === 'endpoint' && count($parts) !== 1) ||
                array_filter($parts, fn($id)=>!validId($id))) throw new Problem("Проверьте список $key.", 422);
            $v = implode(',', $parts);
        }
        if ($key === 'password' && (strlen($v) < 12 || trim($v) === '')) {
            throw new Problem('Используйте SIP-пароль длиной от 12 символов.', 422);
        }
        $values[$key] = $v;
    }
    if (!$old && !validId($values['id'] ?? '')) {
        throw new Problem('Укажите ID без пробелов. Допустимы латиница, цифры и _ + @ . : -', 422);
    }
    if ($type === 'auths') {
        if (!$old) {
            $values['auth_type'] = 'userpass';
            if (!isset($values['password'])) throw new Problem('Укажите SIP-пароль.', 422);
        } elseif ($old['auth_type'] !== 'userpass') {
            throw new Problem('Изменять можно только профили userpass.', 422);
        }
    }
    if (!$values) throw new Problem('Нет изменений для сохранения.', 422);
    $merged = $values + ($old ?? []);
    foreach (REQUIRED[$type] as $key) {
        if (!strlen((string)($merged[$key] ?? ''))) throw new Problem("Заполните поле $key.", 422);
    }
    if ($type === 'registrations' && ($merged['line'] ?? '') === 'yes' && !isset($merged['endpoint'])) {
        throw new Problem('Для line=yes выберите Endpoint.', 422);
    }
    return $values;
}
