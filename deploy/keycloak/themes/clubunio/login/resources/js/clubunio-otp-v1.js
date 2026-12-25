// Only enhance the native verification form for the realm's six-digit TOTP policy.
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('kc-otp-login-form');
    const otp = form?.querySelector('input[name="otp"]');
    const submit = form?.querySelector('#kc-login');
    if (!otp || !submit || !form.requestSubmit) return;

    otp.inputMode = 'numeric';
    let timer;
    const cancel = () => clearTimeout(timer);
    form.addEventListener('submit', cancel);
    window.addEventListener('pagehide', cancel);
    otp.addEventListener('input', event => {
        cancel();
        if (event.isComposing || !/^[0-9]{6}$/.test(otp.value)) return;
        timer = setTimeout(() => {
            if (!submit.disabled && /^[0-9]{6}$/.test(otp.value)) {
                form.requestSubmit(submit);
            }
        }, 150);
    });
}, { once: true });
