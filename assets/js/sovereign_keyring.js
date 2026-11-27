/**
 * ============================================================================
 * منصة نظم المعلومات — Sovereign Root Keyring Controller
 * Exclusively manages Overwatch credentials, 6-digit PIN, secret slug,
 * idle timeout & fallback policies, plus Keyring self-rotation.
 * ============================================================================
 */
(() => {
    const API = 'api/keyring_api.php';
    const esc = NIS.esc;
    const $ = id => document.getElementById(id);

    const state = {
        keyring: null,
        activeSec: 'overwatch_keys',
        liveSyncStarted: false,
    };

    async function init() {
        NIS.initThemeButton('btn-open-themes');
        bindEvents();
        try {
            const res = await NIS.api(API, 'me');
            if (res.keyring) {
                setKeyring(res.keyring);
                renderSection('overwatch_keys');
            } else {
                setKeyring(null);
            }
            startSync();
        } catch (err) {
            NIS.toast(err.message, 'err');
        }
    }

    function setKeyring(k) {
        state.keyring = k;
        const ok = Boolean(k);
        $('kr-login-view').classList.toggle('hidden', ok);
        $('kr-app-view').classList.toggle('hidden', !ok);
        $('kr-top-badge').classList.toggle('hidden', !ok);
        $('btn-kr-logout').classList.toggle('hidden', !ok);
        if (ok) $('kr-top-badge').textContent = k.full_name || 'Root Keyring';
    }

    function startSync() {
        if (state.liveSyncStarted) return;
        state.liveSyncStarted = true;
        NIS.startLiveSync({
            endpoint: API,
            onData: async (data, changed) => {
                if (state.keyring && !data.authenticated) {
                    setKeyring(null);
                    NIS.toast('انتهت مهلة جلسة بوابة المفاتيح (10 دقائق خمول).', 'info');
                    return;
                }
                if (!state.keyring || !changed || NIS.isModalOrTypingBusy()) return;
                if (state.activeSec === 'custody_logs') {
                    await renderSection('custody_logs', true);
                }
            },
        });
    }

    function bindEvents() {
        $('kr-login-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await NIS.api(API, 'login', {
                    method: 'POST',
                    body: {
                        username: $('kr-user').value.trim(),
                        master_key: $('kr-master').value,
                        passcode: $('kr-passcode').value,
                        pin: $('kr-pin').value.trim(),
                        hw_id: NIS.getHardwareId(),
                    },
                });
                setKeyring(res.keyring);
                renderSection('overwatch_keys');
                NIS.toast('تم فتح خزنة المفاتيح الجذرية بنجاح.', 'ok');
            } catch (err) {
                NIS.toast(err.message, 'err');
            }
        });

        $('btn-kr-logout').addEventListener('click', async () => {
            await NIS.api(API, 'logout', { method: 'POST' });
            setKeyring(null);
        });

        $('btn-kr-mobile-nav').addEventListener('click', () => {
            $('kr-sidebar').classList.toggle('mobile-open');
        });

        document.querySelectorAll('#kr-sidebar .side-nav-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                $('kr-sidebar').classList.remove('mobile-open');
                renderSection(btn.dataset.sec);
            });
        });
    }

    async function renderSection(sec, silent = false) {
        state.activeSec = sec;
        document.querySelectorAll('#kr-sidebar .side-nav-btn').forEach(b => b.classList.toggle('active', b.dataset.sec === sec));
        const main = $('kr-main-content');
        if (!silent) main.innerHTML = '<div class="empty-state">Loading Keyring...</div>';
        try {
            const d = await NIS.api(API, 'status');
            if (sec === 'overwatch_keys') return renderOverwatchKeys(main, d);
            if (sec === 'self_rotate')    return renderSelfRotate(main, d);
            if (sec === 'custody_logs')   return renderCustodyLogs(main, d);
        } catch (err) {
            main.innerHTML = `<div class="empty-state">${esc(err.message)}</div>`;
        }
    }

    function bindCopyButtons(root) {
        root.querySelectorAll('.btn-copy-url').forEach(btn => {
            btn.addEventListener('click', async () => {
                const txt = btn.dataset.copy || '';
                try {
                    await navigator.clipboard?.writeText(txt);
                    NIS.toast('تم النسخ بنجاح.', 'ok');
                } catch {
                    NIS.toast('Copied: ' + txt, 'info');
                }
            });
        });
    }

    function renderOverwatchKeys(main, d) {
        const rec = d.recovery || {};
        const net = d.visitor_net || {};
        const baseUrl = window.location.origin + window.location.pathname.replace(/[^/]*$/, '');
        const slugUrl = baseUrl + 'gate.php?portal=' + (rec.slug_recovery || '');
        const tokUrl  = rec.recovery_token ? (baseUrl + 'gate.php?token=' + rec.recovery_token) : '';

        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>🔑 Sovereign Overwatch Credentials &amp; Policy</h2>
                    <p class="bidi-auto" dir="auto">السلطة الحصرية لتغيير كلمة السر، رمز الـ PIN، الرابط السري، ومهلة جلسة الإشراف الأعلى</p>
                </div>
                <button type="button" class="btn btn-danger btn-sm" id="kr-kill-ov">⚡ Kill Active Overwatch Sessions</button>
            </div>

            <div class="vault-danger-banner">
                <div class="mono-num">
                    <strong>Active Overwatch Epoch:</strong> #${esc(rec.epoch_recovery || '1')} •
                    <strong>Dedicated Password:</strong> ${rec.has_dedicated_pass ? 'SET' : 'FALLBACK'} •
                    <strong>Real IP:</strong> ${esc(net.real_ip || '-')} • <strong>HW/MAC:</strong> ${esc(net.hardware_id || '-')}
                </div>
                <span class="badge badge-warning">CUSTODY LOCKED TO KEYRING</span>
            </div>

            <div class="card card-pad" style="margin-bottom:16px;">
                <div class="flex-between" style="margin-bottom:10px;">
                    <h3 style="margin:0;">Active Sovereign Overwatch Entry Links</h3>
                    ${rec.slug_recovery ? `<a class="btn btn-outline btn-xs" target="_blank" rel="noopener noreferrer" href="${esc('gate.php?portal=' + rec.slug_recovery)}">Open Overwatch ↗</a>` : ''}
                </div>
                <div class="form-row">
                    <div class="secret-url-box">
                        <div class="flex-between"><strong>Plain Slug URL</strong><button type="button" class="btn btn-ghost btn-xs btn-copy-url" data-copy="${esc(slugUrl)}">Copy URL</button></div>
                        <div class="mono-num" style="margin-top:6px;">${esc(slugUrl)}</div>
                    </div>
                    <div class="secret-url-box">
                        <div class="flex-between"><strong>Encrypted Token URL (PTK1)</strong>${tokUrl ? `<button type="button" class="btn btn-ghost btn-xs btn-copy-url" data-copy="${esc(tokUrl)}">Copy Token</button>` : ''}</div>
                        <div class="mono-num" style="margin-top:6px;">${esc(tokUrl || 'Unavailable')}</div>
                    </div>
                </div>
            </div>

            <form id="kr-rec-form" class="card card-pad">
                <div class="flex-between" style="margin-bottom:12px;">
                    <h3 style="margin:0;">Rotate Sovereign Overwatch Credentials &amp; Guardrails</h3>
                    <button type="button" class="btn btn-outline btn-xs" id="kr-rand-ov-slug">🎲 Randomize Overwatch Slug</button>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Overwatch Secret Portal Slug</label>
                        <input type="text" id="kr-ov-slug" class="form-control mono-num" value="${esc(rec.slug_recovery || '')}" required>
                    </div>
                    <div class="form-group">
                        <label>Overwatch Username</label>
                        <input type="text" id="kr-ov-user" class="form-control" value="${esc(rec.recovery_username || '')}" required>
                    </div>
                </div>
                <div class="form-row-3">
                    <div class="form-group">
                        <label>New Dedicated Overwatch Password</label>
                        <input type="password" id="kr-ov-pass" class="form-control" placeholder="Leave blank to keep current...">
                    </div>
                    <div class="form-group">
                        <label>New 6-Digit Security PIN</label>
                        <input type="password" id="kr-ov-pin" class="form-control mono-num" placeholder="Min 6 digits/chars...">
                    </div>
                    <div class="form-group">
                        <label>Session Idle Timeout (Seconds)</label>
                        <input type="number" id="kr-ov-timeout" class="form-control mono-num" min="300" max="7200" value="${Number(rec.recovery_timeout_sec || 1200)}">
                    </div>
                </div>
                <div class="perm-grid" style="margin:12px 0 16px;">
                    <label class="perm-toggle">
                        <input type="checkbox" id="kr-ov-master" ${rec.recovery_allow_master_key ? 'checked' : ''}>
                        <span>Allow Master Root Key as Overwatch 2nd Factor</span>
                    </label>
                    <label class="perm-toggle">
                        <input type="checkbox" id="kr-ov-ceopass" ${rec.recovery_allow_ceo_pass ? 'checked' : ''}>
                        <span>Allow CEO Password Fallback (When No Dedicated Pass)</span>
                    </label>
                    <label class="perm-toggle">
                        <input type="checkbox" id="kr-ov-vpn" ${rec.vpn_block_recovery_portal ? 'checked' : ''}>
                        <span>Enforce Egypt-Only VPN Block on Overwatch Gate</span>
                    </label>
                </div>
                <button type="submit" class="btn btn-primary">Save Overwatch Credentials &amp; Policy</button>
            </form>
        `;

        bindCopyButtons(main);

        main.querySelector('#kr-rand-ov-slug').addEventListener('click', () => {
            const hex = () => Math.random().toString(16).slice(2, 8);
            main.querySelector('#kr-ov-slug').value = 'ov-sovereign-' + hex();
        });

        main.querySelector('#kr-kill-ov').addEventListener('click', async () => {
            if (!confirm('إنهاء جميع جلسات بوابة الإشراف المفتوحة الآن؟')) return;
            try {
                const res = await NIS.api(API, 'kill_recovery_sessions', { method: 'POST' });
                NIS.toast(res.message, 'ok');
                renderSection('overwatch_keys');
            } catch (err) { NIS.toast(err.message, 'err'); }
        });

        main.querySelector('#kr-rec-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await NIS.api(API, 'save_recovery_credentials', {
                    method: 'POST',
                    body: {
                        slug_recovery: main.querySelector('#kr-ov-slug').value.trim(),
                        recovery_username: main.querySelector('#kr-ov-user').value.trim(),
                        new_recovery_password: main.querySelector('#kr-ov-pass').value,
                        new_recovery_pin: main.querySelector('#kr-ov-pin').value.trim(),
                        recovery_timeout_sec: Number(main.querySelector('#kr-ov-timeout').value) || 1200,
                        recovery_allow_master_key: main.querySelector('#kr-ov-master').checked,
                        recovery_allow_ceo_pass: main.querySelector('#kr-ov-ceopass').checked,
                        vpn_block_recovery_portal: main.querySelector('#kr-ov-vpn').checked,
                    },
                });
                NIS.toast(res.message, 'ok');
                renderSection('overwatch_keys');
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    function renderSelfRotate(main, d) {
        const kr = d.keyring || {};
        const baseUrl = window.location.origin + window.location.pathname.replace(/[^/]*$/, '');
        const slugUrl = baseUrl + 'gate.php?portal=' + (kr.slug_keyring || '');

        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>🛡 Keyring Self-Rotation</h2>
                    <p class="bidi-auto" dir="auto">تدوير الرابط السري، اسم المستخدم، رمز المرور (Passcode)، والمفتاح الرئيسي لخزنة المفاتيح</p>
                </div>
            </div>

            <div class="secret-url-box" style="margin-bottom:16px;">
                <div class="flex-between"><strong>Current Root Keyring URL</strong><button type="button" class="btn btn-ghost btn-xs btn-copy-url" data-copy="${esc(slugUrl)}">Copy URL</button></div>
                <div class="mono-num" style="margin-top:6px;">${esc(slugUrl)}</div>
            </div>

            <form id="kr-self-form" class="card card-pad">
                <div class="flex-between" style="margin-bottom:12px;">
                    <h3 style="margin:0;">Rotate Keyring Credentials</h3>
                    <button type="button" class="btn btn-outline btn-xs" id="kr-rand-self-slug">🎲 Randomize Keyring Slug</button>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Keyring Secret Slug</label><input type="text" id="kr-self-slug" class="form-control mono-num" value="${esc(kr.slug_keyring || '')}" required></div>
                    <div class="form-group"><label>Keyring Username</label><input type="text" id="kr-self-user" class="form-control" value="${esc(kr.keyring_username || '')}" required></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>New Keyring Secret Passcode (Min 8 chars)</label><input type="password" id="kr-self-pass" class="form-control" placeholder="Leave blank to keep..."></div>
                    <div class="form-group"><label>New Master Root Key (Min 8 chars)</label><input type="password" id="kr-self-master" class="form-control" placeholder="Leave blank to keep..."></div>
                </div>
                <button type="submit" class="btn btn-primary">Save Keyring Credentials</button>
            </form>
        `;

        bindCopyButtons(main);

        main.querySelector('#kr-rand-self-slug').addEventListener('click', () => {
            const hex = () => Math.random().toString(16).slice(2, 8);
            main.querySelector('#kr-self-slug').value = 'root-kr-' + hex();
        });

        main.querySelector('#kr-self-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await NIS.api(API, 'save_keyring_self', {
                    method: 'POST',
                    body: {
                        slug_keyring: main.querySelector('#kr-self-slug').value.trim(),
                        keyring_username: main.querySelector('#kr-self-user').value.trim(),
                        new_passcode: main.querySelector('#kr-self-pass').value,
                        new_master_key: main.querySelector('#kr-self-master').value,
                    },
                });
                NIS.toast(res.message, 'ok');
                if (res.slug_keyring) {
                    const u = new URL(window.location.href);
                    if (u.searchParams.has('portal')) {
                        u.searchParams.set('portal', res.slug_keyring);
                        window.history.replaceState({}, '', u.toString());
                    }
                }
                renderSection('self_rotate');
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    function renderCustodyLogs(main, d) {
        const events = d.events || [];
        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>👁 Custody &amp; Sovereign Access Audit</h2>
                    <p class="bidi-auto" dir="auto">سجل كامل لكل دخول أو محاولة أو تعديل في المفاتيح</p>
                </div>
                <button type="button" class="btn btn-primary btn-sm" id="kr-ref-logs">↻ Refresh</button>
            </div>
            <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                <thead><tr><th>Time</th><th>Scope</th><th>Event</th><th>Actor</th><th>Real IP</th><th>HW / MAC</th><th>Details</th></tr></thead>
                <tbody>${events.length ? events.map(ev => `
                    <tr>
                        <td data-label="Time" class="mono-num">${esc(ev.created_at)}</td>
                        <td data-label="Scope"><span class="badge badge-warning">${esc((ev.portal || '').toUpperCase())}</span></td>
                        <td data-label="Event" class="mono-num"><strong>${esc(ev.event_type)}</strong></td>
                        <td data-label="Actor">${esc(ev.actor_label)}</td>
                        <td data-label="Real IP" class="mono-num">${esc(ev.real_ip)}</td>
                        <td data-label="HW / MAC" class="mono-num">${esc(ev.hardware_id || '-')}</td>
                        <td data-label="Details" class="mono-num" style="max-width:260px;word-break:break-word;">${esc(ev.details_json)}</td>
                    </tr>
                `).join('') : '<tr><td colspan="7" class="empty-state">No custody events logged yet.</td></tr>'}</tbody>
            </table></div>
        `;
        main.querySelector('#kr-ref-logs').addEventListener('click', () => renderSection('custody_logs'));
    }

    document.addEventListener('DOMContentLoaded', init);
})();
