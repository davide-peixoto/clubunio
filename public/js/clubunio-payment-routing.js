// Shared by the React workspace and native HTML. The server validates every rule.
export function syncPaymentRoutingForm(form) {
    if (!form?.hasAttribute?.('data-payment-routing-form')) return;
    const mode = form.elements?.namedItem('online_mode');
    const connection = form.elements?.namedItem('connection_id');
    if (!mode || !connection) return;
    const enabled = mode.value === 'enabled';
    if (!enabled) connection.value = '';
    connection.disabled = !enabled;
    connection.required = enabled;
}

export function initializePaymentRoutingForms(root) {
    for (const form of root.querySelectorAll('[data-payment-routing-form]')) syncPaymentRoutingForm(form);
}

export function handlePaymentRoutingChange(event) {
    if (event.target?.name === 'online_mode') syncPaymentRoutingForm(event.target.form);
}

// React initializes newly rendered pages and delegates changes through its root.
if (typeof document !== 'undefined' && !document.getElementById('cu-platform-boot')) {
    initializePaymentRoutingForms(document);
    const listener = Symbol.for('clubunio.paymentRouting.nativeListener');
    if (!document[listener]) {
        document.addEventListener('change', handlePaymentRoutingChange);
        document[listener] = true;
    }
}
