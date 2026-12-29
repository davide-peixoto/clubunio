module.exports = function registerCases({ test, assert, createDOM, scripts }) {
function fixture(birth = '2018-01-01') {
    const dom = createDOM(`<form>
        <input name="birth_date" type="date" value="${birth}"><input name="email" type="email">
        <select name="has_previous_club"><option value="N">No</option><option value="J">Yes</option></select>
        <label data-previous-club><input name="previous_club"></label>
        <section data-representatives><div data-representative-rows></div>
            <template><fieldset data-representative-row>
                <input name="representatives[__INDEX__][client_key]" type="hidden">
                <select name="representatives[__INDEX__][kind]"><option value="person">Person</option><option value="organisation">Organisation</option></select>
                <input name="representatives[__INDEX__][name]"><input name="representatives[__INDEX__][contact_name]">
                <select name="representatives[__INDEX__][relation_type_id]"><option value="">Choose</option><option value="1">Guardian</option></select>
                <input name="representatives[__INDEX__][email]" type="email"><input name="representatives[__INDEX__][login_email]" type="email">
                <input name="representatives[__INDEX__][valid_from]" type="date"><input name="representatives[__INDEX__][valid_until]" type="date">
                <input name="representatives[__INDEX__][is_legal]" type="hidden" value="0"><input name="representatives[__INDEX__][is_legal]" type="checkbox" value="1">
                <input name="representatives[__INDEX__][login_enabled]" type="checkbox" value="1">
                <button type="button" data-remove-representative>Remove</button>
            </fieldset></template><button type="button" data-add-representative>Add</button>
        </section>
        <select name="billing_recipient_key" data-intake-billing data-today="2026-11-30" data-self-label="Self"><option value="">Choose</option></select>
    </form>`);
    const { window } = dom;
    for (const file of ['clubunio-representatives.js', 'clubunio-registration.js']) {
        window.eval(scripts[file]);
    }
    const document = window.document;
    const billing = document.querySelector('[data-intake-billing]');
    const rows = document.querySelector('[data-representative-rows]');
    const emit = field => field.dispatchEvent(new window.Event('input', { bubbles: true }));
    const input = (row, field) => row.querySelector(`[name$="[${field}]"]:not([type=hidden])`);
    const key = row => row.querySelector('[name$="[client_key]"]').value;
    const change = (row, field, value) => {
        const element = input(row, field);
        if (element.type === 'checkbox') element.checked = value;
        else element.value = value;
        emit(element);
    };
    const add = () => {
        document.querySelector('[data-add-representative]').click();
        const row = rows.lastElementChild;
        for (const [field, value] of Object.entries({ name: 'Guardian', email: 'guardian@example.invalid', relation_type_id: '1', is_legal: true })) change(row, field, value);
        return row;
    };
    const options = () => Array.from(billing.options, option => option.value);
    return { dom, document, window, billing, rows, emit, input, key, change, add, options };
}

test('adding a legal contact generates a stable UUID but never selects the first option', () => {
    const f = fixture();
    assert.deepEqual(f.options(), ['', 'self']);
    const row = f.add();
    assert.match(f.key(row), /^[a-f0-9-]{36}$/i);
    assert.deepEqual(f.options(), ['', 'self', `representative:${f.key(row)}`]);
    assert.equal(f.billing.value, 'self');
    assert.equal(f.input(row, 'login_enabled').checked, false);
    const key = f.key(row);
    f.change(row, 'name', 'Renamed');
    assert.equal(f.key(row), key);
    f.dom.window.close();
});

test('nonlegal, expired, future and emailless contacts are unavailable; validity boundaries are inclusive', () => {
    const f = fixture();
    const row = f.add();
    const selection = `representative:${f.key(row)}`;
    for (const [field, invalid, valid] of [['is_legal', false, true], ['valid_until', '2026-11-29', '2026-11-30'],
        ['valid_from', '2026-12-01', '2026-11-30'], ['email', '', 'guardian@example.invalid']]) {
        f.billing.value = selection;
        f.change(row, field, invalid);
        assert.deepEqual(f.options(), ['', 'self']);
        assert.equal(f.billing.value, '');
        f.change(row, field, valid);
        assert.deepEqual(f.options(), ['', 'self', selection]);
        assert.equal(f.billing.value, 'self');
    }
    f.dom.window.close();
});

test('removing a selected contact clears nomination and newly added rows get different UUIDs', () => {
    const f = fixture();
    const first = f.add();
    const oldKey = f.key(first);
    f.billing.value = `representative:${oldKey}`;
    first.querySelector('[data-remove-representative]').click();
    assert.equal(f.billing.value, '');
    assert.equal(f.rows.children.length, 0);
    const second = f.add();
    assert.notEqual(f.key(second), oldKey);
    assert.equal(f.billing.value, 'self');
    assert.equal(f.key(second).length, 36);
    f.dom.window.close();
});

test('self is the default with no birth date and on either side of the eighteenth birthday', () => {
    const f = fixture('2008-11-30');
    assert.deepEqual(f.options(), ['', 'self']);
    assert.equal(f.billing.value, 'self');
    f.billing.value = 'self';
    const birth = f.document.querySelector('[name=birth_date]');
    birth.value = '2008-12-01';
    f.emit(birth);
    assert.deepEqual(f.options(), ['', 'self']);
    assert.equal(f.billing.value, 'self');
    birth.value = '';
    f.emit(birth);
    assert.deepEqual(f.options(), ['', 'self']);
    assert.equal(f.billing.value, 'self');
    const row = f.add();
    const selected = `representative:${f.key(row)}`;
    f.billing.value = selected;
    birth.value = '2008-11-29';
    f.emit(birth);
    assert.equal(f.billing.value, selected);
    f.dom.window.close();
});

test('duplicate UUIDs fail closed and free-text names remain text, not markup', () => {
    const f = fixture();
    const first = f.add();
    f.change(first, 'name', '<img src=x onerror=alert(1)>');
    assert.equal(f.billing.options[2].textContent, '<img src=x onerror=alert(1)>');
    assert.equal(f.billing.querySelector('img'), null);
    const second = f.add();
    second.querySelector('[name$="[client_key]"]').value = f.key(first).toUpperCase();
    f.change(second, 'name', 'Other');
    assert.deepEqual(f.options(), ['', 'self']);
    f.dom.window.close();
});

test('organisations require named personal contacts but no login mailbox for nomination', () => {
    const f = fixture();
    const row = f.add();
    f.change(row, 'kind', 'organisation');
    assert.deepEqual(f.options(), ['', 'self']);
    f.change(row, 'contact_name', 'Named person');
    assert.deepEqual(f.options(), ['', 'self', `representative:${f.key(row)}`]);
    assert.equal(f.input(row, 'login_email').value, '');
    assert.equal(f.input(row, 'login_enabled').checked, false);
    f.dom.window.close();
});

test('previous-club fields still toggle when the legacy billing picker is absent', () => {
    const f = fixture();
    const previous = f.document.querySelector('[name=has_previous_club]');
    const field = f.document.querySelector('[name=previous_club]');
    assert.equal(field.disabled, true);
    previous.value = 'J';
    previous.dispatchEvent(new f.window.Event('change', { bubbles: true }));
    assert.equal(field.disabled, false);
    assert.equal(field.required, true);
    f.dom.window.close();
});


};
