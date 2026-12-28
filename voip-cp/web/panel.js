'use strict';
const one = selector => document.querySelector(selector);
const layout = one('.layout');
const rail = one('#sidebar');
const toggle = one('#toggleNav');
const narrow = matchMedia('(max-width: 860px)');

function setNav(visible) {
    layout.classList.toggle('drawer', narrow.matches && visible);
    layout.classList.toggle('compact', !narrow.matches && !visible);
    toggle.setAttribute('aria-expanded', String(visible));
    rail.inert = !visible;
    one('.workspace').inert = narrow.matches && visible;
    if (narrow.matches && visible) one('#closeNav').focus();
}
toggle.onclick = () => setNav(rail.inert);
function closeNav() {
    setNav(false);
    toggle.focus();
}
one('#closeNav').onclick = one('.scrim').onclick = closeNav;
narrow.addEventListener('change', () => setNav(!narrow.matches));
setNav(!narrow.matches);
one('.sublink[aria-current]')?.scrollIntoView({block: 'nearest'});

function expandTool() {
    const active = layout.classList.toggle('expanded');
    const button = one('#expand');
    button.setAttribute('aria-pressed', String(active));
    button.title = active ? 'Свернуть инструмент' : 'Развернуть инструмент';
    button.setAttribute('aria-label', button.title);
}
if (one('#expand')) {
    one('#expand').onclick = expandTool;
    one('iframe').addEventListener('load', event => {
        const toolDoc = event.target.contentDocument;
        toolDoc?.addEventListener('keydown', event => {
            if (event.key === 'Escape' && layout.classList.contains('expanded')) expandTool();
        });
    });
}

const search = one('#find');
document.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
        if (layout.classList.contains('drawer')) closeNav();
        if (layout.classList.contains('expanded')) expandTool();
    }
    if (search && event.key === '/' && !event.ctrlKey && !event.altKey && !event.metaKey &&
        event.target !== search && !layout.classList.contains('drawer')) {
        event.preventDefault();
        search.focus();
    }
});

if (search) {
    const rows = new Map(Array.from(document.querySelectorAll('.row'), row => [row.dataset.id, row]));
    const group = one('#filter');
    const key = 'voip.quick.' + document.body.dataset.profile;
    const defaults = ['cdrviewer', 'dialog', 'siptrace', 'drouting', ...rows.keys()];
    let quick = [...new Set(defaults)].filter(id => rows.has(id)).slice(0, 4);
    try {
        const saved = JSON.parse(localStorage.getItem(key));
        if (Array.isArray(saved)) quick = saved.filter(id => rows.has(id));
    } catch { /* The catalog also works without storage. */ }

    function showShortcuts() {
        const cards = one('.cards');
        cards.replaceChildren();
        for (const id of quick) {
            const card = rows.get(id).querySelector('a').cloneNode(true);
            card.className = 'card';
            card.append(one('#jump').content.cloneNode(true));
            cards.append(card);
        }
        one('#quick').hidden = !quick.length;
        for (const [id, row] of rows) {
            const star = row.querySelector('button');
            star.setAttribute('aria-pressed', String(quick.includes(id)));
            star.title = quick.includes(id) ? 'Убрать из быстрого доступа' : 'Добавить в быстрый доступ';
        }
    }
    for (const [id, row] of rows) {
        row.querySelector('button').onclick = () => {
            if (quick.includes(id)) quick = quick.filter(value => value !== id);
            else quick.push(id);
            try { localStorage.setItem(key, JSON.stringify(quick)); } catch {}
            const y = row.getBoundingClientRect().top;
            showShortcuts();
            one('.scroll').scrollTop += row.getBoundingClientRect().top - y;
        };
    }
    function filterRows() {
        const query = search.value.toLowerCase().trim();
        let count = 0;
        for (const [id, row] of rows) {
            const match = (id + ' ' + row.textContent).toLowerCase().includes(query);
            row.hidden = !match || (group.value !== '' && row.dataset.group !== group.value);
            if (!row.hidden) count++;
        }
        one('#count').textContent = count;
        one('#noMatch').hidden = count !== 0;
    }
    search.oninput = group.onchange = filterRows;
    one('#reset').onclick = () => {
        search.value = group.value = '';
        filterRows();
        search.focus();
    };
    showShortcuts();
    filterRows();
}
