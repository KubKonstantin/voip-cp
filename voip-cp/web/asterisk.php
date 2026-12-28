<?php
declare(strict_types=1);

use function Voip\Asterisk\{allowed, snapshot};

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

session_start(['read_and_close' => true]);
if (!isset($_SESSION['user_login'])) {
    respond(401, ['error' => 'Сессия истекла. Войдите в панель заново.']);
}
$readers = (string) getenv('ASTERISK_READERS');
if (trim($readers) === '') {
    respond(403, ['error' => 'Доступ к Realtime пока не настроен. Добавьте логины в ASTERISK_READERS и настройте подключение к БД.']);
}
if (!allowed((string) $_SESSION['user_login'], $readers)) {
    respond(403, ['error' => 'Нет доступа к Asterisk. Обратитесь к администратору панели.']);
}

try {
    $db = Voip\Asterisk\connect();
    $db->beginTransaction();
    $result = snapshot($db, time());
    $db->commit();
    respond(200, $result);
} catch (PDOException $e) {
    // Don't include SQL, credentials, server names or driver messages in the response.
    error_log('Asterisk Realtime SQLSTATE ' . $e->getCode());
    respond(503, ['error' => isset($db)
        ? 'Не удалось прочитать Realtime. Проверьте права SELECT и схему таблиц PJSIP.'
        : 'Нет соединения с БД Asterisk. Проверьте адрес, учётную запись и TLS.']);
} catch (RuntimeException $e) {
    if ($e->getCode() === 413) {
        respond(413, ['error' => 'В таблице ' . $e->getMessage() . ' больше ' . Voip\Asterisk\LIMIT . ' строк. Неполные данные скрыты.']);
    }
    respond(503, ['error' => 'Проверьте параметры ASTERISK_DB_* в окружении PHP-FPM.']);
}
