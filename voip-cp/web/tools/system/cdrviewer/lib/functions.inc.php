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



function print_object($obj_name, $start_value, $end_value, $select_value, $disabled, $disabler, $extra)
{
 $width = 56 + (preg_match("/year/",$obj_name)?20:0);
 echo('<select name="'.$obj_name.'" id="'.$obj_name.'" style="width:'.$width.'px!important" size="1" class="dataSelect" '.($disabled&&(!$disabler)?"disabled":"").$extra.'>');

 if ($disabler) {
	echo('<option value="none" '.($disabled?"selected":"").'>----</option>');
	if ($disabled) $select_value="";
 }
 for ($i=$end_value;$i>=$start_value;$i--)
 {
 	if ($i<10) $value="0".$i;
 	else $value=$i;
 	if ($value==$select_value) $selected="selected";
 	else $selected="";
 	echo('<option value="'.$value.'" '.$selected.'>'.$value.'</option>');
 }
 ?>
 </select>
<?php
}

function print_cdr_filter_date_time($datetime,$obj_name)
{
	if ($datetime=="") {
		$disabled=true;
		$a=date("d");
		$b=date("m");
		$c=date("Y");
		$d=date("H");
		$e=date("i");
		$f=date("s");
	}
	else {
		$disabled=false;
		$a=substr($datetime,8,2);
		$b=substr($datetime,5,2);
		$c=substr($datetime,0,4);
		$d=substr($datetime,11,2);
		$e=substr($datetime,14,2);
		$f=substr($datetime,17,2);;
	}
	echo '<span class="cdr-datetime"><span class="cdr-date">';
	print_object($obj_name."_year",date("Y")-5,date("Y"),$c,$disabled,true, ' onChange="changeState(\''.$obj_name.'\')"' ); echo("<b>-</b>");
	
	print_object($obj_name."_month",1,12,$b,$disabled,false,NULL); echo("<b>-</b>");
	print_object($obj_name."_day",1,31,$a,$disabled,false,NULL);
	echo '</span><span class="cdr-time">';
	print_object($obj_name."_hour",0,23,$d,$disabled,false,NULL); echo("<b>:</b>");
	print_object($obj_name."_minute",0,59,$e,$disabled,false,NULL); echo("<b>:</b>");
	print_object($obj_name."_second",0,59,$f,$disabled,false,NULL);
	echo '</span></span>';
	echo("<script>changeState('".$obj_name."')</script>");
}


function get_field($string){
	global $show_field ;

	reset($show_field);

	foreach ($show_field as $key => $value) {

		if ($value == $string )

		return $key;

	}

}

function cdr_export($start_time,  $end_time ) {

	global $config ;
	$export_csv = get_settings_value("export_csv");
	global $cdr_repository_path ;
	global $cdr_set_field_names;
	global $cdr_export_time_limit;
	global $delay;
	global $link;


	$cdr_table = get_settings_value("cdr_table");

	$sql = "select * " ;

	$sql.=" from ".$cdr_table . " where  ";

	$sql.=" DATE_SUB( ?, INTERVAL ".$delay." SECOND) <= time  and  ";

	$sql.="time <= DATE_SUB( ?, INTERVAL ".$delay." SECOND)"   ;

	$sql .= " order by time desc " ;

	if (isset($cdr_export_time_limit))
		set_time_limit ($cdr_export_time_limit);

	$stm = $link->prepare($sql);
	if ($stm === false)
		die('Failed to issue query, error message : ' . print_r($link->errorInfo(), true));
	$stm->execute( array($start_time,$end_time) );
	$result = $stm->fetchAll(PDO::FETCH_ASSOC);


	$num_rows = count($result);

	echo $num_rows ;


	// same shift as the query bounds: calendar math in UTC, so DST cannot move it
	$from_unix_timestamp_start=gmdate("Y-m-d_H:i:s", strtotime($start_time." UTC") - $delay);

	$from_unix_timestamp_end=gmdate("Y-m-d_H:i:s", strtotime($end_time." UTC") - $delay);

	$date=$from_unix_timestamp_start."__".$from_unix_timestamp_end ;

	$outfile='cdr-'.$date.'.csv';

	$f = fopen($cdr_repository_path.'/'.$outfile, "w");


	$field_separator = ",";
	$line_terminator = "\n" ;

	if ($cdr_set_field_names == 1 ) {

		$line = "";
		$i = 0;
		foreach ($export_csv as $key=>$value) {
			$line .= $value;
			if ($i < count($export_csv) - 1)
				$line .= $field_separator;
			$i++;
		}
		
		$line .=  $line_terminator ;

		fwrite($f , $line , strlen($line));

	}
	for ($j=0;count($result)>$j;$j++) {
		$line = "";

		$i = 0;
		foreach ($export_csv as $key=>$value) {
			$line .= $result[$j][$key];
			if ($i < count($export_csv) - 1)
				$line .= $field_separator;
			$i++;
		}

		$line .=  $line_terminator ;

		fwrite($f , $line , strlen($line));
	}


	fclose($f);

}

// Tool settings support both a field => label map and a list of such maps.
function cdr_columns($columns) {
    if (!isset($columns[0])) return $columns;
    $fields = [];
    foreach ($columns as $item) {
        foreach ($item as $key => $label) $fields[$key] = $label;
    }
    return $fields;
}

function cdr_filter_date($prefix) {
    $year = $_POST[$prefix . '_year'] ?? 'none';
    if ($year === 'none') return '';
    $parts = [];
    foreach (['year', 'month', 'day', 'hour', 'minute', 'second'] as $name) {
        $value = $_POST[$prefix . '_' . $name] ?? '00';
        if (!is_string($value) || !preg_match('/^[0-9]{1,4}$/D', $value)) {
            http_response_code(400);
            exit('Invalid date.');
        }
        $parts[] = (int)$value;
    }
    [$y, $m, $d, $h, $i, $s] = $parts;
    if (!checkdate($m, $d, $y) || $h > 23 || $i > 59 || $s > 59) {
        http_response_code(400);
        exit('Invalid date.');
    }
    return sprintf('%04d-%02d-%02d %02d:%02d:%02d', ...$parts);
}

// Stream rows directly. Concurrent downloads never share a temporary file.
function cdr_put_to_download($query, $params, $identifier) {
    global $config, $link, $cdr_export_time_limit;
    $fields = cdr_columns(get_settings_value('export_csv'));
    $includeHeader = get_settings_value('cdr_set_field_names');
    $custom = function_exists('process_cdr_line_for_export');
    $select = $custom ? '*' : implode(', ', array_map($identifier, array_keys($fields)));
    if ($config->db_driver === 'mysql')
        $link->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    if (isset($cdr_export_time_limit)) set_time_limit($cdr_export_time_limit);
    $stm = $link->prepare('SELECT ' . $select . $query);
    $stm->execute($params);

    header('Cache-Control: no-store');
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="cdr-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    if ($includeHeader == 1) fputcsv($out, array_values($fields), ',', '"', '');
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        if ($custom) process_cdr_line_for_export($row);
        $values = [];
        foreach ($fields as $key => $label) $values[] = $row[$key] ?? '';
        fputcsv($out, $values, ',', '"', '');
    }
    $stm->closeCursor();
    fclose($out);
}
