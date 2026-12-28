<?php
require_once __DIR__ . '/../../../../system/dashboard/template/widget/widget.php';

class loadbalancer_widget extends widget
{
    private const PERIODS = [15, 30, 60, 120, 300];
    private int $enabled = 0;
    private int $disabled = 0;
    private string $notice = '';

    public static function get_name() {
        return 'Load Balancer';
    }

    public static function get_description() {
        return 'Enabled and disabled Load Balancer destinations on the selected OpenSIPS box (MI lb_list).';
    }

    public static function new_form($params = null) {
        [$ids, $names] = self::get_boxes();
        form_generate_input_text('Name', null, 'widget_name', null,
            $params['widget_name'] ?? self::get_name(), 32, null);
        form_generate_select('Box', null, 'widget_box', 205, $params['widget_box'] ?? ($ids[0] ?? ''),
            array_map('form_escape', $ids), array_map('form_escape', $names));
        form_generate_select('Refresh period', 'Seconds', 'widget_refresh', 100,
            $params['widget_refresh'] ?? 60, self::PERIODS, ['15 s', '30 s', '60 s', '120 s', '300 s']);
    }

    public function __construct($params) {
        $period = (int)($params['widget_refresh'] ?? 60);
        if (!in_array($period, self::PERIODS, true)) $period = 60;
        $name = trim((string)($params['widget_name'] ?? ''));
        $title = htmlspecialchars($name !== '' ? $name : self::get_name(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        parent::__construct($params['panel_id'], $title, 2, 2, $title, $period * 1000);

        // Creating a card only needs its size. Query MI once per render or refresh.
        if (!defined('OCP_DASHBOARD_RENDER') && !defined('OCP_DASHBOARD_REFRESH')) return;
        $tabs = $_SESSION['user_tabs'] ?? '';
        if (($_SESSION['user_priv'] ?? '') !== '*' && $tabs !== '*' &&
            !in_array('loadbalancer', explode(',', $tabs), true)) {
            $this->status_module = null;
            $this->notice = 'Нет доступа к Load Balancer';
            return;
        }
        $this->set_status(self::STATUS_CRIT);
        $box = self::get_box($params);
        if (empty($box['mi_conn'])) {
            $this->notice = 'Проверьте Box и подключение MI';
            return;
        }
        require_once __DIR__ . '/../../../../../common/mi_comm.php';
        $errors = [];
        $reply = mi_command('lb_list', null, $box['mi_conn'], $errors);
        if ($errors || !is_array($reply['Destinations'] ?? null)) {
            $this->notice = 'Нет данных от MI lb_list';
            return;
        }
        foreach ($reply['Destinations'] as $destination) {
            $state = $destination['enabled'] ?? null;
            if ($state === 'yes') {
                ++$this->enabled;
            } elseif ($state === 'no') {
                ++$this->disabled;
            } else {
                $this->notice = 'Неизвестный формат ответа lb_list';
                return;
            }
        }
        if (!$this->enabled && !$this->disabled) {
            $this->notice = 'Нет направлений';
            $this->set_status(self::STATUS_UNKNOWN);
            return;
        }
        $this->set_status(!$this->enabled ? self::STATUS_CRIT :
            ($this->disabled ? self::STATUS_WARN : self::STATUS_OK));
    }

    public function echo_content() {
        if ($this->notice !== '') {
            echo '<span>' . $this->notice . '</span>';
            return;
        }
        echo '<table cellpadding="2" style="text-align:left">',
             '<tr><td>Enabled</td><td style="color:green">', $this->enabled, '</td></tr>',
             '<tr><td>Disabled</td><td style="color:', ($this->disabled ? '#b82235' : 'inherit'),
             '">', $this->disabled, '</td></tr></table>';
    }
}
