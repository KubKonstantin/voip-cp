<?php
declare(strict_types=1);

use Voip\Asterisk\{Problem, Repository};
use function Voip\Asterisk\{checkRequest, connect, role};
use const Voip\Asterisk\SECTIONS;

ini_set('display_errors', '0');
require_once __DIR__ . '/../integrations/asterisk/realtime.php';
header('Cache-Control: private, no-store');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    exit;
}

session_start(['read_and_close'=>true]);
$actor = $_SESSION['user_login'] ?? '';
if (!is_string($actor) || $actor === '') respond(401, ['error'=>'Сессия истекла. Войдите заново.']);
$method = $_SERVER['REQUEST_METHOD'];
$type = $_GET['section'] ?? '';
$request = [];
$status = 200;
try {
    checkRequest($method, role($actor), $_SESSION['ast_csrf'] ?? '', $_SERVER['HTTP_X_AST_CSRF'] ?? '');
    if (!is_string($type) || !isset(SECTIONS[$type])) throw new Problem('Неизвестный раздел.', 404);
    if ($method === 'POST') {
        if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
            throw new Problem('Ожидается JSON.', 415);
        }
        $body = file_get_contents('php://input', false, null, 0, 32769);
        if (strlen($body) > 32768) throw new Problem('Слишком большой запрос.', 413);
        $request = json_decode($body, true, 6);
        if (!is_array($request)) throw new Problem('Некорректный запрос.', 400);
    }
    $repo = new Repository(connect($method === 'POST'));
    if ($method === 'POST') {
        $repo->change($type, $request);
        $result = ['saved'=>true];
    } else {
        $query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        if (strlen($query)>1024) throw new Problem('Слишком длинная строка поиска.', 400);
        $result = $repo->page($type, $query, (int)($_GET['offset'] ?? 0));
    }
} catch (Problem $e) {
    $status = $e->getCode();
    $result = ['error'=>$e->getMessage()];
} catch (Throwable $e) {
    error_log('Asterisk Realtime failure '.get_class($e).' code='.$e->getCode());
    $status = 503;
    $result = ['error'=>isset($repo)
        ? 'Ошибка БД. Проверьте таблицу '.SECTIONS[$type][2].', типы полей и права пользователя.'
        : 'Не удалось подключиться к Realtime. Проверьте параметры ASTERISK_DB_* и TLS.'];
}
if ($method === 'POST') {
    error_log('Asterisk audit '.json_encode([
        'user'=>$actor, 'section'=>is_string($type) ? $type : '',
        'action'=>is_string($request['action'] ?? null) ? $request['action'] : '',
        'id'=>is_string($request['id'] ?? null) ? $request['id'] : '', 'status'=>$status,
    ], JSON_INVALID_UTF8_SUBSTITUTE));
}
respond($status, $result);
