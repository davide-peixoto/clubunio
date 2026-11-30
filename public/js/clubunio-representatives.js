document.querySelectorAll('[data-representatives]').forEach(section => {
    const rows = section.querySelector('[data-representative-rows]');
    let index = Math.max(-1, ...Array.from(rows.querySelectorAll('[name]'), input => Number(input.name.match(/\[(\d+)\]/)?.[1] ?? -1))) + 1;
    section.querySelector('[data-add-representative]').addEventListener('click', () => {
        if (rows.children.length >= 20) return;
        const fragment = section.querySelector('template').content.cloneNode(true);
        fragment.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace('__INDEX__', String(index)); });
        index += 1;
        rows.append(fragment);
        rows.lastElementChild.querySelector('select')?.focus();
    });
    rows.addEventListener('click', event => {
        if (event.target.closest('[data-remove-representative]')) event.target.closest('[data-representative-row]').remove();
    });
});
