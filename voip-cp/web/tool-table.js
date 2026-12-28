// Adapt only the results lists, leaving edit forms and their controls untouched.
(() => {
    const table = document.querySelector('table.ttable');
    const search = document.querySelector('form[action$="?action=search"]');
    if (!search || !table?.rows[0]?.querySelector('.listTitle')) return;

    const tool = search.getAttribute('action').split('.')[0];
    const cdr = tool === 'cdrviewer';
    const [header, ...rows] = table.rows;
    const actions = cdr ? 1 : 3;
    const count = header.cells.length - actions;
    if (count < 1) return;

    const make = (tag, text) => {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        return node;
    };
    const layout = search.closest('table');
    layout.classList.add('result-layout');
    table.classList.add('result-list');
    search.classList.add('result-filters');
    if (cdr) search.classList.add('cdr-filters');

    // Keep Rules' second row (the schedule) paired with its record.
    const records = [];
    const spanning = [];
    for (const row of rows) {
        if (row.cells.length === 1) {
            if (records.at(-1)?.schedule !== row) spanning.push(row.cells[0]);
            continue;
        }
        if (row.cells.length !== count + actions) continue;
        const cells = Array.from(row.cells);
        const schedule = cells[0].rowSpan === 2 ? row.nextElementSibling : null;
        const toggle = make('button', '›');
        toggle.type = 'button';
        toggle.className = 'row-toggle';
        toggle.setAttribute('aria-label', 'Дополнительные поля строки ' + (records.length + 1));
        toggle.setAttribute('aria-expanded', 'false');
        const slot = row.insertCell(0);
        slot.rowSpan = cells[0].rowSpan;
        slot.append(toggle);
        const record = {row, cells, slot, toggle, schedule};
        records.push(record);
        toggle.onclick = () => record.details ? close(record) : open(record);
        cells.slice(count).forEach((cell, i) => {
            const link = cell.querySelector('a');
            if (link) link.title = link.ariaLabel = header.cells[count + i].textContent.trim();
        });
    }

    const order = cdr
        ? ['time','starttime','start','caller','src','from','callee','dst','to','duration','sipcode','sipreason','method','callid','setuptime']
        : ['gwid','carrierid','username','id','address','prefix','gwlist','domain','dbstate','memorystate','groupid','priority','description','type','socket','probemode','priprefix','strip'];
    const widths = {id:54, gwid:138, address:180, type:74, strip:58, dbstate:78, memorystate:82,
        priprefix:74, probemode:88, description:150, socket:130, groupid:78, priority:76, prefix:94,
        gwlist:178, time:152, method:78, callid:230, sipcode:72, sipreason:126, duration:86, setuptime:78};
    const titles = Array.from(header.cells);
    const fields = titles.slice(0, count).map((th, i) => {
        const name = th.textContent.trim() || 'Attributes';
        const key = (th.dataset.field || name).toLowerCase().replace(/[^a-z0-9]/g, '');
        const rank = order.indexOf(key);
        return {th, i, name, key, size: widths[key] || 138, rank: rank < 0 ? 100 + i : rank};
    });
    const lead = header.insertBefore(make('th'), header.firstChild);
    lead.setAttribute('aria-label', 'Дополнительные поля');

    // Move the existing nodes, so trace links, icons and handlers stay functional.
    function open(record) {
        const details = make('tr');
        details.className = 'record-details';
        const cell = details.insertCell();
        cell.colSpan = visibleCount;
        const grid = make('dl');
        for (const field of fields) {
            if (!field.th.hidden) continue;
            const item = make('div');
            const value = make('dd');
            value.dataset.column = field.i;
            value.append(...record.cells[field.i].childNodes);
            item.append(make('dt', field.name), value);
            grid.append(item);
        }
        cell.append(grid);
        (record.schedule || record.row).after(details);
        record.toggle.setAttribute('aria-expanded', 'true');
        record.details = details;
    }

    function close(record) {
        for (const value of record.details.querySelectorAll('dd[data-column]')) {
            record.cells[value.dataset.column].append(...value.childNodes);
        }
        record.details.remove();
        record.details = null;
        record.toggle.setAttribute('aria-expanded', 'false');
    }

    const bar = make('div');
    bar.className = 'result-bar';
    const add = layout.querySelector('form[action$="?action=add"]');
    if (add) bar.append(add);
    const picker = make('details');
    const summary = make('summary');
    const options = make('div');
    const reset = make('button', 'Автоподбор');
    reset.type = 'button';
    options.append(reset, make('p', 'Если места мало, выбранное поле заменит одно из видимых. Остальные доступны по стрелке в строке.'));
    picker.append(summary, options);
    bar.append(picker);
    table.before(bar);
    document.addEventListener('click', event => {
        if (!picker.contains(event.target)) picker.open = false;
    });
    picker.onkeydown = event => {
        if (event.key === 'Escape') { picker.open = false; summary.focus(); }
    };

    // Store only column positions for this schema, never call or routing data.
    const storageKey = 'voip.columns.v1.' + tool + '.' + fields.map(f => f.key).join('.');
    let selected = null;
    try {
        const saved = JSON.parse(localStorage.getItem(storageKey));
        if (Array.isArray(saved) && saved.length && saved.every(i => Number.isInteger(i) && fields[i])) {
            selected = [...new Set(saved)];
        }
    } catch { /* Storage is optional. */ }

    function save(indices) {
        selected = indices;
        try {
            if (indices) localStorage.setItem(storageKey, JSON.stringify(indices));
            else localStorage.removeItem(storageKey);
        } catch { /* Changes remain available on this page. */ }
        fit();
    }
    reset.onclick = () => save(null);
    for (const f of fields) {
        const label = make('label');
        const box = make('input');
        box.type = 'checkbox';
        box.onchange = () => {
            const list = selected || priority.filter(item => !item.th.hidden).map(item => item.i);
            const next = list.filter(i => i !== f.i);
            if (box.checked) next.unshift(f.i);
            save(next);
        };
        label.append(box, f.name);
        options.append(label);
        f.box = box;
    }

    const priority = [...fields].sort((a,b) => a.rank - b.rank);
    let visibleCount;
    function fit() {
        const width = bar.clientWidth;
        const actionWidth = width < 550 ? 36 : 58;
        const candidates = selected ? selected.map(i => fields[i]) : priority;
        const visible = new Set();
        // Keep rule IDs with a second column for the schedule's colspan.
        if (tool === 'rules') {
            visible.add(fields[0]);
            visible.add(candidates.find(f => f.i !== 0) || fields[2]);
        }
        const total = list => Array.from(list).reduce((n, f) => n + f.size, 0);
        const available = width - actions * actionWidth - 4;
        const budget = available - (candidates.length === count && total(fields) <= available ? 0 : 38);
        for (const field of candidates) {
            if (!visible.size || total(visible) + field.size <= budget) visible.add(field);
        }
        const more = visible.size < count;
        visibleCount = visible.size + actions + Number(more);
        lead.hidden = !more;
        lead.style.width = '38px';
        titles.slice(count).forEach(th => { th.style.width = actionWidth + 'px'; });
        const scale = (available - (more ? 38 : 0)) / total(visible);
        for (const field of fields) {
            field.th.hidden = !visible.has(field);
            field.th.style.width = Math.max(1, Math.floor(field.size * scale)) + 'px';
            field.box.checked = !field.th.hidden;
            field.box.disabled = (visible.size === 1 && field.box.checked) || (tool === 'rules' && field.i === 0);
        }
        summary.textContent = 'Столбцы · ' + visible.size + ' из ' + count;
        for (const cell of spanning) cell.colSpan = visibleCount;
        for (const record of records) {
            const expanded = !!record.details;
            if (expanded) close(record);
            record.slot.hidden = !more;
            for (const f of fields) record.cells[f.i].hidden = f.th.hidden;
            if (record.schedule) record.schedule.cells[0].colSpan = visible.size - 1;
            if (expanded && more) open(record);
        }
    }
    fit();
    let lastWidth = bar.clientWidth;
    new ResizeObserver(() => {
        if (bar.clientWidth === lastWidth) return;
        lastWidth = bar.clientWidth;
        fit();
    }).observe(bar);
})();
