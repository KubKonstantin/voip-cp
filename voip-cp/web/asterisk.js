'use strict';

(() => {
    const root = document.querySelector('.ast');
    const $ = selector => root.querySelector(selector);
    if (!$('#ast-list')) return;
    const cfg = JSON.parse(root.dataset.config);
    const {page, csrf} = cfg;
    const dialog = $('#ast-editor'), form = $('form'), body = $('#ast-body'), search = $('#ast-q');
    const save = $('button[type=submit]');
    let offset = 0, generation = 0, timer, busy = false, original, action, snapshot;
    const columns = {
        endpoints: ['id','_contact','context','aors','auth','allow'],
        aors: ['id','contact','max_contacts','qualify_frequency'],
        auths: ['id','username','auth_type','realm'],
        identify: ['id','endpoint','match'],
        registrations: ['id','server_uri','client_uri','outbound_auth'],
        contacts: ['endpoint','uri','expiration_time','reg_server']
    }[page];
    const states = {
        valid:'Регистрация', fixed:'Статический', expired:'Истёк',
        empty:'Нет контакта', none:'Без AOR', unknown:'Нет данных'
    };
    const fields = {
        _contact:['Контакт','Срок регистрации по AOR на момент обновления. Доступность по OPTIONS не проверяется.'],
        id: ['ID','Уникальное имя объекта. После создания ID изменить нельзя.'],
        callerid: ['Caller ID','Например, Отдел продаж <101>'],
        context: ['Контекст','Существующий раздел диалплана для входящих вызовов.'],
        transport: ['Транспорт','Имя транспорта из конфигурации, например transport-udp.'],
        aors: ['AOR','Один или несколько ID адресов через запятую.'],
        auth: ['Входящий Auth','Профиль для проверки пароля устройства.'],
        outbound_auth: ['Исходящий Auth','Профиль авторизации у провайдера.'],
        disallow: ['Запрет кодеков','all сбрасывает список перед применением разрешённых кодеков.'],
        allow: ['Кодеки','В порядке приоритета, например alaw,ulaw.'],
        direct_media: ['Прямой RTP','При «Да» аудио может идти в обход Asterisk.'],
        rtp_symmetric: ['Симметричный RTP','Возвращать медиа на адрес источника.'],
        force_rport: ['Force rport','Отправлять ответы на порт источника.'],
        rewrite_contact: ['Rewrite contact','Использовать адрес источника при работе за NAT.'],
        from_domain: ['Домен From','Домен исходящего запроса.'],
        from_user: ['Пользователь From','Имя в заголовке From исходящего запроса.'],
        contact: ['SIP-адрес','Для постоянного адреса, например sip:pbx.example.org:5060.'],
        max_contacts: ['Лимит контактов','Количество одновременно зарегистрированных устройств.'],
        qualify_frequency: ['Qualify, с','Интервал OPTIONS. 0 отключает проверку.'],
        remove_existing: ['Замена контакта','Удалять старый контакт при превышении лимита.'],
        default_expiration: ['Срок по умолчанию, с','Если устройство не указало время регистрации.'],
        username: ['Логин','Имя пользователя для SIP-аутентификации.'],
        password: ['Пароль SIP','Не менее 12 символов. Сохраните пароль в менеджере паролей.'],
        auth_type: ['Тип Auth','Для новых профилей используется userpass.'],
        realm: ['Realm','Область аутентификации SIP.'],
        match: ['IP или сеть','Адрес или CIDR оператора, например 192.0.2.10/32.'],
        endpoint: ['Endpoint','Связанное устройство или транк.'],
        server_uri: ['Сервер','Например, sip:pbx.example.org.'],
        client_uri: ['Клиент','Например, sip:101@pbx.example.org.'],
        contact_user: ['Contact user','Пользователь в адресе Contact.'],
        expiration: ['Срок, с','Запрашиваемый срок регистрации.'],
        retry_interval: ['Повтор, с','Интервал между попытками регистрации.'],
        max_retries: ['Число повторов','Максимум повторных попыток.'],
        line: ['Line','Передавать параметр line для привязки входящего вызова.'],
        uri: ['Адрес контакта'], expiration_time: ['Срок регистрации'], reg_server: ['Узел']
    };
    const queries = {
        endpoints:'ID, Caller ID, контекст, AOR или Auth', aors:'Поиск по ID адреса', auths:'ID, логин или Realm',
        identify:'ID, Endpoint или IP', registrations:'ID, Endpoint, Auth или Contact user', contacts:'ID, Endpoint или узел'
    };
    const node = (tag, text, cls) => {
        const e = document.createElement(tag);
        if (text != null) e.textContent = text;
        if (cls) e.className = cls;
        return e;
    };
    const date = seconds => new Date(seconds*1000).toLocaleString('ru-RU');
    const header = node('tr');
    for (const key of columns) {
        const th = node('th', key === 'id' ? cfg.title : fields[key][0]);
        th.title = fields[key][1] || key;
        header.append(th);
    }
    header.append(node('th','Действия'));
    $('thead').append(header);
    search.placeholder = queries[page];
    search.value = new URLSearchParams(location.search).get('q') || '';

    async function api(params, payload) {
        const opts = {cache:'no-store', signal:AbortSignal.timeout(25000)};
        if (payload) Object.assign(opts, {
            method:'POST', headers:{'Content-Type':'application/json','X-Ast-CSRF':csrf},
            body:JSON.stringify(payload)
        });
        const res = await fetch('asterisk.php?' + new URLSearchParams(params), opts);
        const data = await res.json().catch(()=>null);
        if (!res.ok || !data) throw new Error(data?.error || 'Ответ сервера HTTP ' + res.status);
        return data;
    }

    function button(label, fn, cls) {
        const b = node('button',label,cls);
        b.type = 'button';
        b.onclick = fn;
        return b;
    }

    function display(row, key) {
        if (key === '_contact') return states[row._contact] || states.unknown;
        if (row._hidden.includes(key)) return 'Значение скрыто';
        if (key === 'expiration_time') {
            if (!(row[key] > 0)) return 'Не задан';
            return (+row[key] > snapshot ? 'До ' : 'Истёк ') + date(row[key]);
        }
        return row[key] == null || row[key] === '' ? '—' : row[key];
    }

    function makeRow(row) {
        const tr = node('tr');
        for (const key of columns) {
            const td = node('td');
            const value = display(row,key);
            td.dataset.label = key === 'id' ? cfg.title : fields[key][0];
            if (key === 'id') {
                const b = button(value,()=>open('view',row),'ast-id');
                if (row.callerid) b.append(node('small',row.callerid));
                td.append(b);
            } else if (key === '_contact') {
                const state = node('span',value,'ast-state ast-' + (row._contact || 'unknown'));
                state.title = fields._contact[1];
                td.append(state);
            } else if (cfg.links[key] && row[key]) {
                for (const id of row[key].split(',')) {
                    const link = node('a',id.trim(),'ast-chip');
                    link.href = 'main.php?' + new URLSearchParams({product:'asterisk',section:cfg.links[key],q:id.trim()});
                    link.title = 'Перейти к ' + id;
                    td.append(link);
                }
            } else if (key === 'allow' && row[key]) {
                for (const codec of row[key].split(',')) td.append(node('span',codec,'ast-codec'));
            } else {
                td.textContent = value;
                if (key === 'expiration_time' && row[key]>0) td.className = +row[key]>snapshot ? 'ast-ok' : 'ast-expired';
            }
            tr.append(td);
        }
        const td = node('td'), controls = node('div',null,'ast-row-actions');
        const editable = csrf && (page !== 'auths' || row.auth_type === 'userpass');
        controls.append(button(editable ? 'Изменить' : 'Открыть',()=>open(editable?'update':'view',row)));
        if (csrf) {
            const remove = button('',()=>open('delete',row),'ast-trash');
            remove.title = 'Удалить ' + row.id;
            remove.setAttribute('aria-label',remove.title);
            remove.append($('#ast-trash-icon').content.cloneNode(true));
            controls.append(remove);
        }
        td.append(controls);
        tr.append(td);
        return tr;
    }

    async function load(message = '') {
        const call = ++generation;
        const notice = $('#ast-status'), empty = $('#ast-empty');
        notice.hidden = true;
        $('#ast-list').setAttribute('aria-busy','true');
        $('#ast-prev').disabled = $('#ast-next').disabled = $('#ast-reload').disabled = true;
        $('tbody').replaceChildren();
        empty.hidden = false;
        empty.textContent = 'Загрузка…';
        $('#ast-count').textContent = $('#ast-time').textContent = '';
        try {
            const data = await api({section:page,q:search.value,offset});
            if (call !== generation) return;
            if (offset && !data.rows.length) { offset = 0; return load(message); }
            snapshot = data.time;
            $('tbody').replaceChildren(...data.rows.map(makeRow));
            empty.hidden = !!data.rows.length;
            empty.textContent = search.value ? 'Ничего не найдено. Измените запрос.' : 'В этом разделе пока нет записей.';
            $('#ast-count').textContent = data.rows.length ? 'Записи ' + (offset+1) + '–' + (offset+data.rows.length) : '0 записей';
            $('#ast-time').textContent = 'Обновлено ' + date(snapshot);
            $('#ast-prev').disabled = !offset;
            $('#ast-next').disabled = !data.more;
            notice.textContent = message;
            notice.hidden = !message;
        } catch (e) {
            if (call !== generation) return;
            empty.textContent = (message ? message + ' ' : '') + 'Не удалось загрузить список. ' + e.message;
        } finally {
            if (call === generation) {
                $('#ast-list').setAttribute('aria-busy','false');
                $('#ast-reload').disabled = false;
            }
        }
    }

    function field(container, key, initial, required, readOnly) {
        const [title,tip] = fields[key];
        const wrap = node('div',null,'ast-field');
        const label = node('label', (action === 'subscriber' && key === 'id' ? 'Номер / логин SIP' : title) + (required?' *':''));
        const control = node(cfg.bool.includes(key) ? 'select' : 'input');
        label.htmlFor = control.id = 'ast-field-' + key;
        control.name = key;
        control.required = required;
        control.disabled = readOnly;
        if (cfg.bool.includes(key)) {
            const choices = {'':'По умолчанию',yes:'Да',no:'Нет'};
            if (initial && !Object.hasOwn(choices,initial)) choices[initial] = initial;
            for (const [v,text] of Object.entries(choices)) control.add(new Option(text,v));
        } else {
            control.maxLength = cfg.lengths[key] || 40;
            if (action === 'subscriber' && key === 'id') control.maxLength = 40;
            if (cfg.numbers.includes(key)) {
                control.type = 'number';
                control.min = action === 'subscriber' ? 1 : 0;
            }
        }
        control.value = initial ?? '';
        wrap.append(label,control);
        let hint = tip;
        if (key === 'password') {
            control.type = 'password';
            control.autocomplete = 'new-password';
            control.minLength = 12;
            const reveal = button('Показать',()=>{
                control.type = control.type === 'password' ? 'text' : 'password';
                reveal.textContent = control.type === 'text' ? 'Скрыть' : 'Показать';
            });
            const line = node('div',null,'ast-password');
            line.append(control,reveal);
            wrap.append(line);
            if (action === 'update') hint = 'Оставьте пустым, чтобы сохранить текущий пароль.';
        }
        if (original?._hidden.includes(key)) hint = 'Текущее значение скрыто. Оставьте пустым для сохранения.';
        if (hint) {
            const help = node('small',hint);
            control.setAttribute('aria-describedby',help.id = control.id + '-hint');
            wrap.append(help);
        }
        const target = cfg.links[key] || (key === 'outbound_auth' ? 'auths' : null);
        if (target && !readOnly) {
            const list = node('datalist');
            list.id = control.id + '-list';
            control.setAttribute('list',list.id);
            wrap.append(list);
            let delay;
            const suggest = ()=>{
                clearTimeout(delay);
                delay = setTimeout(async()=>{
                    const q = control.value;
                    try {
                        const result = await api({section:target,q});
                        if (control.value === q) list.replaceChildren(...result.rows.map(r=>new Option(r.id,r.id)));
                    } catch { list.replaceChildren(); }
                },250);
            };
            control.onfocus = control.oninput = suggest;
        }
        container.append(wrap);
    }

    function open(mode, row = null) {
        original = row;
        action = mode;
        const title = {create:'Создать · '+cfg.title, subscriber:'Новый абонент', trunk:'Новый IP-транк',
            update:'Изменить · '+row?.id, view:cfg.title+' · '+row?.id, delete:'Удалить · '+row?.id};
        $('#ast-title').textContent = title[mode];
        $('#ast-error').hidden = true;
        $('#ast-cancel').textContent = mode === 'view' ? 'Закрыть' : 'Отмена';
        save.hidden = mode === 'view';
        save.textContent = mode === 'delete' ? 'Удалить' : mode === 'update' ? 'Сохранить' : 'Создать';
        save.classList.toggle('danger',mode === 'delete');
        body.replaceChildren();
        if (mode === 'delete') {
            body.append(node('p','Будет удалена только запись ' + cfg.title + ' с ID «' + row.id + '». Связанные объекты останутся в базе. Отменить удаление из панели нельзя.'));
            const label = node('label','Для подтверждения введите ID');
            const confirm = node('input');
            confirm.name = 'confirm';
            confirm.required = true;
            label.append(confirm);
            body.append(label);
        } else if (mode === 'view') {
            const dl = node('dl');
            for (const key of page === 'endpoints' ? ['_contact',...cfg.fields] : cfg.fields) {
                dl.append(node('dt',fields[key][0]),node('dd',display(row,key)));
            }
            body.append(dl);
        } else {
            let keys = [...cfg.fields];
            let needed = ['id', ...cfg.required];
            let defaults = {disallow:'all',allow:'alaw,ulaw',direct_media:'no',auth_type:'userpass',
                max_contacts:'1',expiration:'3600',retry_interval:'60'};
            if (mode === 'subscriber') {
                keys = ['id','password','context','callerid','allow','max_contacts','transport'];
                needed = ['id','password','context','allow','max_contacts'];
                body.append(node('p','Один номер свяжет Endpoint, AOR и Auth. Включатся параметры NAT и замена старого контакта. Маршрут вызова задаётся в диалплане.','ast-guide'));
            } else if (mode === 'trunk') {
                keys = ['id','context','contact','match','allow','qualify_frequency','transport','outbound_auth'];
                needed = ['id','context','contact','match','allow'];
                defaults.qualify_frequency = '60';
                body.append(node('p','Создаст Endpoint, постоянный AOR и привязку Identify. Укажите адреса доверенного оператора и отдельный входящий контекст.','ast-guide'));
            } else if (page === 'auths') {
                keys.push('password');
                if (!row) needed.push('password');
            }
            const grid = node('div',null,'ast-grid');
            for (const key of keys) {
                field(grid,key,row ? row[key] : defaults[key],needed.includes(key), key === 'auth_type' || (row && key === 'id'));
            }
            body.append(grid);
        }
        dialog.showModal();
        body.scrollTop = 0;
        body.querySelector('input:enabled')?.focus({preventScroll:true});
    }

    form.onsubmit = async event=>{
        event.preventDefault();
        if (busy || action === 'view') return;
        const values = Object.fromEntries(new FormData(form));
        const id = original?.id ?? values.id.trim();
        const payload = {action,id,version:original?._version};
        delete values.id;
        if (action === 'delete') payload.confirm = values.confirm;
        else {
            if (original) {
                for (const key of Object.keys(values)) {
                    if (values[key] === String(original[key] ?? '')) delete values[key];
                }
            }
            payload.values = values;
        }
        busy = true;
        save.disabled = true;
        $('#ast-error').hidden = true;
        try {
            const result = await api({section:page},payload);
            if (!result.saved) throw new Error('Сохранение не подтверждено.');
            const savedAction = action;
            dialog.close();
            clearTimeout(timer);
            if (!original) { offset = 0; search.value = id; }
            load((savedAction === 'delete' ? 'Удалено · ' : 'Сохранено · ') + id);
        } catch (e) {
            $('#ast-error').textContent = e.name === 'TimeoutError' ? 'Время ожидания истекло. Проверьте запись перед повтором.' : e.message;
            $('#ast-error').hidden = false;
        } finally {
            busy = false;
            save.disabled = false;
        }
    };
    dialog.oncancel = event=>{ if (busy) event.preventDefault(); };
    dialog.onclose = ()=>body.replaceChildren();
    $('#ast-cancel').onclick = $('#ast-close').onclick = ()=>{ if (!busy) dialog.close(); };
    for (const b of root.querySelectorAll('[data-new]')) b.onclick = ()=>open(b.dataset.new);
    search.oninput = ()=>{
        clearTimeout(timer);
        offset = 0;
        timer = setTimeout(()=>load(),250);
    };
    $('#ast-reload').onclick = ()=>load();
    $('#ast-prev').onclick = ()=>{offset = Math.max(0,offset-25); load();};
    $('#ast-next').onclick = ()=>{offset += 25; load();};
    load();
})();
