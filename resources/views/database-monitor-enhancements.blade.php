<script>
(() => {
    const form = document.getElementById('database-form');
    const button = document.getElementById('test-connection');
    if (!form || !button) return;

    button.addEventListener('click', async event => {
        event.preventDefault();
        event.stopImmediatePropagation();
        const token = document.querySelector('meta[name="csrf-token"]').content;
        const data = new FormData(form);
        Swal.fire({
            title: 'Testing database connection…',
            html: '<p class="text-muted mb-3">Connecting with the supplied monitoring account.</p><div class="progress" style="height:10px"><div class="progress-bar progress-bar-striped progress-bar-animated bg-info" style="width:85%"></div></div>',
            showConfirmButton: false,
            allowOutsideClick: false,
            allowEscapeKey: false,
        });
        try {
            const response = await fetch('{{ route('database-monitors.test-connection') }}', {
                method: 'POST',
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token},
                body: data,
            });
            const payload = await response.json();
            if (!response.ok) {
                const details = Object.values(payload.errors || {}).flat().join(' ') || payload.message || 'The database server did not accept the connection.';
                throw new Error(details);
            }
            Swal.fire({
                icon: 'success', title: 'Connection successful',
                html: `<div class="text-start"><b>Engine:</b> ${payload.result.server_version ? form.elements.engine.value : 'Detected'}<br><b>Version:</b> ${payload.result.server_version || 'Unavailable'}<br><b>Latency:</b> ${payload.result.connection_latency_ms} ms</div>`,
                confirmButtonColor: '#2f55d4',
            });
        } catch (error) {
            Swal.fire({icon: 'error', title: 'Connection test failed', text: error.message, confirmButtonColor: '#2f55d4'});
        }
    }, true);
})();
</script>
<script>
(() => {
    const base = '{{ url('/database-monitors') }}';
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const list = document.getElementById('database-list');
    const form = document.getElementById('database-form');
    const saveButton = document.getElementById('database-submit');
    let currentServer = null;
    const esc = value => String(value ?? '—').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
    const request = async (url, method = 'GET', body) => {
        const headers = {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token};
        if (!(body instanceof FormData)) headers['Content-Type'] = 'application/json';
        const response = await fetch(url, {method, headers, body});
        const payload = await response.json();
        if (!response.ok) { const error = new Error(Object.values(payload.errors || {}).flat().join(' ') || payload.message || 'Request failed.'); error.errors = payload.errors; throw error; }
        return payload;
    };
    const detailModal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById('detailsModal'));
    const editModal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById('databaseModal'));
    const healthBadge = status => `<span class="badge-db health-${esc(status)}">${esc(status)}</span>`;
    const stateBadge = status => `<span class="badge-db state-${esc(status)}">${esc(status)}</span>`;
    const progress = task => {
        Swal.fire({title: 'Collecting database metrics…', html: '<p class="text-muted mb-3">Please wait while OpsCore contacts the database server.</p><div class="progress" style="height:10px"><div class="progress-bar progress-bar-striped progress-bar-animated bg-info" style="width:85%"></div></div>', showConfirmButton: false, allowOutsideClick: false, allowEscapeKey: false});
        return task();
    };
    const showDetails = server => {
        currentServer = server;
        document.getElementById('details-title').textContent = server.name;
        document.getElementById('details-subtitle').textContent = `${server.engine} · ${server.host}:${server.port} · ${server.server_version || 'version not detected'}`;
        document.getElementById('overview-metrics').innerHTML = [
            ['Connectivity', stateBadge(server.connectivity_status)], ['Health', healthBadge(server.health_status)],
            ['Stress score', `${server.stress_score}/100`], ['Environment', esc(server.environment)],
            ['Last checked', esc(server.last_checked_at || 'Never')], ['Alert email', esc(server.email || 'Not configured')],
        ].map(([name, value]) => `<div class="metric"><small>${name}</small><strong>${value}</strong></div>`).join('');
        document.getElementById('snapshot-history').innerHTML = (server.snapshots || []).map(snapshot => `<li>${healthBadge(snapshot.health_status)} <strong>${esc(snapshot.captured_at)}</strong> · Connections ${esc(snapshot.connections_current)}/${esc(snapshot.connections_max)} · Active ${esc(snapshot.active_sessions)} · Blocked ${esc(snapshot.blocked_sessions)} · Stress ${esc(snapshot.stress_score)}</li>`).join('') || '<li>No metric snapshots yet.</li>';
        document.getElementById('discovered-databases').innerHTML = (server.databases || []).length ? `<table class="table table-sm"><thead><tr><th>Database/schema</th><th>Size (bytes)</th><th>Classification</th></tr></thead><tbody>${server.databases.map(database => `<tr><td>${esc(database.name)}</td><td>${esc(database.size_bytes)}</td><td>${database.is_system ? 'System' : 'Business'}</td></tr>`).join('')}</tbody></table>` : '<p class="text-muted">No discovered databases yet. Use Discover logical databases.</p>';
        document.getElementById('incident-history').innerHTML = (server.incidents || []).map(incident => `<li>${healthBadge(incident.severity)} <strong>${esc(incident.title)}</strong> · ${esc(incident.status)}<br><span class="text-muted">${esc(incident.summary)} · ${esc(incident.started_at)}</span></li>`).join('') || '<li>No incidents recorded.</li>';
        document.getElementById('detailsModal').dispatchEvent(new CustomEvent('database-server-details', {detail: server}));
        detailModal().show();
    };
    const prepareEdit = server => {
        form.reset();
        Object.entries(server).forEach(([name, value]) => { if (form.elements[name] && value !== null) form.elements[name].value = value; });
        form.elements.password.value = '';
        form.elements.monitoring_enabled.checked = !!server.monitoring_enabled;
        form.action = `${base}/${server.id}`;
        form.dataset.mode = 'edit';
        document.getElementById('database-title').textContent = 'Update Database Server';
        saveButton.innerHTML = '<i class="fas fa-save me-1"></i>Update Database Server';
        form.dispatchEvent(new CustomEvent('database-server-loaded', {detail: server}));
        editModal().show();
    };
    const sendNotification = async server => {
        const choice = await Swal.fire({
            title: 'Send database notification',
            html: '<div class="text-start"><label class="form-label" for="database-notification-channel">Delivery channel</label><select id="database-notification-channel" class="form-select mb-3"><option value="EMAIL">Email</option><option value="SMS">SMS</option></select><label class="form-label" for="database-notification-recipient">Recipient</label><input id="database-notification-recipient" class="form-control" placeholder="email@example.com or +255712345678"><div class="form-text">The database server contact is filled in by default. You may replace it.</div></div>',
            showCancelButton: true,
            confirmButtonText: 'Send notification',
            confirmButtonColor: '#16803d',
            didOpen: () => {
                const channel = document.getElementById('database-notification-channel');
                const recipient = document.getElementById('database-notification-recipient');
                recipient.value = server.email || '';
                channel.onchange = () => { recipient.value = channel.value === 'EMAIL' ? (server.email || '') : (server.phone || ''); };
            },
            preConfirm: () => {
                const channel = document.getElementById('database-notification-channel').value;
                const recipient = document.getElementById('database-notification-recipient').value.trim();
                if (!recipient) { Swal.showValidationMessage('Enter an email address or phone number.'); return false; }
                return {channel, recipient};
            },
        });
        if (!choice.isConfirmed) return;
        Swal.fire({title: 'Sending notification…', text: 'Please wait while OpsCore sends the test notification.', showConfirmButton: false, allowOutsideClick: false, allowEscapeKey: false, didOpen: () => Swal.showLoading()});
        const result = await request(`${base}/${server.id}/notifications`, 'POST', JSON.stringify(choice.value));
        const sent = result.notification.delivery_status === 'SENT';
        Swal.fire({icon: sent ? 'success' : result.notification.delivery_status === 'SKIPPED' ? 'warning' : 'error', title: sent ? 'Notification sent successfully' : 'Notification not sent', text: result.message, confirmButtonColor: '#2f55d4'});
    };
    list.addEventListener('click', async event => {
        const button = event.target.closest('[data-action]');
        if (!button) return;
        event.preventDefault(); event.stopImmediatePropagation();
        const {id, action} = button.dataset;
        const original = button.innerHTML;
        try {
            if (action === 'notify') { await sendNotification((await request(`${base}/${id}`)).server); return; }
            if (action === 'check') {
                button.disabled = true; button.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                const result = await progress(() => request(`${base}/${id}/check`, 'POST'));
                Swal.fire({icon: 'success', title: 'Database check complete', text: result.message, timer: 1400, showConfirmButton: false});
                setTimeout(() => location.reload(), 650);
                return;
            }
            if (action === 'view') { showDetails((await request(`${base}/${id}`)).server); return; }
            if (action === 'edit') { prepareEdit((await request(`${base}/${id}`)).server); return; }
            if (action === 'discover') {
                const result = await progress(() => request(`${base}/${id}/discover`, 'POST'));
                Swal.fire({icon: 'success', title: 'Discovery complete', text: result.message, timer: 1500, showConfirmButton: false});
                return;
            }
            if (action === 'toggle') {
                const result = await request(`${base}/${id}/toggle`, 'POST');
                Swal.fire({icon: 'success', title: 'Monitoring updated', text: result.message, timer: 1300, showConfirmButton: false});
                setTimeout(() => location.reload(), 500);
                return;
            }
            if (action === 'delete') {
                const confirmation = await Swal.fire({icon: 'warning', title: 'Disable database monitor?', text: 'History and incidents will be retained.', showCancelButton: true, confirmButtonText: 'Disable', confirmButtonColor: '#dc2626'});
                if (!confirmation.isConfirmed) return;
                const result = await request(`${base}/${id}`, 'DELETE');
                Swal.fire({icon: 'success', title: 'Database monitor disabled', text: result.message, timer: 1300, showConfirmButton: false});
                setTimeout(() => location.reload(), 500);
            }
        } catch (error) {
            Swal.fire({icon: 'error', title: 'Operation failed', text: error.message, confirmButtonColor: '#2f55d4'});
        } finally {
            button.disabled = false;
            if (action === 'check') button.innerHTML = original;
        }
    }, true);
    form.addEventListener('submit', async event => {
        event.preventDefault(); event.stopImmediatePropagation();
        saveButton.disabled = true;
        const data = new FormData(form);
        if (form.dataset.mode === 'edit') data.set('_method', 'PUT');
        try {
            const result = await request(form.action, 'POST', data);
            editModal().hide();
            Swal.fire({icon: 'success', title: form.dataset.mode === 'edit' ? 'Database server updated' : 'Database server registered', text: result.message, timer: 1500, showConfirmButton: false});
            setTimeout(() => location.reload(), 600);
        } catch (error) {
            Swal.fire({icon: 'error', title: 'Unable to save database server', text: error.message, confirmButtonColor: '#2f55d4'});
        } finally { saveButton.disabled = false; }
    }, true);
    document.getElementById('discover-button').addEventListener('click', async event => {
        event.preventDefault(); if (!currentServer) return;
        try { const result = await progress(() => request(`${base}/${currentServer.id}/discover`, 'POST')); showDetails(result.server); Swal.close(); } catch (error) { Swal.fire({icon: 'error', title: 'Discovery failed', text: error.message}); }
    });
    document.getElementById('load-sessions').addEventListener('click', async event => {
        event.preventDefault(); if (!currentServer) return;
        const panel = document.getElementById('session-results'); panel.innerHTML = '<span class="text-muted">Loading live sessions…</span>';
        try { const result = await request(`${base}/${currentServer.id}/sessions`); panel.innerHTML = `<pre class="small mb-0">${esc(JSON.stringify(result.sessions, null, 2))}</pre>`; } catch (error) { panel.textContent = error.message; }
    });
    document.getElementById('load-locks').addEventListener('click', async event => {
        event.preventDefault(); if (!currentServer) return;
        const panel = document.getElementById('lock-results'); panel.innerHTML = '<span class="text-muted">Loading lock diagnostics…</span>';
        try { const result = await request(`${base}/${currentServer.id}/locks`); panel.innerHTML = `<pre class="small mb-0">${esc(JSON.stringify(result.locks, null, 2))}</pre>`; } catch (error) { panel.textContent = error.message; }
    });
})();
</script>
