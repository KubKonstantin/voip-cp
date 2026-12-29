<?php
$astHelp = [
    'endpoints' => ['Управляйте абонентами и SIP-транками.', 'Для нового телефона выберите «Абонент». Мастер свяжет Endpoint, адрес AOR и профиль Auth. Для оператора с авторизацией по IP выберите «IP-транк». Отдельный Endpoint можно связать с существующими объектами.'],
    'aors' => ['Статические адреса и правила регистрации устройств.', 'AOR определяет, куда отправлять вызовы. Для телефона задайте лимит контактов. Для транка укажите постоянный SIP-адрес. Qualify задаёт интервал проверки доступности в секундах.'],
    'auths' => ['Профили входящей и исходящей аутентификации.', 'Создайте профиль userpass и укажите его ID в настройках устройства или регистрации. Текущий пароль не передаётся браузеру. Пустое поле при редактировании сохраняет пароль.'],
    'identify' => ['Сопоставление входящего трафика с Endpoint по IP.', 'Задавайте только доверенные адреса оператора. Проверьте маску сети и входящий контекст Endpoint до сохранения.'],
    'registrations' => ['Параметры исходящей регистрации у провайдера.', 'Здесь хранится конфигурация REGISTER. Для проверки фактического состояния используйте pjsip show registrations. Изменения могут потребовать перечитывания конфигурации Asterisk.'],
    'contacts' => ['Динамические контакты, которые создаёт Asterisk.', 'Срок действия регистрации не показывает результат OPTIONS. Для изменения лимитов перейдите в «Адреса AOR». Контакты обновляются самим Asterisk.'],
];
$astWrite = $astRole === 'edit' && $astPage !== 'contacts';
$astConfig = [
    'page'=>$astPage, 'fields'=>Voip\Asterisk\FIELDS[$astPage],
    'required'=>Voip\Asterisk\REQUIRED[$astPage] ?? [], 'lengths'=>Voip\Asterisk\LENGTHS,
    'bool'=>Voip\Asterisk\BOOLEANS, 'numbers'=>Voip\Asterisk\NUMBERS,
    'links'=>Voip\Asterisk\LINKS[$astPage] ?? [], 'title'=>$astSections[$astPage][3],
    'csrf'=>$astWrite ? $_SESSION['ast_csrf'] : '',
];
?>
<main class="scroll">
  <div class="content ast" data-config="<?=esc(json_encode($astConfig, JSON_UNESCAPED_UNICODE))?>">
    <header class="ast-head">
      <div>
        <h1><?=esc($section)?></h1>
        <p><?=esc($astHelp[$astPage][0])?></p>
      </div>
      <?php if ($astWrite): ?>
      <div class="ast-actions">
        <?php if ($astPage === 'endpoints'): ?>
          <button data-new="create">+ Endpoint</button>
          <button data-new="trunk"><?=icon('drouting')?> IP-транк</button>
          <button data-new="subscriber" class="primary">+ Абонент</button>
        <?php else: ?>
          <button data-new="create" class="primary">+ <?=esc($astSections[$astPage][3])?></button>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </header>
    <?php if (!$astRole): ?>
      <section class="ast-note">
        <h2>Настройте доступ к Asterisk</h2>
        <p>Для управления добавьте логин <b><?=esc($account)?></b> в ASTERISK_EDITORS. Подключение к Realtime задаётся переменными ASTERISK_DB_* на сервере.</p>
      </section>
    <?php else: ?>
      <?php if ($astRole === 'read'): ?><p class="ast-note">Вашему логину разрешён просмотр. Для изменений нужен доступ ASTERISK_EDITORS.</p><?php endif; ?>
      <section id="ast-list" aria-label="<?=esc($section)?>">
        <div class="ast-tools">
          <label class="search"><?=icon('search')?><input type="search" id="ast-q" aria-label="Поиск"></label>
          <span class="ast-source"><?=icon('system')?><?=esc($astSections[$astPage][2])?></span>
          <button id="ast-reload" title="Обновить список" aria-label="Обновить список">
            <svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M20 10a8 8 0 1 0-1.6 7M20 4v6h-6"/></svg>
          </button>
        </div>
        <div id="ast-status" role="status" hidden></div>
        <table aria-label="<?=esc($section)?>"><thead></thead><tbody></tbody></table>
        <p id="ast-empty" role="status">Загрузка…</p>
        <footer>
          <span id="ast-count"></span>
          <time id="ast-time"></time>
          <button id="ast-prev" aria-label="Назад"><?=icon('next')?></button>
          <button id="ast-next" aria-label="Вперёд"><?=icon('next')?></button>
        </footer>
      </section>
      <noscript>Для управления Realtime включите JavaScript.</noscript>
    <?php endif; ?>
    <details class="ast-help">
      <summary><?=icon('config')?> Как настроить <?=esc($astSections[$astPage][3])?> <?=icon('next')?></summary>
      <p><?=esc($astHelp[$astPage][1])?></p>
      <p>Сохранение меняет данные Realtime. Учитывайте кэш Sorcery и конфигурацию pjsip.conf. Панель не перезагружает Asterisk и не создаёт правил диалплана.</p>
    </details>
    <template id="ast-trash-icon"><svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/></svg></template>
    <dialog id="ast-editor" aria-labelledby="ast-title">
      <form autocomplete="off" method="dialog">
        <header><div><small>Asterisk / <?=esc($section)?></small><h2 id="ast-title"></h2></div>
          <button type="button" id="ast-close" aria-label="Закрыть"><?=icon('close')?></button>
        </header>
        <div id="ast-body"></div>
        <div id="ast-error" role="alert" hidden></div>
        <footer><button type="button" id="ast-cancel">Отмена</button><button type="submit" class="primary">Сохранить</button></footer>
      </form>
    </dialog>
  </div>
</main>
