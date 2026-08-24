<style>
    .actions .ssl-verify-btn { background: #fff !important; border: 2px solid #10bee3 !important; border-radius: 10px; color: #08b8df !important; height: 40px; padding: 0; width: 40px; }
    .actions .ssl-verify-btn:hover { background: #e8fbff !important; }
    .actions .ssl-notify-btn { border-radius: 10px; height: 40px; padding: 0; width: 40px; }
</style>
<script>
(() => {
    const sslList = document.getElementById('ssl-list');
    const sslBase = @json(url('/ssl-monitors'));
    const csrfToken = document.querySelector('[name="_token"]').value;
    const sslApi = async (url, method = 'GET', body = null) => {
        const response = await fetch(url, {method, headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken, ...(body ? {'Content-Type': 'application/json'} : {})}, body});
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.message || 'Request failed.');
        return payload;
    };
    const decorateSslRows = () => {
        sslList.querySelectorAll('tr[data-id]').forEach((row) => {
            const check = row.querySelector('[data-action="check"]');
            if (check) { check.classList.add('ssl-verify-btn'); const icon = check.querySelector('i'); if (icon) icon.className = 'fas fa-sync-alt'; }
            if (check && !row.querySelector('[data-action="notify"]')) {
                const notify = document.createElement('button');
                notify.type = 'button'; notify.className = 'btn btn-sm btn-outline-success ssl-notify-btn';
                notify.dataset.action = 'notify'; notify.dataset.id = row.dataset.id;
                notify.setAttribute('aria-label', 'Send SSL notification'); notify.title = 'Send notification';
                notify.innerHTML = '<i class="fas fa-bell"></i>'; check.before(notify);
            }
        });
        const formFields = document.querySelector('#ssl-form .modal-body .row');
        if (formFields && !document.getElementById('ssl-alert-email')) formFields.insertAdjacentHTML('beforeend', '<div class="col-md-6 field"><label class="field-label" for="ssl-alert-email">Alert email</label><input id="ssl-alert-email" name="email" type="email" class="form-control" placeholder="ops@example.com"><div class="invalid-feedback"></div></div><div class="col-md-6 field"><label class="field-label" for="ssl-alert-phone">Alert phone (SMS)</label><input id="ssl-alert-phone" name="phone" class="form-control" placeholder="+255712345678"><div class="invalid-feedback"></div></div>');
    };
    decorateSslRows();
    new MutationObserver(decorateSslRows).observe(sslList, {childList: true, subtree: true});

    sslList.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-action="notify"]');
        if (!button) return;
        event.stopImmediatePropagation();
        const original = button.innerHTML; button.disabled = true; button.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        try {
            const details = await sslApi(`${sslBase}/${button.dataset.id}`);
            const monitor = details.monitor;
            const initialChannel = monitor.email ? 'EMAIL' : 'SMS';
            const initialRecipient = initialChannel === 'EMAIL' ? (monitor.email || '') : (monitor.phone || '');
            const choice = await Swal.fire({
                title: 'Send SSL notification',
                html: '<div class="text-start"><label class="form-label">Channel</label><select id="ssl-notification-channel" class="form-select mb-3"><option value="EMAIL">Email</option><option value="SMS">SMS</option></select><label class="form-label">Recipient</label><input id="ssl-notification-recipient" class="form-control"></div>',
                showCancelButton: true, confirmButtonText: 'Send notification', confirmButtonColor: '#16803d',
                didOpen: () => { const channel = document.getElementById('ssl-notification-channel'); const recipient = document.getElementById('ssl-notification-recipient'); channel.value = initialChannel; recipient.value = initialRecipient; channel.onchange = () => { recipient.value = channel.value === 'EMAIL' ? (monitor.email || '') : (monitor.phone || ''); }; },
                preConfirm: () => { const channel = document.getElementById('ssl-notification-channel').value; const recipient = document.getElementById('ssl-notification-recipient').value.trim(); if (!recipient) { Swal.showValidationMessage('Enter a recipient.'); return false; } return {channel, recipient}; },
            });
            if (!choice.isConfirmed) return;
            Swal.fire({title: 'Sending notification…', text: 'Please wait while the notification is delivered.', showConfirmButton: false, allowOutsideClick: false, allowEscapeKey: false, didOpen: () => Swal.showLoading()});
            const sent = await sslApi(`${sslBase}/${monitor.id}/notifications`, 'POST', JSON.stringify(choice.value));
            const success = sent.notification.delivery_status === 'SENT';
            Swal.fire({icon: success ? 'success' : sent.notification.delivery_status === 'SKIPPED' ? 'warning' : 'error', title: success ? 'Notification sent successfully' : 'Notification not sent', text: sent.message, confirmButtonColor: '#2f55d4'});
        } catch (error) { Swal.fire({icon: 'error', title: 'Notification failed', text: error.message, confirmButtonColor: '#2f55d4'}); }
        finally { button.disabled = false; button.innerHTML = original; }
    }, true);
})();
</script>
