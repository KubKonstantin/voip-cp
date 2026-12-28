<?php
/*
 * Copyright (C) 2011 OpenSIPS Project
 *
 * This file is part of opensips-cp, a free Web Control Panel Application for 
 * OpenSIPS SIP server.
 *
 * opensips-cp is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * opensips-cp is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, USA.
 */

require_once("../../../common/cfg_comm.php");

if (($_GET['action'] ?? '') === 'csv_token' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once("../../../../config/session.inc.php");
    $name = 'CSRFGuard_cdr_' . bin2hex(random_bytes(12));
    header('Cache-Control: no-store');
    header('Content-Type: application/json');
    echo json_encode(['name' => $name, 'value' => csrfguard_generate_token($name)]);
    exit;
}

// The common header authenticates the user and loads the tool settings once.
$exporting = ($_POST['export'] ?? '') === 'Export';
if ($exporting) ob_start();
require("template/header.php");
csrfguard_validate();
if ($exporting) ob_end_clean();

$show_field = cdr_columns(get_settings_value('show_field'));
$idField = get_settings_value('cdr_id_field_name');
$callField = get_settings_value('sip_call_id_field_name');
$perPage = max(1, (int)get_settings_value('results_per_page'));
$cdr_table = get_settings_value('cdr_table');
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$search = $action === 'search' && !empty($_POST);

// An empty start after Show All is intentional. Apply the initial window only
// to sessions that haven't selected a filter yet.
$start = $_SESSION['cdrviewer_search_start'] ?? '';
$end = $_SESSION['cdrviewer_search_end'] ?? '';
$field = $_SESSION['cdrviewer_search_cdr_field'] ?? '';
$term = $_SESSION['cdrviewer_search_val'] ?? '';
if ($search) {
    $clear = isset($_POST['show_all']);
    $field = $clear ? '' : ($_POST['cdr_field'] ?? '');
    if ($field === 'none') $field = '';
    $term = $field === '' ? '' : ($_POST['search_regexp'] ?? '');
    $start = $clear ? '' : cdr_filter_date('start');
    $end = $clear ? '' : cdr_filter_date('end');
} elseif (!isset($_SESSION['cdrviewer_search_start']) && $end === '' && $term === '') {
    $start = date('Y-m-d H:i:s', time() - 86400);
}
if (!is_string($field) || !is_string($term) ||
    ($field !== '' && !array_key_exists($field, $show_field))) {
    http_response_code(400);
    exit('Invalid CDR field.');
}
if ($exporting && $start === '' && $end === '' && $term === '') {
    http_response_code(400);
    exit('Select a date or search filter before exporting.');
}

// The export uses the submitted filters without changing the open list.
if (!$exporting) {
    $_SESSION['cdrviewer_search_start'] = $start;
    $_SESSION['cdrviewer_search_end'] = $end;
    $_SESSION['cdrviewer_search_cdr_field'] = $field;
    $_SESSION['cdrviewer_search_val'] = $term;
    $_SESSION['user_active_page'] = $page_name;
    // Generate the one-use form token before releasing the session lock.
    ob_start();
    csrfguard_generate();
    $csrfFields = ob_get_clean();
}
session_write_close();
require("lib/db_connect.php");

$quote = $config->db_driver === 'pgsql' ? '"' : '`';
$identifier = static function ($name) use ($quote) {
    return $quote . str_replace($quote, $quote . $quote, $name) . $quote;
};
$table = implode('.', array_map($identifier, explode('.', $cdr_table)));
$idSql = $identifier($idField);
$timeSql = $identifier('time');
$filters = [];
$params = [];
if ($start !== '') {
    $filters[] = "$timeSql >= ?";
    $params[] = $start;
}
if ($end !== '') {
    $filters[] = "$timeSql <= ?";
    $params[] = $end;
}
if ($field !== '' && $term !== '') {
    $filters[] = $identifier($field) . (str_contains($term, '%') ? ' LIKE ?' : ' = ?');
    $params[] = $term;
}
$from = " FROM $table" . ($filters ? ' WHERE ' . implode(' AND ', $filters) : '');
$order = " ORDER BY $timeSql DESC, $idSql DESC";
if ($exporting) {
    cdr_put_to_download($from . $order, $params, $identifier);
    exit;
}

// Only the explicit total link runs a count, with the same filters as the list.
$total = null;
if (!$search && ($_GET['total'] ?? '') === '1') {
    $count = $link->prepare("SELECT COUNT(*)" . $from);
    $count->execute($params);
    $total = (int)$count->fetchColumn();
    $count->closeCursor();
}

$page = $search ? 1 : (filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, $perPage)]]) ?: 1);
$direction = $search ? '' : ($_GET['direction'] ?? '');
$anchorTime = $_GET['at'] ?? null;
$anchorId = $_GET['id'] ?? null;
$seek = in_array($direction, ['older', 'newer'], true) &&
    is_string($anchorTime) && $anchorTime !== '' && is_string($anchorId) && $anchorId !== '';
$backwards = $seek && $direction === 'newer';
$offset = '';
if ($seek) {
    // ID breaks ties between calls with exactly the same timestamp.
    $op = $backwards ? '>' : '<';
    $from .= ($filters ? ' AND ' : ' WHERE ') .
        "($timeSql $op ? OR ($timeSql = ? AND $idSql $op ?))";
    array_push($params, $anchorTime, $anchorTime, $anchorId);
    if ($backwards) $order = " ORDER BY $timeSql ASC, $idSql ASC";
} elseif ($page > 1) {
    // Support existing bookmarks and explicit jumps to a page number.
    $offset = ' OFFSET ' . (($page - 1) * $perPage);
}
$fields = array_unique(array_merge(array_keys($show_field), ['time', $idField]));
$columns = implode(', ', array_map($identifier, $fields));
$sql = "SELECT $columns" . $from . $order . ' LIMIT ' . ($perPage + 1) . $offset;
$stm = $link->prepare($sql);
$stm->execute($params);
$result = $stm->fetchAll(PDO::FETCH_ASSOC);
$stm->closeCursor();
$extra = count($result) > $perPage;
if ($extra) array_pop($result);
if ($backwards) $result = array_reverse($result);
$hasPrev = $backwards ? $extra : $page > 1;
$hasNext = $backwards || $extra;

require("lib/cdrviewer.main.js");
require("template/cdrviewer.main.php");
require("template/footer.php");
