<?php
require_once(__DIR__."/../../../../system/dashboard/template/widget/widget.php");

// Keep existing panel layouts, but never open the CDR database from Dashboard.
class cdr_widget extends widget
{
    public $status_module = null;

    function __construct($array) {
        $title = $array['widget_name'] ?? 'CDR';
        // Ignore the refresh period stored by older versions of the widget.
        parent::__construct($array['panel_id'], $title, 2, 3, $title, 0);
    }

    public static function get_name() {
        return "CDR widget";
    }

    function echo_content() {
        $tabs = $_SESSION['user_tabs'] ?? '';
        if ($tabs !== '*' && !in_array('cdrviewer', explode(',', $tabs), true)) {
            echo '<p>Нет доступа к CDR Viewer</p>';
            return;
        }
        echo '<p style="padding:18px 6px"><a class="menuItem" href="../../../main.php?tool=cdrviewer" target="_top">Открыть CDR Viewer →</a></p>';
    }

    public static function new_form($params = null) {
        form_generate_input_text("Name", "", "widget_name", null, $params['widget_name'] ?? "CDR", 20, null);
    }

    static function get_description() {
        return "Opens CDR Viewer without querying call records on the dashboard.";
    }
}
