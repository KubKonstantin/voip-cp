<main class="scroll">
  <div class="content ast">
    <header class="ast-head">
      <div>
        <h1>Asterisk <span>Realtime</span></h1>
        <p>Конфигурация PJSIP и регистрации · Только чтение</p>
      </div>
      <div class="ast-actions">
        <time id="ast-time"></time>
        <button id="ast-refresh" type="button">
          <svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M20 10a8 8 0 1 0-1.6 7M20 4v6h-6"/></svg>
          Обновить
        </button>
      </div>
    </header>
    <div id="ast-notice" role="status">Загружаем данные Realtime…</div>
    <noscript>Для просмотра данных включите JavaScript.</noscript>
    <div id="ast-data" hidden>
      <div class="ast-stats">
        <section>
          <h2>Регистрации PJSIP <button class="ast-info" popovertarget="ast-registration" aria-label="Как считаются регистрации">?</button></h2>
          <div class="ast-tip" id="ast-registration" popover>Каждый endpoint учтён один раз. Сначала учитывается действующая регистрация, затем статический адрес и только потом истёкший контакт. Нажмите на строку легенды, чтобы отфильтровать таблицу.</div>
          <div class="ast-breakdown">
            <div class="ast-ring" aria-hidden="true"><div><strong id="ast-total"></strong>всего</div></div>
            <div id="ast-legend" aria-label="Фильтр по состоянию"></div>
          </div>
        </section>
        <section>
          <h2>Контексты вызовов <button class="ast-info" popovertarget="ast-routing" aria-label="Что такое контекст">?</button></h2>
          <div class="ast-tip" id="ast-routing" popover>Контекст определяет, с какого раздела диалплана начинается вызов. Здесь показаны четыре самых частых контекста по числу endpoint. Выберите строку для фильтрации или найдите любой контекст в списке ниже.</div>
          <div id="ast-contexts"></div>
        </section>
      </div>
      <section class="ast-list">
        <nav aria-label="Данные PJSIP">
          <button data-view="endpoints" aria-pressed="true">Endpoints <span></span></button>
          <button data-view="aors" aria-pressed="false">AOR <span></span></button>
          <button data-view="auths" aria-pressed="false">Auth <span></span></button>
          <button data-view="contacts" aria-pressed="false">Контакты <span></span></button>
          <button data-view="issues" aria-pressed="false">Проверить <span></span></button>
        </nav>
        <div class="ast-filters">
          <label class="search"><?=icon('search')?><input id="ast-search" type="search" aria-label="Поиск по таблице" placeholder="Поиск по ID, AOR, адресу"></label>
          <select id="ast-context" aria-label="Контекст"></select>
          <select id="ast-state" aria-label="Состояние"></select>
          <button id="ast-reset">Сбросить</button>
        </div>
        <table aria-label="Объекты PJSIP"><thead></thead><tbody></tbody></table>
        <p id="ast-empty" hidden></p>
        <footer>
          <span id="ast-count" aria-live="polite"></span>
          <button id="ast-prev" aria-label="Предыдущая страница"><?=icon('next')?></button>
          <button id="ast-next" aria-label="Следующая страница"><?=icon('next')?></button>
        </footer>
      </section>
    </div>
    <details class="ast-help">
      <summary><?=icon('config')?> Как читать данные Realtime <?=icon('next')?></summary>
      <dl>
        <dt>Endpoint → AOR → контакт</dt>
        <dd>Endpoint задаёт правила SIP и контекст входящих вызовов. AOR связывает его с адресами устройств. Нажмите на строку endpoint, чтобы увидеть настройки, адреса и связанные профили авторизации.</dd>
        <dt>Что означает регистрация</dt>
        <dd>На момент обновления у AOR есть контакт с неистёкшим сроком. Статический адрес задан в настройках AOR. Доступность узла по OPTIONS и активные звонки здесь не проверяются.</dd>
        <dt>Когда стоит проверить конфигурацию</dt>
        <dd>Если в Realtime нет указанного AOR или профиля авторизации, проверьте также pjsip.conf и порядок источников в sorcery.conf. У входящего транка может не быть AOR. Список контактов не включает регистрации из других хранилищ.</dd>
        <dt>Источник данных</dt>
        <dd>Схема Asterisk 22.7.0. Для доступа администратор добавляет логин в ASTERISK_READERS и задаёт ASTERISK_DB_* на сервере. Панель читает ps_endpoints, ps_aors, ps_auths и ps_contacts. Настройки подключения и доступа описаны в voip-cp/integrations/asterisk/README.md.</dd>
      </dl>
    </details>
  </div>
</main>
