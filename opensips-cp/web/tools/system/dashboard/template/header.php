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

require_once("../../../../config/session.inc.php");
require_once("../../../../config/tools/system/dashboard/db.inc.php");
require_once("../../../../config/db.inc.php");
$page_name = basename($_SERVER['SCRIPT_NAME']);
$current_req = basename($_SERVER['REQUEST_URI']);
$page_id = substr($page_name, 0, strlen($page_name) - 4);
$_SESSION['current_group'] = "system";
$_SESSION['current_tool'] = "dashboard";
$no_result = "No Data Found.";
load_panels();

// Keep database IDs as keys so the menu and the rendered panel agree.
$sorted_panels = $_SESSION['config']['panels'] ?? [];
uasort($sorted_panels, static fn($a, $b) =>
	($a['order'] <=> $b['order']) ?: ($a['id'] <=> $b['id'])
);
$dashboardAction = $_POST['action'] ?? $_GET['action'] ?? '';
$requestedId = $_GET['panel_id'] ?? null;
$current_tab = (is_string($requestedId) || is_int($requestedId)) && isset($sorted_panels[$requestedId])
	? (int)$requestedId : null;

// Only navigation may fall back to another panel. Never retarget an edit.
if (in_array($dashboardAction, ['', 'back', 'display_panel', 'view_new_panel'], true)) {
	$current_tab ??= $dashboardAction === 'view_new_panel'
		? array_key_last($sorted_panels) : array_key_first($sorted_panels);
	$dashboardAction = $current_tab === null ? 'edit_panel' : 'display_panel';
}
?>

<html>

<head>
 <link href="../../../style_tools.css" type="text/css" rel="StyleSheet">
</head>

<body bgcolor="#e9ecef" id="admin_config">
<center>
<table width="90%" cellpadding="5" cellspacing="5" border="0">
 <tr  valign="top" height="20">
  <td><?php require("template/menu.php") ?></td>
 </tr>
 <tr valign="top" align="center"> 
  <td>
   <img src="../../../images/share/spacer.gif" width="10" height="5"><br>
