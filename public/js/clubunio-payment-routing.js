// Progressive enhancement only. The server independently validates every rule.
for (const form of document.querySelectorAll('[data-payment-routing-form]')) {
    const mode = form.elements.namedItem('online_mode');
    const connection = form.elements.namedItem('connection_id');
    const updateConnection = () => {
        const enabled = mode.value === 'enabled';
        if (!enabled) connection.value = '';
        connection.disabled = !enabled;
        connection.required = enabled;
    };
    mode.addEventListener('change', updateConnection);
    updateConnection();
}
