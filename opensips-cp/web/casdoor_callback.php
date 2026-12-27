<?php
/*
 * casdoor_callback.php — OpenSIPS CP / Casdoor OAuth2 callback
 *
 * Обрабатывает возврат от Casdoor после /login/oauth/authorize:
 *   1. Проверяет state (CSRF)
 *   2. Обменивает authorization code на access_token  (/api/login/oauth/access_token)
 *   3. Забирает профиль пользователя                    (/api/userinfo)
 *   4. Находит пользователя в ocp_admin_privileges
 *   5. Выставляет сессионные переменные OpenSIPS CP и редиректит на main.php
 */

session_start();
$config = (object)array();

require("../config/globals.php");
require("../config/modules.inc.php");
global $config;

/* ------------------------------------------------------------------ */
/* 0. Проверка режима аутентификации                                  */
/* ------------------------------------------------------------------ */
if (!isset($config->auth_mode) || $config->auth_mode !== "casdoor") {
    header("Location:index.php?err=1");
    exit();
}

/* ------------------------------------------------------------------ */
/* 1. Проверка state (CSRF)                                            */
/* ------------------------------------------------------------------ */
if (!isset($_GET['code'], $_GET['state'], $_SESSION['casdoor_oauth_state'])
    || !is_string($_GET['code']) || $_GET['code'] === ''
    || !is_string($_GET['state']) || !is_string($_SESSION['casdoor_oauth_state'])
    || !hash_equals($_SESSION['casdoor_oauth_state'], $_GET['state'])) {
    error_log('Casdoor callback: state mismatch or missing code/state');
    header("Location:index.php?err=1");
    exit();
}
unset($_SESSION['casdoor_oauth_state']);

if (empty($config->casdoor_endpoint) || empty($config->casdoor_client_id)
    || empty($config->casdoor_client_secret) || empty($config->casdoor_redirect_uri)) {
    error_log('Casdoor callback: incomplete configuration');
    header("Location:index.php?err=1");
    exit();
}

// Record status/size only: response bodies, credentials and authorization codes are sensitive.
function casdoor_http_ok($headers) {
    return isset($headers[0]) && preg_match('~^HTTP/\S+ 2[0-9]{2}(?: |$)~', $headers[0]) === 1;
}

/* ------------------------------------------------------------------ */
/* 2. TLS-опции для file_get_contents (общие для обоих запросов)      */
/* ------------------------------------------------------------------ */
$ssl_opts = array();
if (!empty($config->casdoor_cafile)) {
    // Путь к CA bundle, например /etc/ssl/certs/ca-certificates.crt
    $ssl_opts['cafile'] = $config->casdoor_cafile;
}
// ВРЕМЕННО, только для отладки TLS (не оставлять в проде!):
// $ssl_opts['verify_peer']      = false;
// $ssl_opts['verify_peer_name'] = false;

/* ------------------------------------------------------------------ */
/* 3. Обмен authorization code → access_token                          */
/* ------------------------------------------------------------------ */
$token_url  = rtrim($config->casdoor_endpoint, '/') . '/api/login/oauth/access_token';
$token_post = http_build_query(array(
    'grant_type'    => 'authorization_code',
    'client_id'     => $config->casdoor_client_id,
    'client_secret' => $config->casdoor_client_secret,
    'code'          => $_GET['code'],
    'redirect_uri'  => $config->casdoor_redirect_uri,
));

$token_ctx = stream_context_create(array(
    'http' => array(
        'method'        => 'POST',
        'header'        => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content'       => $token_post,
        'timeout'       => 60,
        'follow_location' => 0,
        'ignore_errors' => true,   // получить тело даже при 4xx/5xx
    ),
    'ssl' => $ssl_opts,
));

unset($http_response_header);
$token_response = @file_get_contents($token_url, false, $token_ctx);

error_log('=== Casdoor token request ===');
error_log('URL: ' . $token_url);
error_log('POST: grant_type=authorization_code client_id=' . $config->casdoor_client_id); // client_secret is NOT logged
error_log('HTTP status: ' . (preg_match('~^HTTP/\S+ ([0-9]{3})~', $http_response_header[0] ?? '', $status) ? $status[1] : 'unavailable'));
error_log('Raw: '  . ($token_response === false ? 'false' : '<' . strlen($token_response) . ' bytes, access_token present: ' . (is_array(json_decode($token_response, true)) && isset(json_decode($token_response, true)['access_token']) ? 'yes' : 'no') . '>')); // token body is NOT logged

if ($token_response === false || !casdoor_http_ok($http_response_header ?? array())) {
    header("Location:index.php?err=1");
    exit();
}
$token_data = json_decode($token_response, true);
if (!is_array($token_data) || !isset($token_data['access_token'])
    || !is_string($token_data['access_token']) || $token_data['access_token'] === ''
    || preg_match('/[\x00-\x20\x7f]/', $token_data['access_token'])) {
    error_log('Casdoor token response: missing or invalid access_token');
    header("Location:index.php?err=1");
    exit();
}

/* ------------------------------------------------------------------ */
/* 4. Получение профиля пользователя (/api/userinfo)                   */
/* ------------------------------------------------------------------ */
$info_url = rtrim($config->casdoor_endpoint, '/') . '/api/userinfo';

$info_ctx = stream_context_create(array(
    'http' => array(
        'method'        => 'GET',
        'header'        => "Authorization: Bearer " . $token_data['access_token'] . "\r\n",
        'timeout'       => 60,
        'follow_location' => 0,
        'ignore_errors' => true,
    ),
    'ssl' => $ssl_opts,
));

unset($http_response_header);
$info_response = @file_get_contents($info_url, false, $info_ctx);

error_log('=== Casdoor userinfo request ===');
error_log('URL: ' . $info_url);
error_log('HTTP status: ' . (preg_match('~^HTTP/\S+ ([0-9]{3})~', $http_response_header[0] ?? '', $status) ? $status[1] : 'unavailable'));
error_log('Raw: '  . ($info_response === false ? 'false' : '<' . strlen($info_response) . ' bytes>')); // user profile (PII) is NOT logged

if ($info_response === false || !casdoor_http_ok($http_response_header ?? array())) {
    header("Location:index.php?err=1");
    exit();
}
$user_data = json_decode($info_response, true);

$claim = isset($config->casdoor_username_claim) ? $config->casdoor_username_claim : 'preferred_username';
if (!is_array($user_data) || !isset($user_data[$claim])
    || !is_string($user_data[$claim]) || trim($user_data[$claim]) === '') {
    error_log('Ожидаемый claim "' . $claim . '" не найден в ответе');
    header("Location:index.php?err=1");
    exit();
}
$name = $user_data[$claim];

/* ------------------------------------------------------------------ */
/* 5. Поиск пользователя в ocp_admin_privileges                        */
/* ------------------------------------------------------------------ */
include("db_connect.php");
$stmt = $link->prepare("SELECT * FROM ocp_admin_privileges WHERE username = ?");
if (!$stmt->execute(array($name))) {
    print_r("Failed to fetch credentials!");
    error_log(print_r($stmt->errorInfo(), true));
    die;
}
$resultset = $stmt->fetchAll();
if (!isset($resultset) || count($resultset) == 0) {
    error_log('Casdoor callback: user not found in ocp_admin_privileges');
    header("Location:index.php?err=1");
    exit();
}

$avail_tools = $resultset[0]['available_tools'];
$avail_perms = $resultset[0]['permissions'];

/* ------------------------------------------------------------------ */
/* 6. Заполнение сессионных переменных OpenSIPS CP                     */
/* ------------------------------------------------------------------ */
// Same clean-session behavior as the local 9.3.6 login.
session_unset();
session_regenerate_id(true);

$_SESSION['temp_user_login'] = $name;
if (!is_null($resultset[0]['secret'])) {
    $_SESSION['secret'] = $resultset[0]['secret'];
} else {
    unset($_SESSION['secret']);
}

$_SESSION['temp_user_tabs'] = ($avail_tools == "all") ? "*" : $avail_tools;
$_SESSION['temp_user_priv'] = ($avail_perms == "all") ? "*" : $avail_perms;

/* Дополнительная локальная 2FA применяется только если включена в OSCP. */
if (!empty($config->twoFactor)) {
    header("Location:auth_index.php");
    exit();
}

$_SESSION['user_login'] = $_SESSION['temp_user_login'];
$_SESSION['user_tabs']  = $_SESSION['temp_user_tabs'];
$_SESSION['user_priv']  = $_SESSION['temp_user_priv'];

/* ------------------------------------------------------------------ */
/* 7. Выбор дефолтного модуля / dashboard                              */
/* ------------------------------------------------------------------ */
$dashboard    = false;
$default_path = NULL;

foreach ($config_modules as $menuitem => $menuitem_config) {
    if (!$menuitem_config['enabled']) {
        continue;
    }
    if (!isset($menuitem_config['modules'])) {
        continue;
    }

    if (isset($menuitem_config['modules']['dashboard'])
        && $menuitem_config['modules']['dashboard']['enabled']
        && ($avail_tools == "all" || in_array("dashboard", explode(",", $avail_tools), true))) {
        $dashboard = true;
    }

    foreach ($menuitem_config['modules'] as $module => $values) {
        if (isset($values['enabled']) && !$values['enabled']) {
            continue;
        }
        if (isset($values['default']) && $values['default']) {
            $default_path = 'tools/';
            if (!isset($values['path'])) {        // было $value['path'] — исправлено
                $default_path .= $menuitem . '/' . $module;
            } else {
                $default_path .= $values['path'];
            }
            $default_path .= '/index.php';
            if (!file_exists($default_path)) {
                $default_path = NULL;
            }
        }
    }
}

if ($default_path != NULL) {
    $_SESSION['path'] = $default_path;
} else if ($dashboard) {
    $query = "SELECT COUNT(*) as panel_no FROM ocp_dashboard;";
    $stmt  = $link->prepare($query);
    if (!$stmt->execute(NULL)) {
        print_r("Failed to fetch db!");
        error_log(print_r($stmt->errorInfo(), true));
        die;
    }
    $resultset = $stmt->fetchAll();
    if ($resultset[0]['panel_no'] > 0) {
        $_SESSION['path'] = "tools/system/dashboard/dashboard.php";
    }
}

header("Location:main.php");
exit();
?>
