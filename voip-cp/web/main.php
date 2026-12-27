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
session_start();
require("../config/modules.inc.php");
require_once("../config/products.inc.php");
$product = voip_product_id();
require("../config/local.inc.php");

if (!isset($_SESSION['user_login'])) {
	header("Location: /cp/index.php?err=1");
	exit;
}

$main_body="blank.php";
if ($product === "opensips") {
	if (isset($_SESSION['path'])) {
		$main_body = $_SESSION['path'];
		unset($_SESSION['path']);
	}
	if (isset($_SESSION['current_tool'])) {
		foreach ($config_modules as $menuitem => $menuitem_config) {
			if (!$menuitem_config['enabled'])
				continue;
			# if it has no modules, do not print it at all
			if (!isset($menuitem_config['modules']))
				continue;
			foreach ($menuitem_config['modules'] as $key => $value) {
				# if the module is not available, skip it
				if (!isset($value['enabled']) || !$value['enabled'] ||
						$key != $_SESSION['current_tool'])
					continue;
				$path = 'tools/';
				# check if there is a path and it exists
				if (!isset($value['path']))
					$path .= $menuitem . '/' . $key;
				else
					$path .= $value['path'];
				$path .= $_SESSION['user_active_page'];
				# check if the module actually exists
				if (file_exists($path)) {
					$main_body=$path;
					break;
				}
			}
		}
	}
	require_once("common/cfg_comm.php");
	load_db_config();
} else {
    $main_body = "product.php?product=" . $product;
}
?>

<html>

<head>
 <meta charset="utf-8">
 <title>VoIP Control Panel · <?=htmlspecialchars($voip_products[$product]["name"], ENT_QUOTES, "UTF-8")?></title>
</head>
<script>
function onXloadfunction() {
	var path = top.frames['main_body'].location.pathname;
	var items = path.split('/');
	if (items.length>4 && items[items.length-4]=="tools") {
		var tool = items[items.length-2];
		var section = items[items.length-3];
		top.frames['main_menu'].UpdateWholeMenu(tool);
	}
}

</script>

<frameset border="0" frameborder="0" framespacing="0" rows="30,*,25">

 <frame noresize scrolling="no" src="header.php?product=<?=$product?>" name="main_header">

 <frameset border="0" frameborder="0" framespacing="0" cols="200,*">
  <frame noresize scrolling="auto" src="menu.php?product=<?=$product?>" name="main_menu" id="side-bar" class="side-menu">
  <frame noresize scrolling="auto" src="<?=htmlspecialchars($main_body, ENT_QUOTES, "UTF-8")?>" name="main_body" onload="onXloadfunction();">
 </frameset>

 <frame noresize scrolling="no" src="footer.php" name="main_footer">

</frameset>

</html>
