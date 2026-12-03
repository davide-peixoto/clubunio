document.querySelectorAll('.inquiry-form').forEach(form => {
    let field = form.elements.namedItem('request_id');
    if (!field) {
        field = document.createElement('input');
        field.type = 'hidden';
        field.name = 'request_id';
        form.appendChild(field);
    }
    if (!field.value && window.crypto?.randomUUID) field.value = window.crypto.randomUUID();
});
