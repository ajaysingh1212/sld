const controls = new Map();
let activeControl = null, nextId = 0;

export function matchingOptions(options, search) {
    const term = search.trim().toLocaleLowerCase();
    return options.filter(option => !option.hidden && (option.label + ' ' + (option.group || '')).toLocaleLowerCase().includes(term));
}

function enhance(select) {
    if (controls.has(select) || select.multiple || select.dataset.searchable === 'false') return;
    const id = 'searchable-select-' + ++nextId;
    const trigger = document.createElement('button');
    trigger.type = 'button'; trigger.className = 'searchable-select-trigger';
    trigger.setAttribute('wire:ignore', '');
    trigger.setAttribute('aria-haspopup', 'listbox'); trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-controls', id + '-list');
    const panel = document.createElement('div');
    panel.className = 'searchable-select-panel'; panel.hidden = true; panel.setAttribute('wire:ignore', '');
    const search = document.createElement('input');
    search.type = 'search'; search.placeholder = 'Type to search…'; search.autocomplete = 'off';
    search.setAttribute('role', 'combobox'); search.setAttribute('aria-autocomplete', 'list');
    search.setAttribute('aria-expanded', 'false'); search.setAttribute('aria-controls', id + '-list');
    const list = document.createElement('div'); list.id = id + '-list'; list.className = 'searchable-select-options'; list.setAttribute('role', 'listbox');
    const status = document.createElement('p'); status.className = 'searchable-select-status'; status.setAttribute('role', 'status');
    panel.append(search, list, status);
    select.classList.add('searchable-select-native');
    select.tabIndex = -1; select.setAttribute('aria-hidden', 'true');
    select.insertAdjacentElement('afterend', trigger);
    let options = [], shown = [], focused = -1, releaseEffect, feedback;
    const label = () => select.getAttribute('aria-label') || select.labels?.[0]?.querySelector('span')?.textContent?.trim() || select.name?.replaceAll('_', ' ') || 'Select option';
    const sync = () => {
        trigger.textContent = [...select.selectedOptions].map(option => option.textContent).join(', ') || 'Select option';
        trigger.disabled = select.disabled; trigger.hidden = select.hidden || select.style.display === 'none';
        trigger.setAttribute('aria-label', label() + ': ' + trigger.textContent);
        search.setAttribute('aria-label', 'Search ' + label());
        if (select.validity.valid) {
            trigger.removeAttribute('aria-invalid');
            trigger.removeAttribute('aria-describedby');
            feedback?.remove(); feedback = null;
        }
        trigger.title = trigger.getAttribute('aria-invalid') ? select.validationMessage : label();
        if (select.disabled && activeControl === control) close();
    };
    const position = () => {
        if (panel.hidden) return;
        const rect = trigger.getBoundingClientRect();
        panel.style.width = Math.min(Math.max(rect.width, 240), window.innerWidth - 24) + 'px';
        panel.style.maxHeight = Math.min(360, window.innerHeight - 24) + 'px';
        const height = panel.getBoundingClientRect().height;
        panel.style.left = Math.max(12, Math.min(rect.left, window.innerWidth - panel.offsetWidth - 12)) + 'px';
        panel.style.top = Math.max(12, rect.bottom + height > window.innerHeight && rect.top > height ? rect.top - height - 6 : Math.min(rect.bottom + 6, window.innerHeight - height - 12)) + 'px';
    };
    const focusOption = index => {
        focused = index;
        [...list.children].forEach((row, i) => row.classList.toggle('is-focused', i === index));
        const row = list.children[index];
        if (row) {
            search.setAttribute('aria-activedescendant', row.id);
            const bounds = row.getBoundingClientRect(), viewport = list.getBoundingClientRect();
            if (bounds.top < viewport.top) list.scrollTop -= viewport.top - bounds.top;
            else if (bounds.bottom > viewport.bottom) list.scrollTop += bounds.bottom - viewport.bottom;
        }
        else search.removeAttribute('aria-activedescendant');
    };
    const choose = option => {
        if (option.disabled || select.disabled) return;
        select.value = option.value;
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
        trigger.removeAttribute('aria-invalid'); sync(); close(); trigger.focus();
    };
    const render = () => {
        options = [...select.options].map(option => ({ label: option.textContent, value: option.value, hidden: option.hidden, disabled: option.disabled || (option.parentElement.tagName === 'OPTGROUP' && option.parentElement.disabled), group: option.parentElement.tagName === 'OPTGROUP' ? option.parentElement.label : '' }));
        shown = matchingOptions(options, search.value);
        list.replaceChildren();
        shown.forEach((option, index) => {
            const row = document.createElement('button');
            row.type = 'button'; row.id = id + '-option-' + index; row.tabIndex = -1;
            row.setAttribute('role', 'option'); row.setAttribute('aria-selected', String(option.value === select.value));
            row.disabled = option.disabled; row.textContent = option.group ? option.group + ' · ' + option.label : option.label;
            row.addEventListener('click', () => choose(option));
            list.append(row);
        });
        status.textContent = shown.length ? shown.length + (shown.length === 1 ? ' option' : ' options') : 'No matching options';
        const selected = shown.findIndex(option => option.value === select.value && !option.disabled);
        focusOption(selected >= 0 ? selected : shown.findIndex(option => !option.disabled));
        position();
    };
    const close = () => {
        panel.hidden = true; trigger.setAttribute('aria-expanded', 'false'); search.setAttribute('aria-expanded', 'false');
        if (activeControl === control) activeControl = null;
    };
    const open = () => {
        if (select.disabled) return;
        activeControl?.close(); activeControl = control;
        (select.closest('dialog') || document.body).append(panel);
        sync(); search.value = ''; panel.hidden = false;
        trigger.setAttribute('aria-expanded', 'true'); search.setAttribute('aria-expanded', 'true');
        render(); position(); search.focus();
    };
    const control = { select, trigger, panel, sync, close, position, destroy() { close(); releaseEffect?.(); trigger.remove(); panel.remove(); feedback?.remove(); controls.delete(select); } };
    controls.set(select, control);
    trigger.addEventListener('click', () => panel.hidden ? open() : close());
    trigger.addEventListener('keydown', event => { if (['ArrowDown', 'ArrowUp'].includes(event.key)) { event.preventDefault(); open(); } });
    search.addEventListener('input', render);
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); close(); trigger.focus(); }
        else if (event.key === 'Tab') close();
        else if (event.key === 'Enter') { event.preventDefault(); if (shown[focused]) choose(shown[focused]); }
        else if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
            event.preventDefault();
            const enabled = shown.map((option, index) => option.disabled ? -1 : index).filter(index => index >= 0);
            const current = enabled.indexOf(focused);
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? enabled.length - 1 : Math.max(0, Math.min(enabled.length - 1, current + (event.key === 'ArrowDown' ? 1 : -1)));
            focusOption(enabled[next] ?? -1);
        }
    });
    select.addEventListener('change', sync); select.addEventListener('input', sync);
    select.addEventListener('focus', () => trigger.focus());
    select.addEventListener('invalid', event => {
        event.preventDefault(); trigger.setAttribute('aria-invalid', 'true'); sync();
        if (!feedback) {
            feedback = document.createElement('small'); feedback.id = id + '-error';
            feedback.className = 'field-error'; feedback.setAttribute('role', 'alert');
            trigger.insertAdjacentElement('afterend', feedback);
        }
        feedback.textContent = select.validationMessage;
        trigger.setAttribute('aria-describedby', feedback.id); trigger.focus();
    });
    select.form?.addEventListener('reset', () => queueMicrotask(sync));
    const observer = new MutationObserver(() => { sync(); if (!panel.hidden) render(); });
    observer.observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'hidden', 'selected', 'label', 'value', 'aria-label', 'style'] });
    const destroy = control.destroy;
    control.destroy = () => { observer.disconnect(); destroy(); };
    control.watch = () => {
        if (!releaseEffect && window.Alpine && select._x_model) {
            const runner = window.Alpine.effect(() => { select._x_model.get(); queueMicrotask(sync); });
            releaseEffect = () => window.Alpine.release(runner);
        }
    };
    control.watch(); sync();
}

export function installSearchableSelects() {
    const scan = () => {
        for (const [select, control] of controls) {
            if (!select.isConnected) control.destroy();
            else {
                if (!control.trigger.isConnected) select.insertAdjacentElement('afterend', control.trigger);
                control.sync(); control.watch();
            }
        }
        document.querySelectorAll('select').forEach(enhance);
    };
    let pending = false;
    const observer = new MutationObserver(records => {
        if (!records.some(record => [...record.addedNodes, ...record.removedNodes].some(node => node.nodeType === 1 && (node.matches?.('select, .searchable-select-trigger') || node.querySelector?.('select'))))) return;
        if (!pending) { pending = true; queueMicrotask(() => { pending = false; scan(); }); }
    });
    observer.observe(document.documentElement, { childList: true, subtree: true });
    document.addEventListener('pointerdown', event => { if (activeControl && !activeControl.panel.contains(event.target) && !activeControl.trigger.contains(event.target)) activeControl.close(); });
    document.addEventListener('livewire:navigating', () => activeControl?.close());
    document.addEventListener('livewire:navigated', scan);
    window.addEventListener('resize', () => activeControl?.position());
    document.addEventListener('scroll', () => activeControl?.position(), true);
    document.addEventListener('alpine:initialized', scan);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scan, { once: true }); else scan();
}
