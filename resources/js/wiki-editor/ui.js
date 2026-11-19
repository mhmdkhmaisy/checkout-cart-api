// Small DOM helpers for the visual editor's own UI (toolbar, menus, popovers).

/** h('button.wk-vbtn', {title: 'Bold', onclick}, [children]) */
export function h(spec, attrs = {}, children = []) {
    const [tag, ...classes] = spec.split('.');
    const el = document.createElement(tag || 'div');
    if (classes.length) el.className = classes.join(' ');
    for (const [k, v] of Object.entries(attrs || {})) {
        if (v === null || v === undefined || v === false) continue;
        if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2), v);
        else if (k === 'text') el.textContent = v;
        else if (k === 'html') el.innerHTML = v;
        else if (k === 'dataset') Object.assign(el.dataset, v);
        else if (v === true) el.setAttribute(k, '');
        else el.setAttribute(k, v);
    }
    for (const c of [].concat(children)) {
        if (c === null || c === undefined || c === false) continue;
        el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
    }
    return el;
}

export const icon = (name) => h('i.fas.fa-' + name, { 'aria-hidden': 'true' });

/**
 * Places a floating element (absolutely positioned inside `host`) under or above a screen rectangle, kept inside
 * the host's width and flipped above when there is no room below the viewport.
 */
export function place(el, host, rect, { gap = 6, prefer = 'below' } = {}) {
    const hostRect = host.getBoundingClientRect();
    el.style.visibility = 'hidden';
    el.style.left = '0px';
    el.style.top = '0px';
    const w = el.offsetWidth, ht = el.offsetHeight;
    let left = rect.left - hostRect.left;
    left = Math.max(4, Math.min(left, hostRect.width - w - 4));
    const below = rect.bottom - hostRect.top + gap;
    const above = rect.top - hostRect.top - ht - gap;
    const roomBelow = window.innerHeight - rect.bottom > ht + gap + 8;
    const top = prefer === 'below' ? (roomBelow || above < 0 ? below : above) : (above >= 0 ? above : below);
    el.style.left = left + 'px';
    el.style.top = top + 'px';
    el.style.visibility = '';
}

/** Debounce with an idle callback where the browser has one (keeps typing smooth). */
export function idle(fn, wait) {
    let timer = null, handle = null;
    const ric = window.requestIdleCallback || ((cb) => setTimeout(cb, 1));
    const cic = window.cancelIdleCallback || clearTimeout;
    const run = (...args) => {
        clearTimeout(timer);
        if (handle) cic(handle);
        timer = setTimeout(() => { handle = ric(() => { handle = null; fn(...args); }, { timeout: 500 }); }, wait);
    };
    run.flush = (...args) => { clearTimeout(timer); if (handle) cic(handle); handle = null; fn(...args); };
    run.cancel = () => { clearTimeout(timer); if (handle) cic(handle); handle = null; };
    return run;
}

export function csrfFetch(url, body) {
    const cfg = window.WikiEditor || {};
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
        body: JSON.stringify(body),
    }).then((r) => {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
    });
}

export function getJSON(url) {
    return fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then((r) => {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
    });
}
