<?php
// Product registry for the new control panel. Only fixed keys are routable.
// This registry grants no permissions and contains no credentials.
$voip_products = [
    'opensips' => ['name' => 'OpenSIPS'],
    'asterisk' => [
        'name' => 'Asterisk',
        'description' => 'Управление узлами Asterisk.',
        'planned' => ['Состояние узлов', 'PJSIP и активные каналы', 'Маршрутизация и очереди'],
    ],
    'freeswitch' => [
        'name' => 'FreeSWITCH',
        'description' => 'Управление узлами FreeSWITCH.',
        'planned' => ['Состояние узлов', 'SIP-профили и шлюзы', 'Активные сессии'],
    ],
    'queues' => [
        'name' => 'Platform management',
        'description' => 'Управление платформой и сервисами очередей.',
        'planned' => ['Список очередей', 'Операторы и состояние', 'Метрики ожидания и обработки'],
    ],
];

function voip_product_id(): string
{
    global $voip_products;
    $id = $_GET['product'] ?? 'opensips';
    return is_string($id) && isset($voip_products[$id]) ? $id : 'opensips';
}
