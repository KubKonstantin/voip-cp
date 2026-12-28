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

require("../../../../config/modules.inc.php");
if ( file_exists("../homer") && $config_modules["system"]["modules"]["homer"]["enabled"]==true )
	$tracer = "homer";
else
if ( file_exists("../siptrace") && $config_modules["system"]["modules"]["siptrace"]["enabled"]==true )
	$tracer = "siptrace";
else
	$tracer = "";

$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

<form action="<?=$page_name?>?action=search" method="post">
<?=$csrfFields?>
<table width="350" class="search-area" cellspacing="2" cellpadding="2" border="0">

 <tr>

  <td class="searchRecord">CDR field</td>
  <td class="searchRecord" > 
  <select name="cdr_field" class="dataSelect" id="select_cdr_field" style="width:100px!important" onChange="changeState_cdr_field()">
	<?php 
	$has_selected = false;
	foreach($show_field as $key => $value) {
		if ($field == $key ) {
			print("<option value='". $escape($key) ."' selected >". $escape($value) ."</option>");
			$has_selected=true;
		} else {
 			print("<option value='". $escape($key) ."'>". $escape($value) ."</option>");
        }		
	}
	print("<option value='none' ".($has_selected?"":"selected")." >None</option>");
 	?>
  </select>
  <input type="text" name="search_regexp" style="width:310px!important" id="search_regexp" value="<?=$escape($term)?>" <?=($has_selected?"":"disabled")?> maxlength="128" class="searchInput">
  </td>
 </tr>


 <tr>
  <td class="searchRecord">Start Date</td>
  <td class="searchRecord"><?=print_cdr_filter_date_time($start, "start")?></td>
 </tr>

 <tr>
  <td class="searchRecord">End Date</td>
  <td class="searchRecord"><?=print_cdr_filter_date_time($end, "end")?></td>
 </tr>


 <tr height="10">
  <td colspan="3" class="searchRecord border-bottom-devider" align="center">
	<input type="submit" name="search" value="Search" class="searchButton">&nbsp;&nbsp;&nbsp;
	<input type="submit" name="show_all" value="Show All" class="searchButton">&nbsp;&nbsp;&nbsp;
	<input type="submit" name="export" value="Export" class="searchButton" onclick="return this.form.start_year.value !== 'none' || this.form.end_year.value !== 'none' || validate_cdr_export()">
 </td>
 </tr>

 </table>
</form>

<script>
(() => {
    // A download keeps the current page open. Use a fresh one-use token for
    // each export so the original Search / Show All form remains usable.
    const form = document.currentScript.previousElementSibling;
    let submitting = false;
    form.addEventListener('submit', async event => {
        const button = event.submitter;
        if (button?.name !== 'export' || submitting) return;
        event.preventDefault();
        button.disabled = true;
        try {
            const response = await fetch('cdrviewer.php?action=csv_token', {cache: 'no-store'});
            if (!response.ok) throw new Error();
            const token = await response.json();
            form.addEventListener('formdata', e => {
                e.formData.set('CSRFName', token.name);
                e.formData.set('CSRFToken', token.value);
            }, {once: true});
            submitting = true;
            button.disabled = false;
            form.requestSubmit(button);
        } catch {
            alert('Не удалось начать выгрузку. Обновите страницу и повторите попытку.');
        } finally {
            submitting = false;
            button.disabled = false;
        }
    });
})();
</script>
<?php
$href = static function (array $query) use ($page_name, $escape) {
    return $escape($page_name . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
};
$nav = static function ($target, $direction, $row) use ($idField) {
    return ['page' => $target, 'direction' => $direction, 'at' => $row['time'], 'id' => $row[$idField]];
};
$current = ['page' => $page];
if ($seek) $current += ['direction' => $direction, 'at' => $anchorTime, 'id' => $anchorId];
?>
<table class="ttable" width="95%" cellspacing="1" cellpadding="1" border="0">
 <tr align="center">
  <?php foreach ($show_field as $key => $label) { ?>
   <th class="listTitle" data-field="<?=$escape($key)?>" align="center"><?=$escape($label)?></th>
  <?php } ?>
  <th class="listTitle" align="center">Details</th>
 </tr>
 <?php if (!$result) { ?>
 <tr><td colspan="<?=count($show_field)+1?>" class="rowEven" align="center"><br><?=$no_result?><br><br></td></tr>
 <?php } ?>
 <?php foreach ($result as $index => $row) {
    $style = $index % 2 ? 'rowEven' : 'rowOdd';
 ?>
 <tr align="center">
  <?php foreach ($show_field as $key => $label) {
    $value = $row[$key] ?? '';
  ?>
  <td class="<?=$style?>">
    <?php if ($key === $callField && $tracer !== '') { ?>
      <a href="trace.php?tracer=<?=$tracer?>&amp;callid=<?=rawurlencode((string)$value)?>" class="menuItem" onclick="select_dot()"><b><?=$escape($value)?></b></a>
    <?php } elseif (isset($display_fields[$key])) {
        echo $display_fields[$key]($value);
    } else {
        echo $escape($value);
    } ?>
  </td>
  <?php } ?>
  <td class="<?=$style?>Img" align="center">
    <a href="details.php?cdr_id=<?=rawurlencode((string)$row[$idField])?>" class="menuItem" onclick="window.open(this.href,'info','scrollbars=1,width=550,height=300');return false;"><img src="../../../images/share/details.png" alt="Details" border="0"></a>
  </td>
 </tr>
 <?php } ?>
 <tr>
  <th colspan="<?=count($show_field)+1?>">
   <table class="pagingTable">
    <tr>
     <th align="left">
      <?php if ($page > 1 || $seek) { ?>
       <a href="<?=$href(['page'=>1])?>" class="pageList" title="Первая страница">«</a>
      <?php } ?>
      <?php if ($result && $hasPrev) { ?>
       <a rel="prev" href="<?=$href($nav(max(1, $page-1), 'newer', $result[0]))?>" class="pageList">Назад</a>
      <?php } ?>
      <span class="pageActive"><?=$result ? $page : 0?></span>
      <?php if ($result && $hasNext) { ?>
       <a rel="next" href="<?=$href($nav($page+1, 'older', $result[count($result)-1]))?>" class="pageList">Далее</a>
      <?php } ?>
     </th>
     <th align="right">
      <?php if ($total !== null) { ?>
        Всего записей: <?=$total?>
      <?php } elseif ($page === 1 && !$seek && !$hasNext) { ?>
        Всего записей: <?=count($result)?>
      <?php } else { ?>
        <a href="<?=$href($current + ['total'=>1])?>" class="pageList">Посчитать всего</a>
      <?php } ?>
     </th>
    </tr>
   </table>
  </th>
 </tr>
</table>
