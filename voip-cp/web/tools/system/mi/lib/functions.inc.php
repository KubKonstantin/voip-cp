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


function mi_html($value)
{
	return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mi_history_text($message, $errors)
{
	$failed = !empty($errors);
	$json = json_encode($failed ? $errors : $message,
		JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	if ($json === false)
		return "MI ERROR: Cannot display response: ".json_last_error_msg();

	return $failed ? "MI ERROR: ".$json : $json;
}

function get_command_list($mi_url)
{
	$errors = array();
	$message = mi_command("which", NULL, $mi_url, $errors, true);
	$_SESSION['mi_command_list'] = array();
	if (!empty($errors))
		return "which: ".mi_history_text(NULL, $errors);
	if (!is_array($message) || empty($message))
		return "which: No MI commands returned";
	foreach ($message as $command) {
		if (is_string($command) && $command !== '')
			$_SESSION['mi_command_list'][] = $command;
	}
	return empty($_SESSION['mi_command_list']) ? "which: Invalid command list" : "";
}

function print_command_list()
{
	$commands = $_SESSION['mi_command_list'] ?? array();
	sort($commands);
	echo '<select name="comm_list" class="dataSelect" onchange="this.form.mi_cmd.value=this.value">';
	echo '<option value="">- select -</option>';
	foreach ($commands as $cmd) {
		$name = mi_html($cmd);
		echo '<option value="'.$name.'">'.$name.'</option>';
	}
	echo '</select>';
}

function show_boxes($boxen, $current_box)
{
	global $page_name;

	if (empty($boxen) || !is_array($boxen))
		return '';
	if ($current_box === '')
		$current_box = key($boxen);
	if (!array_key_exists($current_box, $boxen))
		$current_box = '';

	echo '<form action="'.mi_html($page_name).'?action=change_box" method="post" name="boxen_select" style="margin:0px!important">';
	csrfguard_generate();
	echo '<select name="box_val" class="boxSelect" onchange="this.form.submit()">';
	if ($current_box === '')
		echo '<option value="" selected disabled>- select -</option>';
	foreach ($boxen as $key => $val) {
		echo '<option value="'.mi_html($key).'"';
		if ($key === $current_box) echo ' selected';
		echo '>'.mi_html($val !== null && $val !== '' ? $val : $key).'</option>';
	}
	echo '</select></form>';
	return $current_box;
}
