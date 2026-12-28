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
// Read-only polling must not queue navigation behind a slow SQL or MI call.
session_start(['read_and_close' => true]);
if (!isset($_SESSION['user_login'])) {
    http_response_code(401);
    exit;
}
$_SESSION['current_tool'] = 'dashboard';
define('OCP_DASHBOARD_REFRESH', true);
require("../../../common/cfg_comm.php");
get_priv("dashboard");
require("../../../../config/db.inc.php");
require("../../../../config/tools/system/dashboard/db.inc.php");
require("../../../../config/tools/system/dashboard/settings.inc.php");
session_load_from_tool("dashboard");
include("lib/db_connect.php");
$table=get_settings_value_from_tool("custom_table", "dashboard");
$widget_id = $_GET['id'] ?? '';
if (!is_string($widget_id) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $widget_id)) {
    http_response_code(400);
    return;
}
// A cloned panel can keep the source key. Older clients only send id.
$panel_id = $_GET['panel_id'] ?? null;
if ($panel_id === null && preg_match('/^panel_([0-9]+)_widget_[0-9]+$/D', $widget_id, $parts))
    $panel_id = $parts[1];
if (!is_string($panel_id) || !preg_match('/^[0-9]+$/D', $panel_id)) {
    http_response_code(400);
    return;
}

$sql = 'SELECT content FROM '.$table.' WHERE id = ? ';
$stm = $link->prepare($sql);
if ($stm->execute(array($panel_id)) == false) {
	error_log("could not execute $sql: ".print_r($link->errorInfo(), true));
	return;
}

$resultset = $stm->fetchAll(PDO::FETCH_ASSOC)[0] ?? null;
$widgets = json_decode($resultset["content"] ?? '{}', true);
if (!isset($widgets[$widget_id])) {
    http_response_code(404);
	return;
}
load_widgets();
$widget = json_decode($widgets[$widget_id], true);
$widget['panel_id'] = $panel_id;
$widget['widget_id'] = $widget_id;
if (!isset($widget['widget_type']) || !class_exists($widget['widget_type'])) {
    http_response_code(404);
    return;
}
$new_widget = new $widget['widget_type']($widget);
$new_widget->set_id($widget['widget_id']);

$data = $new_widget->get_data();
if ($data === false) {
  echo($new_widget->get_status()."\n");
  $new_widget->echo_content();
} else {
  $response = array("status"=>$new_widget->get_status(), "data"=>$data);
  echo(json_encode($response));
}
// vim:set sw=2 ts=2 et ft=php fdm=marker:
?>
