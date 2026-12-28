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
?>
<head>
<link href="../../../style_tools.css" type="text/css" rel="StyleSheet">
    <link rel="stylesheet" type="text/css" href="css/widget.css?v=3">
    <link rel="stylesheet" type="text/css" href="css/jquery.gridster.min.css">
    <script src="../../../common/vendor/jquery-3.7.1.min.js"></script>
    <script src="jquery.gridster.min.js" type="text/javascript" charset="utf-8"></script>

</head>
<body>

<?php
if (!isset($panel_id) || !isset($_SESSION['config']['panels'][$panel_id])) {
    echo '<p role="status">Panel unavailable. <a href="dashboard.php">Open Dashboard</a></p>';
    return;
}
$panel_id = (int)$panel_id;
$panelWidgets = $_SESSION['config']['panels'][$panel_id]['widgets'] ?? [];
?>
</td>
 </tr>
</table>
 <table id="panel_buttons" hidden>
     <tr><td>
 <form action="<?=$page_name?>?action=add_widget&panel_id=<?=$panel_id?>" method="post">
 <?php csrfguard_generate();
 if (!$_SESSION['read_only']) echo('<input type="submit" name="add_new" value="Add New Widget" class="formButton add-new-btn">') ?>
</form></td><td>
<form action="<?=$page_name?>?action=import_widget&panel_id=<?=$panel_id?>" method="post">
 <?php csrfguard_generate();
 if (!$_SESSION['read_only']) echo('<input type="submit" name="add_new" value="Import New Widget" class="formButton add-new-btn">') ?>
</form></td></tr></table>

</center>

<div class="dashboard-frame" data-panel-id="<?=$panel_id?>">
<?php if (!$panelWidgets) { ?>
    <p role="status">This panel has no widgets yet.</p>
<?php } ?>
<div class="gridster">
    <ul>
    </ul>
</div>
</div>

<script type="text/javascript" id="code">
	document.body.classList.add('dashboard-page');
    document.getElementById('lockButton').style.display = 'block';

    const frame = document.querySelector('.dashboard-frame');
    <?php
    $savedColumns = 4;
    foreach ($panelWidgets as $item) {
        $position = json_decode($item['positions'] ?? 'null', true);
        $edge = (int)($position['col'] ?? 0) + max(1, (int)($position['size_x'] ?? 1)) - 1;
        // Bound generated Gridster styles for malformed imported coordinates.
        if ($edge <= 64) $savedColumns = max($savedColumns, $edge);
    }
    ?>
    const columns = Math.max(<?=$savedColumns?>, Math.floor((frame.clientWidth - 40) / 138));
    var gridster = $(".gridster > ul").gridster({
            widget_base_dimensions: [126, 54],
            widget_margins: [12, 12],
            min_cols: columns,
            max_cols: columns,
            max_rows: <?=max(20, count($panelWidgets) * 5 + 5)?>,
            show_element: function (element) { element.show(); },
            shift_widgets_up: false,
            shift_larger_widgets_down: false,
            collision: {
                wait_for_mouseup: true
            },
            resize: {
                enabled: true
            },
            serialize_params: function($w, wgd) {
                    return { 
                           id: $w.attr('id'),
                           col: wgd.col,
                           row: wgd.row, 
                           size_x: wgd.size_x, 
                           size_y: wgd.size_y 
                    };
            },
            draggable: { 
                stop: function (e, ui, $widget) {
                    var positions = gridster.serialize();
                    positions.push (<?=$panel_id?>);
                    store_dashboard(positions);
                }
            }
        }).data('gridster');
         
</script>

<?php

define('OCP_DASHBOARD_RENDER', true);
if ($_SESSION['config']['panels'][$panel_id]['content'] != null) {
 foreach ($panelWidgets as $widget_id => $widget)
 { 	
    $widget_content = json_decode($widget['content'], true);
    // The panel row and its content key identify the card. A clone can
    // retain IDs from the source panel inside its saved settings.
    if (!is_array($widget_content) || !preg_match('/^[a-zA-Z0-9_-]+$/D', (string)$widget_id))
        continue;
    $widget_content['panel_id'] = $panel_id;
    $widget_content['widget_id'] = $widget_id;
    $widget_positions = json_decode($widget['positions'] ?? 'null', true);
    if (!class_exists($widget_content['widget_type']))
	    continue;
    unset($GLOBALS['dashboard_mi_error']);
    $widget_started = hrtime(true);
    $new_widget = new $widget_content['widget_type']($widget_content);
    $new_widget->set_id($widget_id);
    $widget_array = $new_widget->get_as_array();//this returns info of widget as array
    $new_widget->display_widget();
    $widget_ms = (hrtime(true) - $widget_started) / 1e6;
    if ($widget_ms >= 500) {
        error_log(sprintf('Dashboard slow widget=%s phase=render ms=%.0f', get_class($new_widget), $widget_ms));
    }
?>
<script>
    {
        const card = addWidget(gridster, <?=json_encode($widget_array[0], JSON_HEX_TAG)?>,
            <?=max(1, (int)$new_widget->sizeX)?>, <?=max(1, (int)$new_widget->sizeY)?>,
            <?=(int)($widget_positions['col'] ?? 0)?>, <?=(int)($widget_positions['row'] ?? 0)?>);
        card.dataset.widget = <?=json_encode($widget_content['widget_type'], JSON_HEX_TAG)?>;
        const error = <?=json_encode($GLOBALS['dashboard_mi_error'] ?? null, JSON_HEX_TAG)?>;
        if (error) widgetError(card.id, error);
    }
</script>
     <?php 
 }
}
?>
<script>
    lockPanel();
    new ResizeObserver(() => {
        if (gridster.drag_api.disabled) fitDashboard();
    }).observe(frame);
</script>
