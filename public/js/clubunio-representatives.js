document.querySelectorAll('[data-representatives]').forEach(section => {
    const rows = section.querySelector('[data-representative-rows]');
    const form = section.closest('form');
    const billing = form.querySelector('[data-intake-billing]');
    const value = (row, field) => row.querySelector(`[name$="[${field}]"]`)?.value ?? '';
    const uuid = () => {
        if (globalThis.crypto?.randomUUID) return crypto.randomUUID();
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
    };
    const ensureKeys = () => rows.querySelectorAll('[name$="[client_key]"]').forEach(input => {
        if (!input.value) input.value = uuid();
    });
    function refreshBilling() {
        if (!billing) return;
        const selected = billing.value;
        const birth = form.elements.namedItem('birth_date').value;
        const today = billing.dataset.today;
        const options = [];
        if (birth) {
            const [year, month, day] = birth.split('-').map(Number);
            const anniversary = `${year + 18}-${String(month).padStart(2, '0')}-${String(month === 2 && day === 29 ? 28 : day).padStart(2, '0')}`;
            if (anniversary <= today) options.push(['self', billing.dataset.selfLabel]);
        }
        const keys = Array.from(rows.children, row => value(row, 'client_key').toLowerCase());
        Array.from(rows.children).forEach(row => {
            const key = value(row, 'client_key');
            const legal = row.querySelector('[type="checkbox"][name$="[is_legal]"]')?.checked;
            const email = row.querySelector('[name$="[email]"]');
            const name = value(row, 'name').trim();
            const from = value(row, 'valid_from');
            const until = value(row, 'valid_until');
            const relation = value(row, 'relation_type_id');
            const namedContact = value(row, 'kind') !== 'organisation' || value(row, 'contact_name').trim();
            if (!legal || !name || !namedContact || !relation || !email.value || !email.validity.valid
                || !/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i.test(key)
                || keys.filter(candidate => candidate === key.toLowerCase()).length !== 1
                || (from && from > today) || (until && until < today) || (from && until && from > until)) return;
            options.push([`representative:${key}`, name]);
        });
        billing.replaceChildren(billing.options[0]);
        options.forEach(([key, label]) => billing.add(new Option(label, key)));
        billing.value = options.some(([key]) => key === selected) ? selected : '';
    }
    let index = Math.max(-1, ...Array.from(rows.querySelectorAll('[name]'), input => Number(input.name.match(/\[(\d+)\]/)?.[1] ?? -1))) + 1;
    section.querySelector('[data-add-representative]').addEventListener('click', () => {
        if (rows.children.length >= 20) return;
        const fragment = section.querySelector('template').content.cloneNode(true);
        fragment.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace('__INDEX__', String(index)); });
        index += 1;
        rows.append(fragment);
        ensureKeys();
        refreshBilling();
        rows.lastElementChild.querySelector('select')?.focus();
    });
    rows.addEventListener('click', event => {
        if (event.target.closest('[data-remove-representative]')) {
            event.target.closest('[data-representative-row]').remove();
            refreshBilling();
        }
    });
    form.addEventListener('input', refreshBilling);
    form.addEventListener('change', refreshBilling);
    ensureKeys();
    refreshBilling();
});
