'use strict';

(() => {
    const $ = selector => document.querySelector('.ast ' + selector);
    const search = $('#ast-search'), state = $('#ast-state'), context = $('#ast-context');
    const pageSize = 15;
    const labels = {
        valid: 'Есть регистрация', fixed: 'Статический адрес',
        expired: 'Срок истёк', empty: 'Нет контакта', unknown: 'Срок неизвестен'
    };
    const headings = {
        endpoints: ['Endpoint', 'Контекст', 'AOR', 'Состояние', ''],
        aors: ['AOR', 'Endpoints', 'Лимит', 'Qualify', 'Состояние'],
        auths: ['Профиль Auth', 'Тип', 'Входящие', 'Исходящие'],
        issues: ['Endpoint', 'Контекст', 'Что проверить', ''],
        contacts: ['AOR', 'Адрес', 'Сервер', 'Состояние', 'Истекает']
    };
    const compare = new Intl.Collator('ru', {numeric: true});
    let view = 'endpoints', page = 0, rows, data;
    const node = (tag, text, cls) => {
        const el = document.createElement(tag);
        if (text != null) el.textContent = text;
        if (cls) el.className = cls;
        return el;
    };
    const date = t => new Date(t * 1000).toLocaleString('ru-RU');
    const badge = key => node('span', labels[key], 'ast-badge ast-' + key);
    const display = value => value == null || value === '' ? '—' : value;
    const byId = (a, b) => compare.compare(a.id, b.id);

    const qualify = seconds => seconds == null ? '—' : +seconds ? seconds + ' с' : 'выключен';
    const contactState = linked => ['valid','fixed','expired','unknown']
        .find(s => linked.some(c => c.status === s)) || 'empty';

    function index(snapshot) {
        const contacts = [], byAor = new Map();
        function add(c, status) {
            const row = {...c, status};
            contacts.push(row);
            if (!byAor.has(c.aor)) byAor.set(c.aor, []);
            byAor.get(c.aor).push(row);
        }
        for (const [aor, config] of Object.entries(snapshot.aors)) {
            for (const host of config.static) add({aor, host}, 'fixed');
        }
        for (const c of snapshot.contacts) {
            add(c, c.expires > snapshot.time ? 'valid' : c.expires > 0 ? 'expired' : 'unknown');
        }
        contacts.sort((a,b) => compare.compare(a.aor, b.aor));
        const aors = new Map(Object.entries(snapshot.aors).map(([id, a]) => {
            const linked = byAor.get(id) || [];
            return [id, {id, ...a, linked, status: contactState(linked), endpoints: []}];
        }));
        const auths = new Map(Object.entries(snapshot.auths).map(([id, type]) =>
            [id, {id, type, inbound: [], outbound: []}]));
        const endpoints = snapshot.endpoints.sort(byId).map(e => {
            const notes = [];
            const linked = e.aors.flatMap(id => byAor.get(id) || []);
            const status = contactState(linked);
            for (const id of e.auth) auths.get(id)?.inbound.push(e.id);
            for (const id of e.outbound_auth) auths.get(id)?.outbound.push(e.id);
            for (const id of e.aors) {
                if (aors.has(id)) aors.get(id).endpoints.push(e.id);
                else notes.push('Нет AOR в БД · ' + id);
            }
            for (const id of new Set([...e.auth, ...e.outbound_auth])) {
                if (!auths.has(id)) notes.push('Нет профиля Auth в БД · ' + id);
            }
            if (status === 'expired') notes.push('Истекли регистрации');
            if (status === 'unknown') notes.push('Не определён срок регистрации');
            return {...e, status, linked, notes};
        });
        return {
            endpoints, contacts, issues: endpoints.filter(e => e.notes.length),
            aors: [...aors.values()].sort(byId), auths: [...auths.values()].sort(byId)
        };
    }

    function summary() {
        const counts = new Map(), contexts = new Map();
        const total = rows.endpoints.length;
        for (const e of rows.endpoints) {
            counts.set(e.status, (counts.get(e.status) || 0) + 1);
            const key = e.context || '';
            contexts.set(key, (contexts.get(key) || 0) + 1);
        }
        $('#ast-total').textContent = total;
        $('#ast-legend').replaceChildren();
        const segments = [];
        let start = 0;
        for (const [key, title] of Object.entries(labels)) {
            const count = counts.get(key) || 0;
            if (!count && key === 'unknown') continue;
            const button = node('button', null, 'ast-' + key);
            button.append(node('span', title), node('b', count));
            button.disabled = !count;
            button.onclick = () => select('endpoints', key);
            $('#ast-legend').append(button);
            const end = start + count / (total || 1) * 100;
            segments.push('var(--' + key + ') ' + start + '% ' + end + '%');
            start = end;
        }
        $('.ast-ring').style.background = total ? 'conic-gradient(' + segments.join(',') + ')' : 'var(--line)';
        const ordered = [...contexts].sort((a,b) => b[1] - a[1]);
        const chart = $('#ast-contexts');
        chart.replaceChildren();
        if (!total) chart.textContent = 'В базе нет endpoint';
        for (const [key, count] of ordered.slice(0,4)) {
            const button = node('button');
            const bar = node('i');
            bar.style.width = count / total * 100 + '%';
            button.title = key || 'Без контекста';
            button.append(node('span', key || 'Без контекста'), node('b', count), bar);
            button.onclick = () => select('endpoints', '', '=' + key);
            chart.append(button);
        }
        const previous = context.value;
        context.replaceChildren(new Option('Все контексты', ''));
        for (const [key] of ordered) context.add(new Option(key || 'Без контекста', '=' + key));
        context.value = previous;
        if (context.selectedIndex < 0) context.selectedIndex = 0;
        for (const b of document.querySelectorAll('.ast [data-view]')) {
            b.querySelector('span').textContent = rows[b.dataset.view].length;
        }
    }

    function detail(e) {
        const box = node('div', null, 'ast-detail');
        const auth = items => items.map(id => id + ' · ' +
            (Object.hasOwn(data.auths, id) ? data.auths[id] || 'по умолчанию' : 'нет в БД')).join(', ');
        function field(label, value) {
            const item = node('div');
            item.append(node('small', label), node('span', display(value)));
            box.append(item);
        }
        field('Транспорт', e.transport);
        field('Кодеки', e.allow);
        field('Прямой медиапоток', e.direct_media);
        field('Входящая авторизация', auth(e.auth));
        field('Исходящая авторизация', auth(e.outbound_auth));
        for (const id of e.aors) {
            if (!Object.hasOwn(data.aors, id)) continue;
            const a = data.aors[id];
            field('AOR · ' + id, 'Лимит контактов ' + display(a.max) + ' · Qualify ' +
                qualify(a.qualify));
        }
        for (const c of e.linked) {
            field(c.aor + ' · ' + labels[c.status], c.host + (c.expires > 0 ? ' · до ' + date(c.expires) : ''));
        }
        if (e.notes.length) field('Проверить', e.notes.join(' / '));
        return box;
    }

    function render() {
        const term = search.value.trim().toLowerCase();
        const filtered = rows[view].filter(r => {
            if (state.value && r.status !== state.value) return false;
            if (!context.hidden && context.value && '=' + (r.context || '') !== context.value) return false;
            if (!term) return true;
            const matches = v => v?.toLowerCase().includes(term);
            if (view === 'contacts') return [r.aor, r.host, r.server, r.endpoint].some(matches);
            if (view === 'auths') return [r.id, r.type, ...r.inbound, ...r.outbound].some(matches);
            if (r.linked.some(c => matches(c.host))) return true;
            if (view === 'aors') return [r.id, ...r.endpoints].some(matches);
            return [r.id, r.context, ...r.aors, ...r.auth, ...r.outbound_auth].some(matches);
        });
        const n = filtered.length;
        page = Math.max(0, Math.min(page, Math.ceil(n / pageSize) - 1));
        const start = page * pageSize;
        const body = $('tbody'), header = node('tr');
        for (const label of headings[view]) header.append(node('th', label));
        $('thead').replaceChildren(header);
        body.replaceChildren();
        for (const r of filtered.slice(start, start + pageSize)) {
            const tr = node('tr');
            body.append(tr);
            function cell(value) {
                const td = node('td');
                td.dataset.label = headings[view][tr.cells.length];
                td.append(value instanceof Node ? value : String(display(value)));
                tr.append(td);
            }
            if (view === 'auths') {
                cell(r.id); cell(r.type); cell(r.inbound.join(', ')); cell(r.outbound.join(', '));
                continue;
            }
            if (view === 'aors') {
                cell(r.id); cell(r.endpoints.join(', ')); cell(r.max); cell(qualify(r.qualify)); cell(badge(r.status));
                continue;
            }
            if (view === 'contacts') {
                cell(r.aor); cell(r.host); cell(r.server); cell(badge(r.status));
                cell(r.expires > 0 ? date(r.expires) : null);
                continue;
            }
            const expand = node('button', r.id);
            expand.title = 'Настройки и контакты · ' + r.id;
            expand.setAttribute('aria-expanded', 'false');
            cell(expand); cell(r.context);
            if (view === 'issues') cell(r.notes.join(' / '));
            else { cell(r.aors.join(', ')); cell(badge(r.status)); }
            cell(node('span', '›', 'ast-chevron'));
            tr.className = 'ast-toggle';
            tr.onclick = () => {
                const open = tr.classList.toggle('open');
                expand.setAttribute('aria-expanded', String(open));
                if (!open) return tr.nextElementSibling.remove();
                const extra = node('tr'), td = node('td');
                td.colSpan = tr.cells.length;
                td.append(detail(r));
                extra.append(td);
                tr.after(extra);
            };
        }
        $('#ast-count').textContent = n ? (start+1) + '–' + Math.min(n, start+pageSize) + ' из ' + n : '0 записей';
        $('#ast-prev').disabled = page === 0;
        $('#ast-next').disabled = start + pageSize >= n;
        $('#ast-empty').hidden = n > 0;
        $('#ast-empty').textContent = rows[view].length ? 'Ничего не найдено. Измените условия поиска.' :
            view === 'issues' ? 'Проблем со связями и сроками не найдено.' : 'В Realtime пока нет записей.';
        $('#ast-reset').disabled = !search.value && !context.value && !state.value;
    }

    function select(next, status = '', group = '') {
        view = next;
        page = 0;
        search.value = '';
        context.hidden = !['endpoints','issues'].includes(view);
        state.hidden = view === 'auths';
        search.placeholder = view === 'auths' ? 'Профиль, тип или endpoint' : 'Поиск по ID, AOR, адресу';
        context.value = group;
        state.replaceChildren(new Option('Все состояния', ''));
        for (const [key, title] of Object.entries(labels)) {
            if (view !== 'contacts' || key !== 'empty') state.add(new Option(title, key));
        }
        state.value = status;
        for (const b of document.querySelectorAll('.ast [data-view]')) {
            b.setAttribute('aria-pressed', String(b.dataset.view === view));
        }
        render();
    }

    async function update() {
        const refresh = $('#ast-refresh'), notice = $('#ast-notice');
        refresh.disabled = true;
        try {
            const response = await fetch('asterisk.php', {cache:'no-store', signal: AbortSignal.timeout(20000)});
            const result = await response.json().catch(() => null);
            if (response.ok && !result) throw new Error('Empty response');
            if (!response.ok) {
                notice.hidden = false;
                notice.textContent = result?.error || 'Ошибка чтения данных · HTTP ' + response.status;
                $('#ast-data').hidden = true;
                $('#ast-time').textContent = '';
                rows = data = null;
                $('tbody').replaceChildren();
                $('#ast-contexts').replaceChildren();
                context.replaceChildren();
                search.value = '';
                return;
            }
            const first = !data;
            rows = index(result);
            data = result;
            summary();
            if (first) select('endpoints');
            else render();
            notice.hidden = true;
            $('#ast-data').hidden = false;
            $('#ast-time').textContent = 'Снимок · ' + date(data.time);
        } catch {
            notice.hidden = false;
            notice.textContent = 'Не удалось обновить данные. ' + (data ? 'Показан предыдущий снимок.' : 'Повторите запрос.');
        } finally {
            refresh.disabled = false;
        }
    }

    for (const b of document.querySelectorAll('.ast [data-view]')) b.onclick = () => select(b.dataset.view);
    for (const el of [search, context, state]) el.oninput = () => { page = 0; render(); };
    $('#ast-reset').onclick = () => select(view);
    $('#ast-prev').onclick = () => { page--; render(); };
    $('#ast-next').onclick = () => { page++; render(); };
    $('#ast-refresh').onclick = update;
    update();
})();
