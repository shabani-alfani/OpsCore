<style>
    .ssh-section{margin-top:4px;padding:18px;border:1px solid #dbe5f4;border-radius:14px;background:#f8fbff}.ssh-section-title{margin:0 0 3px;font-size:14px;font-weight:800;color:#1e3a8a}.ssh-section-help{margin:0 0 16px;color:#64748b;font-size:12px}.connection-choice{display:flex;gap:12px;align-items:center;flex-wrap:wrap}.connection-choice label{display:flex;gap:7px;align-items:center;padding:9px 12px;border:1px solid #d7e1f1;border-radius:9px;background:#fff;font-weight:700;font-size:13px}.ssh-status{display:inline-block;padding:5px 9px;border-radius:999px;font-size:11px;font-weight:800;color:#fff;background:#475569}.ssh-status.UP{background:#15803d}.ssh-status.DOWN,.ssh-status.HOST_KEY_CHANGED{background:#dc2626}.ssh-status.STARTING,.ssh-status.RECONNECTING{background:#d97706}.connection-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.connection-grid .wide{grid-column:1/-1}@media(max-width:767px){.connection-grid{grid-template-columns:1fr}}
</style>
<script>
(() => {
    const form = document.getElementById('database-form');
    const details = document.getElementById('detailsModal');
    const base = '{{ url('/database-monitors') }}';
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const gateways = @json($gateways);
    const managedTunnels = @json($managedTunnels);
    if (!form || !details || document.getElementById('ssh-tunnel-section')) return;
    const row = form.querySelector('.modal-body .row');
    const hostColumn = form.elements.host.closest('.col-md-6');
    hostColumn.insertAdjacentHTML('beforebegin', `
        <div class="col-12"><div class="ssh-section"><h6 class="ssh-section-title">Connection method</h6><p class="ssh-section-help">OpsCore connects directly or opens a backend-managed tunnel through a verified SSH bastion. Browser code never opens SSH or database connections.</p><div class="connection-choice"><label><input type="radio" name="connection_mode" value="DIRECT" checked> Direct connection</label><label><input type="radio" name="connection_mode" value="SSH_TUNNEL"> SSH tunnel / bastion host</label></div></div></div>
        <div class="col-12 ssh-section" id="ssh-tunnel-section" hidden><h6 class="ssh-section-title">SSH tunnel / bastion configuration</h6><p class="ssh-section-help">Credentials are encrypted on the server and never returned to this browser after saving. The local forwarding port is allocated automatically and binds only to 127.0.0.1.</p><div class="connection-grid"><div class="wide"><label class="field-label">Existing SSH gateway (optional)</label><select class="form-select" name="ssh_gateway_id" id="ssh_gateway_id"><option value="">Create a new gateway for this server</option>${gateways.map(gateway => `<option value="${gateway.id}">${gateway.name} — ${gateway.host}:${gateway.port}</option>`).join('')}</select></div><div><label class="field-label">Gateway name</label><input class="form-control" name="ssh_gateway_name" placeholder="Production data centre gateway"></div><div><label class="field-label">Bastion host</label><input class="form-control" name="ssh_host" placeholder="41.59.225.53"></div><div><label class="field-label">SSH port</label><input class="form-control" type="number" name="ssh_port" value="22" min="1" max="65535"></div><div><label class="field-label">SSH username</label><input class="form-control" name="ssh_username" placeholder="opscore_tunnel"></div><div><label class="field-label">Authentication method</label><select class="form-select" name="ssh_authentication_method"><option value="PRIVATE_KEY">SSH private key</option><option value="PASSWORD">SSH password (only if enabled on host)</option></select></div><div><label class="field-label">Keepalive interval (sec)</label><input class="form-control" type="number" name="server_alive_interval" value="60" min="5" max="3600"></div><div><label class="field-label">Keepalive failure count</label><input class="form-control" type="number" name="server_alive_count_max" value="3" min="1" max="20"></div><div><label class="field-label">SSH connection timeout (sec)</label><input class="form-control" type="number" name="ssh_connect_timeout_seconds" value="10" min="1" max="60"></div><div><label class="field-label">Private-key passphrase (optional)</label><input class="form-control" type="password" name="ssh_passphrase" autocomplete="new-password" placeholder="Required only when the private key is encrypted"></div><div class="wide"><label class="field-label">Private key path on OpsCore server (optional)</label><input class="form-control" name="ssh_credential_path" autocomplete="off" placeholder="/home/opscore/.ssh/monitoring_key"><div class="form-text">Enter an absolute path visible to the OpsCore backend, not your computer. The file must be readable by the OpsCore service account. Leave blank to paste the key below or retain the saved credential.</div></div><div class="wide"><label class="field-label">SSH private key or password credential (optional when using a path)</label><textarea class="form-control" name="ssh_credential" rows="3" autocomplete="new-password" placeholder="Paste the SSH private key once, or enter the SSH password if your host supports it."></textarea><div class="form-text">Existing credentials remain encrypted. A new path replaces a saved credential, and a pasted credential replaces a saved path.</div></div></div></div>
    `);
    const section = document.getElementById('ssh-tunnel-section');
    section.querySelector('.connection-grid').insertAdjacentHTML('afterbegin', `<div class="wide"><label class="field-label">Managed Tunnel (recommended)</label><select class="form-select" name="managed_tunnel_id"><option value="">Configure a tunnel specifically for this monitor</option>${managedTunnels.map(tunnel => `<option value="${tunnel.id}">${tunnel.name} — ${tunnel.target_host}:${tunnel.target_port}</option>`).join('')}</select><div class="form-text">Created centrally in Setup → Tunnel Setup. Selecting one reuses its gateway, host-key trust, and forwarding settings.</div></div>`);
    form.elements.managed_tunnel_id.addEventListener('change', event => {
        const tunnel = managedTunnels.find(item => String(item.id) === event.target.value);
        if (!tunnel) return;
        form.elements.host.value = tunnel.target_host;
        form.elements.port.value = tunnel.target_port;
        form.elements.engine.value = tunnel.database_engine || tunnel.service_type;
        form.elements.ssh_gateway_id.value = tunnel.ssh_gateway_id;
    });
    const hostLabel = form.elements.host.closest('[class*="col-"]').querySelector('.field-label');
    const portLabel = form.elements.port.closest('[class*="col-"]').querySelector('.field-label');
    const setMode = mode => {
        const ssh = mode === 'SSH_TUNNEL';
        section.hidden = !ssh;
        hostLabel.textContent = ssh ? 'Private database host' : 'Host';
        portLabel.textContent = ssh ? 'Private database port' : 'Port';
        document.getElementById('test-connection').hidden = ssh;
        document.getElementById('test-ssh-jumper').hidden = !ssh;
        document.getElementById('database-submit').innerHTML = ssh ? '<i class="fas fa-save me-1"></i>Save SSH configuration' : '<i class="fas fa-save me-1"></i>Save Database Server';
    };
    form.querySelectorAll('[name="connection_mode"]').forEach(input => input.addEventListener('change', () => setMode(input.value)));
    document.getElementById('test-ssh-jumper').addEventListener('click', async () => {
        const button = document.getElementById('test-ssh-jumper');
        const formData = new FormData(form);
        const payload = Object.fromEntries(formData.entries());
        delete payload._token;
        delete payload.password;
        delete payload.connection_mode;
        button.disabled = true;
        button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Testing SSH Jumper…';
        Swal.fire({title:'Testing SSH jumper…',text:'OpsCore is checking the bastion securely on the backend.',showConfirmButton:false,allowOutsideClick:false,didOpen:()=>Swal.showLoading()});
        try {
            const response = await fetch('{{ route('database-monitors.test-ssh') }}', {method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':token},body:JSON.stringify(payload)});
            const result = await response.json();
            if (!response.ok) {
                const error = new Error(Object.values(result.errors || {}).flat().join(' ') || result.message || 'SSH jumper test failed.');
                error.failureCode = result.result?.failure_code || null;
                throw error;
            }
            Swal.fire({icon:'success',title:'SSH jumper is reachable',html:`${escape(result.message)}<br><b>Latency:</b> ${escape(result.result.latency_ms)} ms<br><small>Save the gateway, then inspect and trust its host-key fingerprint before starting monitoring.</small>`,confirmButtonColor:'#1769ed'});
        } catch (error) {
            Swal.fire({icon:'error',title:'SSH jumper test failed',html:`${error.failureCode ? `<p class="mb-2"><b>Code:</b> ${escape(error.failureCode)}</p>` : ''}<p class="mb-0">${escape(error.message)}</p>`,confirmButtonColor:'#1769ed'});
        } finally {
            button.disabled = false;
            button.innerHTML = '<i class="fas fa-shield-halved me-1"></i>Test SSH Jumper';
        }
    });
    form.addEventListener('database-server-loaded', event => {
        const server = event.detail;
        const mode = server.connection_mode || 'DIRECT';
        form.querySelector(`[name="connection_mode"][value="${mode}"]`).checked = true;
        if (server.tunnel) {
            form.elements.managed_tunnel_id.value = server.managed_tunnel_id || '';
            form.elements.ssh_gateway_id.value = server.tunnel.gateway?.id || '';
            if (server.tunnel.gateway?.authentication_method) form.elements.ssh_authentication_method.value = server.tunnel.gateway.authentication_method;
            form.elements.server_alive_interval.value = server.tunnel.server_alive_interval || 60;
            form.elements.server_alive_count_max.value = server.tunnel.server_alive_count_max || 3;
            form.elements.ssh_connect_timeout_seconds.value = server.tunnel.connect_timeout_seconds || 10;
            form.elements.ssh_credential.value = '';
            form.elements.ssh_credential.placeholder = 'Configured securely — paste a replacement only when changing the credential.';
            form.elements.ssh_credential_path.value = '';
            form.elements.ssh_credential_path.placeholder = 'Configured securely — enter a replacement path only when changing the key.';
        }
        setMode(mode);
    });
    setMode('DIRECT');

    const tabs = details.querySelector('.tabs');
    const tabContent = details.querySelector('.tab-content');
    tabs.insertAdjacentHTML('beforeend', '<li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#connection">Connection</button></li>');
    tabContent.insertAdjacentHTML('beforeend', '<div class="tab-pane fade" id="connection"><div id="ssh-connection-details" class="connection-grid"></div></div>');
    const escape = value => String(value ?? '—').replace(/[&<>"']/g, character => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[character]));
    const badge = state => `<span class="ssh-status ${escape(state)}">${escape(state)}</span>`;
    details.addEventListener('database-server-details', event => {
        const server = event.detail;
        const tunnel = server.tunnel;
        const panel = document.getElementById('ssh-connection-details');
        if (!tunnel) { panel.innerHTML = `<div class="wide"><h6>Direct connection</h6><p class="text-muted mb-0">OpsCore connects directly to ${escape(server.host)}:${escape(server.port)}. No SSH tunnel is configured.</p></div>`; return; }
        const gateway = tunnel.gateway || {};
        panel.dataset.serverId = server.id;
        panel.innerHTML = `<div><small>Connection method</small><strong>SSH tunnel</strong></div><div><small>SSH tunnel status</small><strong>${badge(tunnel.current_state)}</strong></div><div><small>Bastion</small><strong>${escape(gateway.name)}<br><span class="text-muted">${escape(gateway.host)}:${escape(gateway.port)}</span></strong></div><div><small>Private target</small><strong>${escape(tunnel.remote_db_host)}:${escape(tunnel.remote_db_port)}</strong></div><div><small>Local forward</small><strong>127.0.0.1:${escape(tunnel.local_port || 'Allocated by manager')}</strong></div><div><small>Last SSH check</small><strong>${escape(tunnel.last_checked_at || 'Never')}</strong></div><div><small>Host key</small><strong>${gateway.host_key_fingerprint ? `${escape(gateway.host_key_fingerprint)} ${gateway.host_key_verified_at ? '✓ Verified' : 'Pending trust'}` : 'Not inspected'}</strong></div><div class="wide d-flex flex-wrap gap-2 mt-2"><button class="btn btn-outline-info btn-sm" data-ssh-action="inspect"><i class="fas fa-fingerprint me-1"></i>Inspect host key</button><button class="btn btn-outline-primary btn-sm" data-ssh-action="test"><i class="fas fa-plug me-1"></i>Test SSH</button><button class="btn btn-outline-success btn-sm" data-ssh-action="test-database"><i class="fas fa-database me-1"></i>Test database through tunnel</button><button class="btn btn-outline-success btn-sm" data-ssh-action="start"><i class="fas fa-play me-1"></i>Start tunnel</button><button class="btn btn-outline-warning btn-sm" data-ssh-action="restart"><i class="fas fa-rotate me-1"></i>Restart tunnel</button><button class="btn btn-outline-danger btn-sm" data-ssh-action="stop"><i class="fas fa-stop me-1"></i>Stop tunnel</button></div>${tunnel.last_error_code ? `<div class="wide text-danger small mt-2"><b>${escape(tunnel.last_error_code)}</b>: ${escape(tunnel.last_error_message)}</div>` : ''}`;
    });
    const api = async (url, body = null) => {
        const headers = {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token};
        if (body) headers['Content-Type'] = 'application/json';
        const response = await fetch(url, {method: 'POST', headers, body: body ? JSON.stringify(body) : null});
        const payload = await response.json();
        if (!response.ok) throw new Error(Object.values(payload.errors || {}).flat().join(' ') || payload.message || 'SSH operation failed.');
        return payload;
    };
    document.getElementById('ssh-connection-details').addEventListener('click', async event => {
        const button = event.target.closest('[data-ssh-action]'); if (!button) return;
        const id = event.currentTarget.dataset.serverId; if (!id) return;
        const action = button.dataset.sshAction;
        try {
            if (action === 'inspect') {
                Swal.fire({title:'Inspecting SSH host key…',showConfirmButton:false,allowOutsideClick:false,didOpen:()=>Swal.showLoading()});
                const result = await api(`${base}/${id}/ssh/host-key`);
                const trust = await Swal.fire({icon:'info',title:'SSH host key fingerprint',html:`<p class="mb-1"><b>${escape(result.host_key.type)}</b></p><code>${escape(result.host_key.fingerprint)}</code><p class="text-muted mt-3 mb-0">Verify this fingerprint with the bastion administrator before trusting it.</p>`,showCancelButton:!result.host_key.verified,confirmButtonText:result.host_key.verified?'Verified':'Trust this fingerprint',confirmButtonColor:'#1769ed'});
                if (trust.isConfirmed && !result.host_key.verified) { const trusted = await api(`${base}/${id}/ssh/host-key/trust`, {fingerprint: result.host_key.fingerprint}); Swal.fire({icon:'success',title:'Host key trusted',text:trusted.message}); }
                return;
            }
            if (action === 'test' || action === 'test-database') {
                Swal.fire({title:action === 'test' ? 'Testing SSH connection…' : 'Testing database through tunnel…',text:'OpsCore is performing this securely on the backend.',showConfirmButton:false,allowOutsideClick:false,didOpen:()=>Swal.showLoading()});
                const result = await api(`${base}/${id}/ssh/${action === 'test' ? 'test' : 'test-database'}`);
                Swal.fire({icon:'success',title:result.message,html:action === 'test' ? `<b>Latency:</b> ${escape(result.result.latency_ms)} ms` : `<b>Engine version:</b> ${escape(result.result.server_version)}<br><b>Latency:</b> ${escape(result.result.connection_latency_ms)} ms`});
                return;
            }
            const result = await api(`${base}/${id}/ssh/control`, {action});
            Swal.fire({icon:'success',title:'Tunnel request accepted',text:result.message});
        } catch (error) { Swal.fire({icon:'error',title:'SSH operation failed',text:error.message}); }
    });
})();
</script>
