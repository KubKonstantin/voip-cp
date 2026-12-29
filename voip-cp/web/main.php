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
if (!isset($_SESSION['user_login'])) {
    header('Location: /cp/index.php?err=1');
    exit;
}
header('Cache-Control: no-store');
require '../config/modules.inc.php';
require '../config/products.inc.php';
require '../config/local.inc.php';
$product = voip_product_id();
$account = (string) $_SESSION['user_login'];
$admin = ($_SESSION['user_priv'] ?? '') === '*';
$tabs = $_SESSION['user_tabs'] ?? '';
$allowed = explode(',', $tabs);
$groups = ['dashboard' => 'Мониторинг', 'users' => 'Пользователи', 'system' => 'Система', 'admin' => 'Администрирование'];
$tools = [];

if ($product === 'opensips') {
    // Only configured and permitted modules can become a frame source.
    foreach ($config_modules as $group => $definition) {
        if (empty($definition['enabled'])) continue;
        foreach ($definition['modules'] ?? [] as $id => $module) {
            if (empty($module['enabled']) || ($tabs !== '*' && !in_array($id, $allowed, true))) continue;
            $path = 'tools/' . ($module['path'] ?? "$group/$id") . '/index.php';
            if (!is_file($path)) continue;
            $groups[$group] ??= $definition['name'];
            $tools[$id] = ['name' => $module['name'], 'path' => $path, 'group' => $group];
        }
    }
    if ($admin) {
        foreach ($config_admin_modules as $id => $module) {
            $path = "tools/admin/$id/index.php";
            if (!empty($module['enabled']) && is_file($path)) {
                $tools[$id] = ['name' => $module['name'], 'path' => $path, 'group' => 'admin'];
            }
        }
    }
}
$requested = $_GET['tool'] ?? '';
$current = is_string($requested) && isset($tools[$requested]) ? $requested : '';
if ($current !== '') {
    require_once 'common/cfg_comm.php';
    load_db_config();
}
$availableGroups = array_intersect_key($groups, array_flip(array_column($tools, 'group')));
$productName = $voip_products[$product]['name'];
$section = $current ? $tools[$current]['name'] : 'Обзор';
if ($product === 'asterisk') {
    require_once __DIR__ . '/../integrations/asterisk/schema.php';
    $astSections = Voip\Asterisk\SECTIONS;
    $astPage = $_GET['section'] ?? '';
    if (!is_string($astPage) || !isset($astSections[$astPage])) $astPage = 'endpoints';
    $section = $astSections[$astPage][0];
    $astRole = Voip\Asterisk\role($account);
    if ($astRole === 'edit') $_SESSION['ast_csrf'] ??= bin2hex(random_bytes(32));
}
$labels = [
    'dashboard' => 'Панель мониторинга', 'cdrviewer' => 'Журнал вызовов', 'dialog' => 'Активные диалоги',
    'siptrace' => 'Трассировка SIP', 'drouting' => 'Маршрутизация', 'dispatcher' => 'Распределение запросов',
    'smonitor' => 'Статистика', 'statusreport' => 'Отчёты о состоянии', 'user_management' => 'Учётные записи',
    'alias_management' => 'Псевдонимы', 'group_management' => 'Группы', 'addresses' => 'Адреса',
    'config' => 'Конфигурация', 'callcenter' => 'Контакт-центр', 'dialplan' => 'План набора',
    'clusterer' => 'Кластеры', 'domains' => 'Домены', 'loadbalancer' => 'Балансировка нагрузки',
    'list_admins' => 'Права доступа', 'boxes_config' => 'Узлы', 'db_config' => 'Базы данных',
    'mi' => 'Команды управления', 'tracer' => 'Трассировка', 'sockets_mgm' => 'Сокеты',
    'tls_mgm' => 'Управление TLS', 'tcp_mgm' => 'Соединения TCP', 'smpp' => 'Шлюз SMPP',
];
function esc(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function icon(string $key): string {
    static $paths = [
        'brand' => 'M2 10v4m4-8v12m4-15v18m4-14v10m4-12v14m4-10v6',
        'opensips' => 'M12 3 2 8l10 5 10-5zM2 12l10 5 10-5M2 16l10 5 10-5',
        'asterisk' => 'M12 3v18M4 7l16 10M4 17 20 7',
        'freeswitch' => 'M3 8h17l-5-5m6 13H4l5 5',
        'queues' => 'M8 6h13M8 12h13M8 18h13M3 6h.5M3 12h.5M3 18h.5',
        'overview' => 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
        'dashboard' => 'M2 12h5l3-9 4 18 3-9h5',
        'users' => 'M15 20v-1a5 5 0 0 0-5-5H7a5 5 0 0 0-5 5v1M12 7a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0M16 4a3.5 3.5 0 0 1 0 6.5M17 14a5 5 0 0 1 5 5v1',
        'system' => 'M4 3h16q1 0 1 1v5q0 1-1 1H4q-1 0-1-1V4q0-1 1-1ZM4 14h16q1 0 1 1v5q0 1-1 1H4q-1 0-1-1v-5q0-1 1-1ZM7 6.5h1M7 17.5h1',
        'admin' => 'M12 2c3 2 6 3 9 3v6q0 7-9 11Q3 18 3 11V5q5-1 9-3Zm-4 10 3 3 5-6',
        'logout' => 'M10 4H4v16h6m-1-8h12m-5-5 5 5-5 5',
        'arrow' => 'M4 12h16m-6-6 6 6-6 6',
        'up' => 'M6 18 18 6H7m11 0v11',
        'next' => 'm9 6 6 6-6 6',
        'panel' => 'M4 4h16q1 0 1 1v14q0 1-1 1H4q-1 0-1-1V5q0-1 1-1Zm5 0v16',
        'search' => 'M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0Zm-2 5 6 6',
        'star' => 'M12 2 15 8.5 22 9.5 17 14.5 18.2 21.5 12 18.1 5.8 21.5 7 14.5 2 9.5 9 8.5z',
        'cdrviewer' => 'M5 3h4l2 5-3 2q2 4 6 6l2-3 5 2v4q0 2-3 2C10 20 4 14 3 6q0-3 2-3ZM15 3h6v6m0-6-7 7',
        'dialog' => 'M3 4h14v11H8l-5 4zm7 14h6l5 3V9',
        'siptrace' => 'M2 12h5l3-9 4 18 3-9h5M4 6v2m16 8v2',
        'drouting' => 'M9 2h6v5H9zM2 17h6v5H2zm14 0h6v5h-6zM12 7v5m-7 5v-5h14v5',
        'smonitor' => 'M4 19V9m8 10V4m8 15v-7',
        'addresses' => 'M12 22S4 14 4 9a8 8 0 1 1 16 0c0 5-8 13-8 13ZM15 9a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
        'config' => 'M3 7h3m5 0h10M3 17h10m5 0h3M11 7a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0Zm7 10a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0Z',
        'expand' => 'M3 9V3h6m6 0h6v6m0 6v6h-6m-6 0H3v-6',
        'close' => 'm6 6 12 12M18 6 6 18',
    ];
    $p = $paths[$key] ?? $paths['system'];
    return '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="'.$p.'"/></svg>';
}
function toolIcon(string $id, string $group): string {
    return icon(match ($id) {
        'dashboard','cdrviewer','dialog','siptrace','drouting','smonitor','addresses','config' => $id,
        'dispatcher','loadbalancer','dialplan' => 'drouting',
        'callcenter' => 'cdrviewer',
        'tls_mgm' => 'admin',
        default => $group,
    });
}
?>
<!doctype html>
<html lang="ru" data-product="<?=esc($product)?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?=esc($section)?> · <?=esc($productName)?> · VoIP CP</title>
  <link rel="stylesheet" href="products.css?v=3">
  <script defer src="panel.js?v=2"></script>
  <?php if ($product === 'asterisk'): ?>
  <link rel="stylesheet" href="asterisk.css?v=2">
  <script defer src="asterisk.js?v=2"></script>
  <?php endif; ?>
</head>
<body data-profile="<?=hash('sha256', $account)?>">
<div class="layout">
  <aside id="sidebar" aria-label="Навигация">
    <div class="brand"><a href="main.php"><i><?=icon('brand')?></i>VoIP<span>CP</span></a>
      <button class="plain mobile" id="closeNav" aria-label="Закрыть меню"><?=icon('close')?></button>
    </div>
    <div class="rail">
      <nav aria-label="Продукты">
        <h2>Продукты</h2>
        <?php foreach ($voip_products as $id => $entry): ?>
          <a class="navline product" href="main.php?product=<?=esc($id)?>" <?=$product === $id ? 'aria-current="page"' : ''?>>
            <?=icon($id)?><?=esc($entry['name'])?>
          </a>
        <?php endforeach; ?>
      </nav>
      <?php if ($product === 'asterisk'): ?>
      <nav aria-label="Управление Asterisk">
        <h2>Asterisk · PJSIP</h2>
        <?php foreach ($astSections as $key => [$name, $glyph]): ?>
          <a class="navline ast-link" href="main.php?product=asterisk&amp;section=<?=esc($key)?>" <?=$astPage === $key ? 'aria-current="page"' : ''?>>
            <?=icon($glyph)?><?=esc($name)?>
          </a>
        <?php endforeach; ?>
      </nav>
      <?php elseif ($product === 'opensips'): ?>
      <nav aria-label="Разделы OpenSIPS">
        <h2>OpenSIPS</h2>
        <a href="main.php" class="navline" <?=$current === '' ? 'aria-current="page"' : ''?>><?=icon('overview')?>Обзор</a>
        <?php foreach ($availableGroups as $group => $name): ?>
          <?php if ($group === 'dashboard' && isset($tools['dashboard']) && count($config_modules[$group]['modules']) === 1): ?>
            <a class="navline" href="main.php?tool=dashboard" <?=$current === 'dashboard' ? 'aria-current="page"' : ''?>><?=icon('dashboard')?>Дашборд</a>
          <?php else: ?>
          <details <?=($tools[$current]['group'] ?? '') === $group ? 'open' : ''?>>
            <summary class="navline"><?=icon($group)?><?=esc($name)?><?=icon('next')?></summary>
            <?php foreach ($tools as $id => $tool): if ($tool['group'] !== $group) continue; ?>
              <a href="main.php?tool=<?=rawurlencode($id)?>" class="sublink" <?=$current === $id ? 'aria-current="page"' : ''?>><?=esc($tool['name'])?></a>
            <?php endforeach; ?>
          </details>
          <?php endif; ?>
        <?php endforeach; ?>
      </nav>
      <?php endif; ?>
    </div>
    <div class="profile">
      <span class="avatar"><?=esc(preg_match('/^./u', $account, $first) ? $first[0] : '?')?></span>
      <div><b><?=esc($account)?></b><small><?=$admin ? 'Администратор' : 'Пользователь'?></small></div>
      <a class="plain" id="menu_logout" title="Выйти" aria-label="Выйти" href="/cp/logout.php"><?=icon('logout')?></a>
    </div>
  </aside>
  <button class="scrim" tabindex="-1" aria-label="Скрыть меню"></button>
  <div class="workspace">
    <header class="topbar">
      <button id="toggleNav" aria-controls="sidebar" class="plain" aria-label="Меню"><?=icon('panel')?></button>
      <div class="crumb"><a href="main.php?product=<?=esc($product)?>"><?=esc($productName)?></a><?=icon('next')?><strong><?=esc($current ? $groups[$tools[$current]['group']] : $section)?></strong></div>
      <nav class="versions" aria-label="Версия панели"><a href="/cp/main.php">Старая<span> версия</span></a><b aria-current="page">Новая<span> версия</span></b></nav>
    </header>
    <?php if ($current !== ''): ?>
      <main class="tool">
        <div class="toolbar"><a href="main.php"><?=icon('overview')?>Обзор</a>
        <h1><?=esc($section)?></h1>
        <button id="expand" class="plain" aria-label="Развернуть инструмент" title="Развернуть инструмент" aria-pressed="false"><?=icon('expand')?></button></div>
        <iframe title="<?=esc($section)?>" name="main_body" src="<?=esc($tools[$current]['path'])?>"></iframe>
      </main>
    <?php elseif ($product === 'asterisk'): ?>
      <?php require __DIR__ . '/../integrations/asterisk/view.php'; ?>
    <?php else: ?>
      <main class="scroll"><div class="content">
        <section class="hero">
          <div class="signal" aria-hidden="true">
            <svg viewBox="0 0 800 240" preserveAspectRatio="none">
              <defs>
                <linearGradient id="wave"><stop stop-color="var(--wave-start)" stop-opacity="0"/><stop offset=".38" stop-color="var(--wave-mid)"/><stop offset=".74" stop-color="var(--wave-peak)"/><stop offset="1" stop-color="var(--wave-end)"/></linearGradient>
              </defs>
              <g fill="none" stroke="url(#wave)">
                <?php for ($i=0; $i<40; $i++): ?>
                <path opacity="<?=0.26+abs(20-$i)/72?>" d="M0 <?=164-$i?> C170 <?=225-$i*2?> 210 <?=20+$i*3?> 340 <?=115+$i?> S490 <?=262-$i*4?> 594 <?=107-$i*1.6?> S735 <?=15+$i*4?> 825 <?=84+$i*2?>"/>
                <?php endfor; ?>
              </g>
            </svg>
          </div>
          <h1><?=esc($productName)?></h1>
          <?php if ($product === 'opensips'): ?>
            <p>Управление вызовами и маршрутизацией SIP</p>
            <?php if (isset($tools['dashboard'])): ?>
            <a class="launch" href="main.php?tool=dashboard">Открыть дашборд <?=icon('arrow')?></a>
            <?php endif; ?>
          <?php else: ?>
            <p><?=esc($voip_products[$product]['description'])?></p><span class="pending">Интеграция не настроена</span>
          <?php endif; ?>
        </section>
        <?php if ($product !== 'opensips'): ?>
          <h2>Планируемые возможности</h2>
          <div class="planned">
          <?php foreach ($voip_products[$product]['planned'] as $i => $feature): ?>
            <div><?=icon(['system','queues','dashboard'][$i] ?? 'overview')?><?=esc($feature)?></div>
          <?php endforeach; ?>
          </div>
        <?php elseif (!$tools): ?>
          <p class="empty">Нет доступных инструментов. Обратитесь к администратору панели.</p>
        <?php else: ?>
          <section aria-labelledby="quickHeading" id="quick" hidden>
            <h2 id="quickHeading">Быстрый доступ</h2><div class="cards"></div>
          </section>
          <section aria-labelledby="toolsHeading">
            <div class="heading">
              <h2 id="toolsHeading">Инструменты <span id="count" aria-live="polite"><?=count($tools)?></span></h2>
              <label class="search"><?=icon('search')?><input id="find" type="search" placeholder="Поиск инструментов" aria-label="Поиск инструментов"><kbd>/</kbd></label>
              <select aria-label="Раздел" id="filter"><option value="">Все разделы</option>
              <?php foreach ($availableGroups as $group => $name): ?>
                <option value="<?=esc($group)?>"><?=esc($name)?></option>
              <?php endforeach; ?>
              </select>
            </div>
            <div class="catalog">
              <div class="line legend"><span>Название</span><span>Раздел</span></div>
              <?php foreach ($tools as $id => $tool): $group = $tool['group']; ?>
              <div class="line row" data-id="<?=esc($id)?>" data-group="<?=esc($group)?>">
                <a class="tool-link" href="main.php?tool=<?=rawurlencode($id)?>">
                  <span class="glyph"><?=toolIcon($id, $group)?></span><b><?=esc($tool['name'])?></b>
                  <span class="hint"><?=esc($labels[$id] ?? $groups[$group])?></span>
                </a>
                <span class="group"><?=esc($groups[$group])?></span>
                <button class="plain favorite" aria-label="Быстрый доступ · <?=esc($tool['name'])?>" aria-pressed="false"><?=icon('star')?></button>
                <?=icon('next')?>
              </div>
              <?php endforeach; ?>
              <div class="empty" id="noMatch" hidden>Ничего не найдено. <button id="reset">Сбросить фильтры</button></div>
            </div>
          </section>
        <?php endif; ?>
      </div></main>
    <?php endif; ?>
  </div>
</div>
<template id="jump"><?=icon('up')?></template>
</body>
</html>
