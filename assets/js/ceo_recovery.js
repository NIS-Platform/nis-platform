/**
 * ============================================================================
 * منصة نظم المعلومات — Sovereign Overwatch, Entity Mover & DB Seal Controller
 * ============================================================================
 */
(() => {
    const API = 'api/recovery_api.php';
    const esc = NIS.esc;
    const $ = id => document.getElementById(id);

    const state = {
        vault: null,
        activeSec: 'overwatch',
        eventFilter: 'all',
        moverTab: 'students',
        moverQ: '',
        moverGroup: 0,
        moverStatus: '',
        dbTable: 'edu_settings',
        dbRawMode: false,
        liveSyncStarted: false,
    };

    async function init() {
        NIS.initThemeButton('btn-open-themes');
        bindEvents();
        try {
            const res = await NIS.api(API, 'me');
            if (res.vault) {
                setVault(res.vault);
                renderSection('overwatch');
            } else {
                setVault(null);
            }
            startVaultLiveSync();
        } catch (err) {
            NIS.toast(err.message, 'err');
        }
    }

    function setVault(v) {
        state.vault = v;
        const ok = Boolean(v);
        $('vault-login-view').classList.toggle('hidden', ok);
        $('vault-app-view').classList.toggle('hidden', !ok);
        $('vault-top-badge').classList.toggle('hidden', !ok);
        $('btn-vault-logout').classList.toggle('hidden', !ok);
        if (ok) $('vault-top-badge').textContent = v.full_name || 'Sovereign Active';
    }

    function startVaultLiveSync() {
        if (state.liveSyncStarted) return;
        state.liveSyncStarted = true;
        NIS.startLiveSync({
            endpoint: API,
            onData: async (data, changed) => {
                if (state.vault && !data.authenticated) {
                    setVault(null);
                    NIS.toast('انتهت مهلة الجلسة أو تم تدوير المفاتيح.', 'info');
                    return;
                }
                if (!state.vault || !changed || NIS.isModalOrTypingBusy()) return;
                if (state.activeSec === 'overwatch' || state.activeSec === 'forensics' || state.activeSec === 'firewall') {
                    await renderSection(state.activeSec, true);
                }
            },
        });
    }

    function bindEvents() {
        $('vault-login-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await NIS.api(API, 'login', {
                    method: 'POST',
                    body: {
                        username: $('rec-user').value.trim(),
                        secret: $('rec-secret').value,
                        pin: $('rec-pin').value.trim(),
                        hw_id: NIS.getHardwareId(),
                    },
                });
                setVault(res.vault);
                renderSection('overwatch');
                NIS.toast('تم الدخول إلى مركز الإشراف الأعلى (3FA Verified).', 'ok');
            } catch (err) {
                NIS.toast(err.message, 'err');
            }
        });

        $('btn-vault-logout').addEventListener('click', async () => {
            await NIS.api(API, 'logout', { method: 'POST' });
            setVault(null);
        });

        $('btn-vault-mobile-nav').addEventListener('click', () => {
            $('vault-sidebar').classList.toggle('mobile-open');
        });

        document.querySelectorAll('#vault-sidebar .side-nav-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                $('vault-sidebar').classList.remove('mobile-open');
                renderSection(btn.dataset.sec);
            });
        });
    }

    async function renderSection(sec, silent = false) {
        state.activeSec = sec;
        document.querySelectorAll('#vault-sidebar .side-nav-btn').forEach(b => b.classList.toggle('active', b.dataset.sec === sec));
        const main = $('vault-main-content');
        if (!silent) main.innerHTML = '<div class="empty-state">Loading Sovereign Overwatch...</div>';

        try {
            if (sec === 'overwatch')    return await renderOverwatch(main);
            if (sec === 'forensics')    return await renderForensics(main);
            if (sec === 'portal_mover') return await renderPortalMover(main);
            if (sec === 'db_control')   return await renderDbControl(main);
            if (sec === 'firewall')     return await renderFirewall(main);
            if (sec === 'killswitch')   return await renderKillSwitches(main);
            if (sec === 'recovery')     return await renderSubordinateAuth(main);
            if (sec === 'integrity')    return await renderIntegrity(main);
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
                    NIS.toast('تم النسخ إلى الحافظة بنجاح.', 'ok');
                } catch {
                    NIS.toast('Copied: ' + txt, 'info');
                }
            });
        });
    }

    function sevBadge(sev) {
        if (sev === 'critical') return 'badge-danger';
        if (sev === 'warn') return 'badge-warning';
        return 'badge-info';
    }

    // =========================================================================
    // 1) Omniscient Live Overwatch, Crypto Telemetry & 1-Click Portal Jump
    // =========================================================================
    async function renderOverwatch(main) {
        const d = await NIS.api(API, 'overwatch');
        const k = d.kpis || {};
        const seal = d.db_seal || { mode: 'open', locked_portals: [] };
        const net = d.visitor_net || {};
        const slugs = d.slugs || {};
        const tok = d.portal_tokens || {};
        const cr = d.crypto || {};
        const ch = d.charts || {};
        const r = d.jump_rosters || {};
        const baseUrl = window.location.origin + window.location.pathname.replace(/[^/]*$/, '');
        const sealClass = seal.mode === 'closed' ? 'seal-closed' : (seal.mode === 'readonly' || (seal.locked_portals || []).length ? 'seal-readonly' : '');

        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>🌐 Live All-Portal Overwatch &amp; Instant Jump</h2>
                    <p class="bidi-auto" dir="auto">رؤية شاملة وحية لجميع البوابات، حالة التشفير (AES-256-GCM)، والقفز المباشر لأي حساب بضغطة واحدة</p>
                </div>
                <div class="flex-gap">
                    <span class="crypto-status-pill"><span class="live-dot"></span> ${esc(cr.db_cipher || 'AES-256-GCM')} + ${esc(cr.wire_cipher || 'HMAC-SHA256')}</span>
                    <button type="button" class="btn btn-primary btn-sm" id="ov-ref">↻ Refresh Overwatch</button>
                </div>
            </div>

            <div class="seal-status-card ${sealClass}">
                <div class="flex-between" style="gap:10px;flex-wrap:wrap;">
                    <div>
                        <strong>Database Seal State:</strong>
                        <span class="badge ${seal.mode === 'closed' ? 'badge-danger' : (seal.mode === 'readonly' ? 'badge-warning' : 'badge-success')}">${esc((seal.mode || 'open').toUpperCase())}</span>
                        ${(seal.locked_portals || []).length ? `<span class="badge badge-warning">Locked Portals: ${esc(seal.locked_portals.join(', '))}</span>` : ''}
                        <div class="form-hint mono-num" style="margin-top:4px;">Operator Real IP: ${esc(net.real_ip || '-')} • HW/MAC: ${esc(net.hardware_id || '-')}</div>
                    </div>
                    <div class="flex-gap">
                        ${seal.mode !== 'open' ? '<button type="button" class="btn btn-success btn-xs" id="ov-quick-reopen">🔓 Re-Open DB Now</button>' : '<button type="button" class="btn btn-danger btn-xs" id="ov-quick-close">🔒 Close Database Now</button>'}
                        <button type="button" class="btn btn-outline btn-xs" id="ov-go-db">Manage DB Seal →</button>
                    </div>
                </div>
            </div>

            <div class="kpi-grid">
                <div class="kpi-card"><small>Students</small><strong class="mono-num">${k.students_total || 0}</strong><div class="kpi-sub">Active ${k.students_active || 0} • Muted ${k.students_muted || 0} • Banned ${k.students_banned || 0}</div></div>
                <div class="kpi-card"><small>Staff &amp; Cohorts</small><strong class="mono-num">${k.teachers_total || 0}T • ${k.leaders_total || 0}L</strong><div class="kpi-sub">${k.groups_total || 0} Groups</div></div>
                <div class="kpi-card"><small>Curriculum</small><strong class="mono-num">${k.subjects_open || 0} / ${k.subjects_draft || 0}</strong><div class="kpi-sub">${k.lectures_total || 0} Lectures • ${k.quizzes_total || 0} Quizzes</div></div>
                <div class="kpi-card"><small>Engagement</small><strong class="mono-num">${k.attempts_total || 0} / ${k.comments_total || 0}</strong><div class="kpi-sub">Quiz Attempts • Comments • ${k.messages_total || 0} Msgs</div></div>
                <div class="kpi-card"><small>CEO Gate &amp; Auth</small><strong class="mono-num">${k.ceo_visits || 0}</strong><div class="kpi-sub" style="color:var(--danger);">Failed Auths: ${k.failed_auths || 0}</div></div>
                <div class="kpi-card"><small>WAF &amp; Firewall</small><strong class="mono-num" style="color:var(--danger);">${k.active_bans || 0} Bans</strong><div class="kpi-sub">WAF: ${k.waf_blocks || 0} • VPN: ${k.vpn_blocks || 0} • Ext: ${k.ext_alerts || 0}</div></div>
            </div>

            <div class="bento-grid">
                <div class="chart-card bento-span-4">
                    <div class="chart-head"><div><h4>Platform Activity</h4><small>Entities across all portals</small></div></div>
                    <div class="chart-canvas" id="ov-chart-activity"></div>
                </div>
                <div class="chart-card bento-span-4">
                    <div class="chart-head"><div><h4>Cohort Enrollment</h4><small>Students per study group</small></div></div>
                    <div class="chart-canvas" id="ov-chart-groups"></div>
                </div>
                <div class="chart-card bento-span-4">
                    <div class="chart-head"><div><h4>Security &amp; WAF Telemetry</h4><small>Blocks &amp; failed logins</small></div></div>
                    <div class="chart-canvas" id="ov-chart-security"></div>
                </div>
            </div>

            <div class="card card-pad" style="margin-bottom:18px;">
                <h3 style="margin:0 0 12px;">⚡ Instant Cross-Portal Impersonation Jump (فتح أي بوابة فوراً)</h3>
                <div class="jump-grid">
                    <div class="jump-card">
                        <strong>👑 CEO Portal</strong>
                        <small class="form-hint">Enter CEO Command Center directly with fresh authenticated session.</small>
                        <button type="button" class="btn btn-primary btn-sm" id="jump-ceo-btn">Open as CEO ↗</button>
                    </div>
                    <div class="jump-card">
                        <strong>👨‍🏫 Teacher Portal</strong>
                        <select id="jump-tch-sel" class="form-control">
                            ${(r.teachers || []).map(t => `<option value="${t.id}">${esc(t.full_name)} (@${esc(t.username)})${t.is_active == 1 ? '' : ' [Disabled]'}</option>`).join('') || '<option value="0">No teachers</option>'}
                        </select>
                        <button type="button" class="btn btn-primary btn-sm" id="jump-tch-btn">Open as Teacher ↗</button>
                    </div>
                    <div class="jump-card">
                        <strong>🧭 Group Leader Portal</strong>
                        <select id="jump-ldr-sel" class="form-control">
                            ${(r.leaders || []).map(l => `<option value="${l.id}">${esc(l.full_name)} (@${esc(l.username)})${l.is_active == 1 ? '' : ' [Disabled]'}</option>`).join('') || '<option value="0">No leaders</option>'}
                        </select>
                        <button type="button" class="btn btn-primary btn-sm" id="jump-ldr-btn">Open as Leader ↗</button>
                    </div>
                    <div class="jump-card">
                        <strong>🎓 Student Portal</strong>
                        <select id="jump-stu-sel" class="form-control">
                            ${(r.students || []).map(s => `<option value="${s.id}">${esc(s.student_code)} — ${esc(s.full_name)} (${esc(s.group_code)})</option>`).join('') || '<option value="0">No students</option>'}
                        </select>
                        <input type="text" id="jump-stu-code" class="form-control mono-num" placeholder="Or type student code...">
                        <button type="button" class="btn btn-primary btn-sm" id="jump-stu-btn">Open as Student ↗</button>
                    </div>
                </div>
            </div>

            <div class="card card-pad">
                <h3 style="margin:0 0 12px;">🔐 Encrypted Entry Tokens (PTK1) &amp; Portal Links</h3>
                <div class="form-row">
                    ${['ceo', 'teacher', 'leader', 'sovereign'].map(p => `
                        <div class="secret-url-box">
                            <div class="flex-between"><strong>${esc(p.toUpperCase())}</strong><button type="button" class="btn btn-ghost btn-xs btn-copy-url" data-copy="${esc(baseUrl + 'gate.php?portal=' + (slugs[p] || ''))}">Copy Slug</button></div>
                            <div class="mono-num" style="margin-top:4px;font-size:0.77rem;">${esc(baseUrl + 'gate.php?portal=' + (slugs[p] || ''))}</div>
                            ${tok[p] ? `<div class="flex-between" style="margin-top:6px;gap:6px;"><span class="mono-num" style="font-size:0.69rem;color:var(--primary);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">gate.php?token=${esc(tok[p])}</span><button type="button" class="btn btn-outline btn-xs btn-copy-url" data-copy="${esc(baseUrl + 'gate.php?token=' + tok[p])}">Copy PTK1</button></div>` : ''}
                        </div>
                    `).join('')}
                </div>
            </div>
        `;

        if (window.NISCharts) {
            NISCharts.bar('ov-chart-activity', { items: ch.portal_activity || [] });
            NISCharts.bar('ov-chart-groups', { items: ch.groups_breakdown || [], color: 'var(--success)' });
            NISCharts.donut('ov-chart-security', {
                centerLabel: 'Events',
                centerValue: k.sec_events || 0,
                segments: ch.security_breakdown || [],
            });
        }
        bindCopyButtons(main);

        main.querySelector('#ov-ref').addEventListener('click', () => renderOverwatch(main));
        main.querySelector('#ov-go-db').addEventListener('click', () => renderSection('db_control'));
        main.querySelector('#ov-quick-reopen')?.addEventListener('click', async () => {
            const res = await NIS.api(API, 'db_seal_set', { method: 'POST', body: { mode: 'open', locked_portals: [] } });
            NIS.toast(res.message, 'ok');
            renderOverwatch(main);
        });
        main.querySelector('#ov-quick-close')?.addEventListener('click', async () => {
            if (!confirm('إغلاق قاعدة البيانات فوراً وإيقاف بوابات الطلاب والمدرسين والقادة والـ CEO؟')) return;
            const res = await NIS.api(API, 'db_seal_set', { method: 'POST', body: { mode: 'closed', locked_portals: [] } });
            NIS.toast(res.message, 'ok');
            renderOverwatch(main);
        });

        const jumpTo = async (target, id, studentCode = '') => {
            try {
                const payload = { target_portal: target, target_id: Number(id || 0) };
                if (studentCode) {
                    payload.student_code = studentCode;
                    payload.target_id = 0;
                }
                const res = await NIS.api(API, 'impersonate_portal', { method: 'POST', body: payload });
                NIS.toast('Opening ' + res.label + '...', 'ok');
                if (res.redirect_url) window.open(res.redirect_url, '_blank', 'noopener,noreferrer');
            } catch (err) { NIS.toast(err.message, 'err'); }
        };
        main.querySelector('#jump-ceo-btn').addEventListener('click', () => jumpTo('ceo', 0));
        main.querySelector('#jump-tch-btn').addEventListener('click', () => jumpTo('teacher', main.querySelector('#jump-tch-sel').value));
        main.querySelector('#jump-ldr-btn').addEventListener('click', () => jumpTo('leader', main.querySelector('#jump-ldr-sel').value));
        main.querySelector('#jump-stu-btn').addEventListener('click', () => jumpTo('student', main.querySelector('#jump-stu-sel').value, main.querySelector('#jump-stu-code').value.trim()));
    }

    // =========================================================================
    // 2) All-Portal Intrusion Radar & Global Audit Trail
    // =========================================================================
    async function renderForensics(main) {
        const d = await NIS.api(API, 'forensics', { params: { filter: state.eventFilter } });
        const k = d.kpis || {};
        const events = d.events || [];
        const audits = d.audit_logs || [];
        const filters = [
            ['all', 'All Events'],
            ['ceo', 'CEO Visits & Logins'],
            ['logins', 'All Auth Logins'],
            ['failed', 'Failed Auth'],
            ['vpn', 'VPN & IP Bans'],
            ['waf', 'WAF Attacks'],
            ['ext', 'Extensions'],
            ['probes', 'Slug Probes'],
        ];

        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>👁 All-Portal Security Radar &amp; Global Audit</h2>
                    <p class="bidi-auto" dir="auto">متابعة حية لكل من دخل لأي بوابة، محاولات الاختراق، Real IP وبصمة الجهاز وسجلات الأوديت المفكوكة التشفير</p>
                </div>
                <button type="button" class="btn btn-primary btn-sm" id="rec-ref-ev">↻ Refresh Radar</button>
            </div>

            <div class="kpi-grid">
                <div class="kpi-card"><small>CEO Gate Visits</small><strong class="mono-num">${k.ceo_visits || 0}</strong></div>
                <div class="kpi-card"><small>CEO Logins OK</small><strong class="mono-num" style="color:var(--success);">${k.ceo_logins_ok || 0}</strong></div>
                <div class="kpi-card"><small>Failed Logins</small><strong class="mono-num" style="color:var(--danger);">${k.ceo_logins_fail || 0}</strong></div>
                <div class="kpi-card"><small>VPN / WAF Blocks</small><strong class="mono-num" style="color:var(--warning);">${(k.vpn_blocks || 0) + (k.waf_blocks || 0)}</strong></div>
                <div class="kpi-card"><small>Active Bans</small><strong class="mono-num" style="color:var(--danger);">${k.active_bans || 0}</strong></div>
            </div>

            <div class="flex-gap" style="margin-bottom:14px;">
                ${filters.map(([val, lbl]) => `
                    <button type="button" class="btn ${state.eventFilter === val ? 'btn-primary' : 'btn-outline'} btn-xs btn-ev-flt" data-f="${val}">${lbl}</button>
                `).join('')}
            </div>

            <div class="card card-pad" style="margin-bottom:18px;">
                <h3 style="margin:0 0 12px;">Security Events (${events.length})</h3>
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>Time</th><th>Event</th><th>Portal</th><th>Actor</th><th>Real IP / Country</th><th>HW / MAC</th><th>Details</th><th>Action</th></tr></thead>
                    <tbody>${events.length ? events.map(ev => `
                        <tr>
                            <td data-label="Time" class="mono-num">${esc(ev.created_at)}</td>
                            <td data-label="Event"><span class="badge ${sevBadge(ev.severity)}">${esc(ev.event_type)}</span></td>
                            <td data-label="Portal"><span class="badge badge-muted">${esc(ev.portal)}</span></td>
                            <td data-label="Actor" class="bidi-auto" dir="auto">${esc(ev.actor_label)}</td>
                            <td data-label="Real IP / Country" class="mono-num"><strong>${esc(ev.real_ip)}</strong> <span class="badge badge-muted">${esc(ev.country_code || '-')}</span></td>
                            <td data-label="HW / MAC" class="mono-num">${esc(ev.hardware_id || '-')}</td>
                            <td data-label="Details" style="max-width:250px;word-break:break-word;"><div>${esc(ev.device_label)}</div><small class="form-hint mono-num">${esc(ev.details_json)}</small></td>
                            <td data-label="Action"><button type="button" class="btn btn-danger btn-xs btn-quick-ban" data-ip="${esc(ev.real_ip)}" data-hw="${esc(ev.hardware_id || '')}">🚫 Ban IP</button></td>
                        </tr>
                    `).join('') : '<tr><td colspan="8" class="empty-state">No events matching filter.</td></tr>'}</tbody>
                </table></div>
            </div>

            <div class="card card-pad">
                <h3 style="margin:0 0 12px;">Complete Cross-Portal Audit Log (Including Sovereign Actions)</h3>
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>Time</th><th>Role</th><th>Actor</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
                    <tbody>${audits.map(l => `
                        <tr>
                            <td data-label="Time" class="mono-num">${esc(l.created_at)}</td>
                            <td data-label="Role"><span class="badge badge-primary">${esc((l.actor_role || '').toUpperCase())}</span></td>
                            <td data-label="Actor" class="bidi-auto" dir="auto">${esc(l.actor_name)}</td>
                            <td data-label="Action" class="mono-num"><strong>${esc(l.action)}</strong></td>
                            <td data-label="Details" class="mono-num" style="max-width:280px;word-break:break-word;">${esc(l.details_json)}</td>
                            <td data-label="IP" class="mono-num">${esc(l.ip_address)}</td>
                        </tr>
                    `).join('')}</tbody>
                </table></div>
            </div>
        `;

        main.querySelector('#rec-ref-ev').addEventListener('click', () => renderForensics(main));
        main.querySelectorAll('.btn-ev-flt').forEach(b => b.addEventListener('click', () => {
            state.eventFilter = b.dataset.f;
            renderForensics(main);
        }));
        main.querySelectorAll('.btn-quick-ban').forEach(b => b.addEventListener('click', async () => {
            const ip = b.dataset.ip;
            if (!ip || !confirm(`حظر العنوان ${ip} على جميع البوابات؟`)) return;
            try {
                const res = await NIS.api(API, 'ban_ip', { method: 'POST', body: { ip, reason: 'Banned from Sovereign Radar', duration_min: 1440, hw_id: b.dataset.hw || '' } });
                NIS.toast(res.message, 'ok');
                renderForensics(main);
            } catch (err) { NIS.toast(err.message, 'err'); }
        }));
    }

    // =========================================================================
    // 3) Universal People, Curriculum & Communications Mover
    // =========================================================================
    async function renderPortalMover(main) {
        const d = await NIS.api(API, 'mover_snapshot', {
            params: { q: state.moverQ, group_id: state.moverGroup, status: state.moverStatus },
        });
        const tabs = [
            ['students', `🎓 Students (${d.students_total || 0})`],
            ['staff', `👔 Teachers & Leaders (${(d.teachers || []).length + (d.leaders || []).length})`],
            ['curriculum', `📚 Subjects, Sections & Lectures`],
            ['comms', `💬 Chats & Comments (${(d.messages || []).length + (d.comments || []).length})`],
        ];

        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>🔀 Universal Entity &amp; Course Mover</h2>
                    <p class="bidi-auto" dir="auto">نقل الطلاب بين المجموعات فردياً أو جماعياً، تعديل الحالات، نقل السكاشن والمحاضرات، والسيطرة الكاملة على المحادثات</p>
                </div>
                <button type="button" class="btn btn-primary btn-sm" id="mv-refresh">↻ Refresh Snapshot</button>
            </div>
            <div class="mover-tabs">
                ${tabs.map(([id, lbl]) => `<button type="button" class="btn ${state.moverTab === id ? 'btn-primary' : 'btn-outline'} btn-sm mv-tab-btn" data-t="${id}">${lbl}</button>`).join('')}
            </div>
            <div id="mv-pane"></div>
        `;

        main.querySelector('#mv-refresh').addEventListener('click', () => renderPortalMover(main));
        main.querySelectorAll('.mv-tab-btn').forEach(b => b.addEventListener('click', () => {
            state.moverTab = b.dataset.t;
            renderPortalMover(main);
        }));

        const pane = main.querySelector('#mv-pane');
        if (state.moverTab === 'students')   renderMoverStudents(pane, d, main);
        if (state.moverTab === 'staff')      renderMoverStaff(pane, d, main);
        if (state.moverTab === 'curriculum') renderMoverCurriculum(pane, d, main);
        if (state.moverTab === 'comms')      renderMoverComms(pane, d, main);
    }

    function renderMoverStudents(pane, d, root) {
        const groups = d.groups || [];
        const students = d.students || [];
        pane.innerHTML = `
            <div class="card card-pad" style="margin-bottom:14px;">
                <form id="mv-stu-flt" class="flex-gap" style="margin-bottom:12px;">
                    <input type="text" id="mv-q" class="form-control bidi-auto" dir="auto" placeholder="Search name or code..." value="${esc(state.moverQ)}" style="min-width:200px;flex:1;">
                    <select id="mv-g" class="form-control" style="width:auto;">
                        <option value="0">All Groups</option>
                        ${groups.map(g => `<option value="${g.id}" ${Number(state.moverGroup) === Number(g.id) ? 'selected' : ''}>${esc(g.group_code)} (${g.student_count})</option>`).join('')}
                    </select>
                    <select id="mv-st" class="form-control" style="width:auto;">
                        <option value="">All Status</option>
                        <option value="active" ${state.moverStatus === 'active' ? 'selected' : ''}>Active</option>
                        <option value="muted" ${state.moverStatus === 'muted' ? 'selected' : ''}>Muted</option>
                        <option value="banned" ${state.moverStatus === 'banned' ? 'selected' : ''}>Banned</option>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                </form>

                <div class="flex-gap" style="padding-top:10px;border-top:1px dashed var(--border);">
                    <strong>Bulk Move Selected:</strong>
                    <select id="mv-bulk-g" class="form-control" style="width:auto;">
                        ${groups.map(g => `<option value="${g.id}">${esc(g.group_code)} — ${esc(g.group_name)}</option>`).join('')}
                    </select>
                    <button type="button" class="btn btn-accent btn-sm" id="mv-bulk-go">Move Selected to Group</button>
                    <button type="button" class="btn btn-outline btn-xs" id="mv-new-grp">+ New Study Group</button>
                </div>
            </div>

            <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                <thead><tr><th><input type="checkbox" id="mv-sel-all"></th><th>Code</th><th>Student</th><th>Group</th><th>Status / Devices</th><th>Quick Move &amp; Actions</th></tr></thead>
                <tbody>${students.map(s => `
                    <tr>
                        <td data-label="Select"><input type="checkbox" class="mv-stu-cb" value="${s.id}"></td>
                        <td data-label="Code" class="mono-num"><strong>${esc(s.student_code)}</strong></td>
                        <td data-label="Student" class="bidi-auto" dir="auto">${esc(s.full_name)}</td>
                        <td data-label="Group"><span class="badge badge-primary">${esc(s.group_code)}</span></td>
                        <td data-label="Status / Devices"><span class="badge ${s.status === 'active' ? 'badge-success' : 'badge-danger'}">${esc(s.status)}</span> <span class="badge badge-muted mono-num">${s.device_count} Dev</span></td>
                        <td data-label="Actions">
                            <div class="flex-gap">
                                <select class="form-control mv-row-grp" data-id="${s.id}" style="width:auto;padding:4px 8px;font-size:0.78rem;">
                                    ${groups.map(g => `<option value="${g.id}" ${Number(s.group_id) === Number(g.id) ? 'selected' : ''}>${esc(g.group_code)}</option>`).join('')}
                                </select>
                                <button type="button" class="btn btn-outline btn-xs mv-btn-st" data-id="${s.id}" data-st="${s.status === 'active' ? 'banned' : 'active'}">${s.status === 'active' ? 'Ban' : 'Activate'}</button>
                                <button type="button" class="btn btn-outline btn-xs mv-btn-dev" data-id="${s.id}">Reset Dev</button>
                                <button type="button" class="btn btn-outline btn-xs mv-btn-ex" data-id="${s.id}">Unlock Exams</button>
                            </div>
                        </td>
                    </tr>
                `).join('') || '<tr><td colspan="6" class="empty-state">No students match filter.</td></tr>'}</tbody>
            </table></div>
        `;

        pane.querySelector('#mv-stu-flt').addEventListener('submit', (e) => {
            e.preventDefault();
            state.moverQ = pane.querySelector('#mv-q').value.trim();
            state.moverGroup = Number(pane.querySelector('#mv-g').value) || 0;
            state.moverStatus = pane.querySelector('#mv-st').value;
            renderPortalMover(root);
        });
        pane.querySelector('#mv-sel-all').addEventListener('change', (e) => {
            pane.querySelectorAll('.mv-stu-cb').forEach(cb => { cb.checked = e.target.checked; });
        });
        pane.querySelector('#mv-bulk-go').addEventListener('click', async () => {
            const ids = [...pane.querySelectorAll('.mv-stu-cb:checked')].map(x => Number(x.value));
            const gid = Number(pane.querySelector('#mv-bulk-g').value);
            try {
                const res = await NIS.api(API, 'mover_student_op', { method: 'POST', body: { op: 'move_group', student_ids: ids, group_id: gid } });
                NIS.toast(res.message, 'ok');
                renderPortalMover(root);
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
        pane.querySelector('#mv-new-grp').addEventListener('click', async () => {
            const code = prompt('New Group Code (e.g. G3):');
            const name = code ? prompt('Group Full Name:') : '';
            if (!code || !name) return;
            try {
                const res = await NIS.api(API, 'mover_staff_op', { method: 'POST', body: { op: 'create_group', group_code: code.trim(), group_name: name.trim() } });
                NIS.toast(res.message, 'ok');
                renderPortalMover(root);
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
        pane.querySelectorAll('.mv-row-grp').forEach(sel => sel.addEventListener('change', async () => {
            try {
                const res = await NIS.api(API, 'mover_student_op', { method: 'POST', body: { op: 'move_group', student_ids: [Number(sel.dataset.id)], group_id: Number(sel.value) } });
                NIS.toast(res.message, 'ok');
            } catch (err) { NIS.toast(err.message, 'err'); }
        }));
        pane.querySelectorAll('.mv-btn-st').forEach(b => b.addEventListener('click', async () => {
            const res = await NIS.api(API, 'mover_student_op', { method: 'POST', body: { op: 'set_status', student_ids: [Number(b.dataset.id)], status: b.dataset.st } });
            NIS.toast(res.message, 'ok');
            renderPortalMover(root);
        }));
        pane.querySelectorAll('.mv-btn-dev').forEach(b => b.addEventListener('click', async () => {
            const res = await NIS.api(API, 'mover_student_op', { method: 'POST', body: { op: 'clear_devices', student_ids: [Number(b.dataset.id)] } });
            NIS.toast(res.message, 'ok');
            renderPortalMover(root);
        }));
        pane.querySelectorAll('.mv-btn-ex').forEach(b => b.addEventListener('click', async () => {
            const res = await NIS.api(API, 'mover_student_op', { method: 'POST', body: { op: 'unlock_exams', student_ids: [Number(b.dataset.id)] } });
            NIS.toast(res.message, 'ok');
        }));
    }

    function renderMoverStaff(pane, d, root) {
        const teachers = d.teachers || [];
        const leaders  = d.leaders || [];
        const groups   = d.groups || [];
        pane.innerHTML = `
            <div class="card card-pad" style="margin-bottom:16px;">
                <h3 style="margin:0 0 10px;">Teachers (${teachers.length})</h3>
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>Username</th><th>Name</th><th>Status</th><th>All Subjects</th><th>Actions</th></tr></thead>
                    <tbody>${teachers.map(t => `
                        <tr>
                            <td data-label="Username" class="mono-num">@${esc(t.username)}</td>
                            <td data-label="Name">${esc(t.full_name)}</td>
                            <td data-label="Status"><span class="badge ${t.is_active == 1 ? 'badge-success' : 'badge-danger'}">${t.is_active == 1 ? 'Active' : 'Disabled'}</span></td>
                            <td data-label="All Subjects"><span class="badge badge-info">${t.all_subjects == 1 ? 'ALL' : 'Scoped'}</span></td>
                            <td data-label="Actions" class="flex-gap">
                                <button type="button" class="btn btn-outline btn-xs stf-act" data-r="teacher" data-id="${t.id}" data-v="${t.is_active == 1 ? 0 : 1}">${t.is_active == 1 ? 'Disable' : 'Enable'}</button>
                                <button type="button" class="btn btn-outline btn-xs stf-all" data-r="teacher" data-id="${t.id}" data-v="${t.all_subjects == 1 ? 0 : 1}">Toggle All-Sub</button>
                                <button type="button" class="btn btn-primary btn-xs stf-pw" data-r="teacher" data-id="${t.id}">Reset PW</button>
                            </td>
                        </tr>
                    `).join('') || '<tr><td colspan="5" class="empty-state">No teachers.</td></tr>'}</tbody>
                </table></div>
            </div>

            <div class="card card-pad">
                <h3 style="margin:0 0 10px;">Group Leaders (${leaders.length})</h3>
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>Username</th><th>Name</th><th>Groups</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>${leaders.map(l => `
                        <tr>
                            <td data-label="Username" class="mono-num">@${esc(l.username)}</td>
                            <td data-label="Name">${esc(l.full_name)}</td>
                            <td data-label="Groups">
                                ${groups.map(g => `<label style="display:inline-flex;align-items:center;gap:4px;margin-right:8px;font-size:0.78rem;"><input type="checkbox" class="ldr-grp-cb" data-lid="${l.id}" value="${g.id}" ${(l.group_ids || []).includes(Number(g.id)) ? 'checked' : ''}>${esc(g.group_code)}</label>`).join('')}
                                <button type="button" class="btn btn-ghost btn-xs ldr-save-grp" data-id="${l.id}">Save Groups</button>
                            </td>
                            <td data-label="Status"><span class="badge ${l.is_active == 1 ? 'badge-success' : 'badge-danger'}">${l.is_active == 1 ? 'Active' : 'Disabled'}</span></td>
                            <td data-label="Actions" class="flex-gap">
                                <button type="button" class="btn btn-outline btn-xs stf-act" data-r="leader" data-id="${l.id}" data-v="${l.is_active == 1 ? 0 : 1}">${l.is_active == 1 ? 'Disable' : 'Enable'}</button>
                                <button type="button" class="btn btn-primary btn-xs stf-pw" data-r="leader" data-id="${l.id}">Reset PW</button>
                            </td>
                        </tr>
                    `).join('') || '<tr><td colspan="5" class="empty-state">No leaders.</td></tr>'}</tbody>
                </table></div>
            </div>
        `;

        pane.querySelectorAll('.stf-act').forEach(b => b.addEventListener('click', async () => {
            const res = await NIS.api(API, 'mover_staff_op', { method: 'POST', body: { op: 'toggle_active', staff_role: b.dataset.r, id: Number(b.dataset.id), is_active: Number(b.dataset.v) === 1 } });
            NIS.toast(res.message, 'ok');
            renderPortalMover(root);
        }));
        pane.querySelectorAll('.stf-all').forEach(b => b.addEventListener('click', async () => {
            const res = await NIS.api(API, 'mover_staff_op', { method: 'POST', body: { op: 'toggle_all_subjects', staff_role: b.dataset.r, id: Number(b.dataset.id), all_subjects: Number(b.dataset.v) === 1 } });
            NIS.toast(res.message, 'ok');
            renderPortalMover(root);
        }));
        pane.querySelectorAll('.stf-pw').forEach(b => b.addEventListener('click', async () => {
            const pw = prompt('Enter new password (min 6 chars):');
            if (!pw) return;
            try {
                const res = await NIS.api(API, 'mover_staff_op', { method: 'POST', body: { op: 'reset_password', staff_role: b.dataset.r, id: Number(b.dataset.id), password: pw } });
                NIS.toast(res.message, 'ok');
            } catch (err) { NIS.toast(err.message, 'err'); }
        }));
        pane.querySelectorAll('.ldr-save-grp').forEach(b => b.addEventListener('click', async () => {
            const lid = Number(b.dataset.id);
            const gIds = [...pane.querySelectorAll(`.ldr-grp-cb[data-lid="${lid}"]:checked`)].map(c => Number(c.value));
            const res = await NIS.api(API, 'mover_staff_op', { method: 'POST', body: { op: 'assign_leader_groups', staff_role: 'leader', id: lid, group_ids: gIds } });
            NIS.toast(res.message, 'ok');
        }));
    }

    function renderMoverCurriculum(pane, d, root) {
        const subjects = d.subjects || [];
        const sections = d.sections || [];
        const lectures = d.lectures || [];
        const quizzes  = d.quizzes || [];

        pane.innerHTML = `
            <div class="card card-pad" style="margin-bottom:16px;">
                <h3 style="margin:0 0 10px;">Subjects &amp; Quizzes (${subjects.length} Subjects • ${quizzes.length} Quizzes)</h3>
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>Subject</th><th>Code</th><th>Visibility</th><th>Action</th></tr></thead>
                    <tbody>${subjects.map(s => `
                        <tr>
                            <td data-label="Subject">${esc(s.title)}</td>
                            <td data-label="Code" class="mono-num">${esc(s.code_tag || '-')}</td>
                            <td data-label="Visibility"><span class="badge ${s.is_published == 1 ? 'badge-success' : 'badge-warning'}">${s.is_published == 1 ? 'Published' : 'Draft'}</span></td>
                            <td data-label="Action"><button type="button" class="btn btn-outline btn-xs cur-op" data-op="toggle_subject_pub" data-id="${s.id}" data-v="${s.is_published == 1 ? 0 : 1}">${s.is_published == 1 ? 'Unpublish' : 'Publish'}</button></td>
                        </tr>
                    `).join('')}</tbody>
                </table></div>
            </div>

            <div class="card card-pad" style="margin-bottom:16px;">
                <h3 style="margin:0 0 10px;">Move Sections Across Subjects (${sections.length})</h3>
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>Section</th><th>Current Subject</th><th>Move to Subject</th><th>Visibility</th></tr></thead>
                    <tbody>${sections.map(sc => `
                        <tr>
                            <td data-label="Section">${esc(sc.title)}</td>
                            <td data-label="Current">${esc(sc.subject_title)}</td>
                            <td data-label="Move To">
                                <select class="form-control mv-sec-sub" data-id="${sc.id}" style="width:auto;padding:4px 8px;font-size:0.78rem;">
                                    ${subjects.map(sb => `<option value="${sb.id}" ${Number(sc.subject_id) === Number(sb.id) ? 'selected' : ''}>${esc(sb.title)}</option>`).join('')}
                                </select>
                            </td>
                            <td data-label="Visibility"><button type="button" class="btn btn-outline btn-xs cur-op" data-op="toggle_section_pub" data-id="${sc.id}" data-v="${sc.is_published == 1 ? 0 : 1}">${sc.is_published == 1 ? 'Published' : 'Hidden'}</button></td>
                        </tr>
                    `).join('')}</tbody>
                </table></div>
            </div>

            <div class="card card-pad">
                <h3 style="margin:0 0 10px;">Move Lectures Across Sections (${lectures.length})</h3>
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>Lecture</th><th>Subject / Section</th><th>Move to Section</th><th>Controls</th></tr></thead>
                    <tbody>${lectures.map(l => `
                        <tr>
                            <td data-label="Lecture">${esc(l.title)}</td>
                            <td data-label="Location"><small>${esc(l.subject_title)} / ${esc(l.section_title)}</small></td>
                            <td data-label="Move To">
                                <select class="form-control mv-lec-sec" data-id="${l.id}" style="width:auto;padding:4px 8px;font-size:0.78rem;">
                                    ${sections.map(sc => `<option value="${sc.id}" ${Number(l.section_id) === Number(sc.id) ? 'selected' : ''}>${esc(sc.subject_title)} → ${esc(sc.title)}</option>`).join('')}
                                </select>
                            </td>
                            <td data-label="Controls" class="flex-gap">
                                <button type="button" class="btn btn-outline btn-xs cur-op" data-op="toggle_lecture_pub" data-id="${l.id}" data-v="${l.is_published == 1 ? 0 : 1}">${l.is_published == 1 ? 'Published' : 'Hidden'}</button>
                                <button type="button" class="btn btn-outline btn-xs cur-op" data-op="toggle_lecture_free" data-id="${l.id}" data-v="${l.free_access == 1 ? 0 : 1}">${l.free_access == 1 ? 'Free Open' : 'Sequential'}</button>
                            </td>
                        </tr>
                    `).join('')}</tbody>
                </table></div>
            </div>
        `;

        pane.querySelectorAll('.cur-op').forEach(b => b.addEventListener('click', async () => {
            const v = Number(b.dataset.v) === 1;
            const res = await NIS.api(API, 'mover_curriculum_op', {
                method: 'POST',
                body: { op: b.dataset.op, id: Number(b.dataset.id), is_published: v, free_access: v },
            });
            NIS.toast(res.message, 'ok');
            renderPortalMover(root);
        }));
        pane.querySelectorAll('.mv-sec-sub').forEach(sel => sel.addEventListener('change', async () => {
            const res = await NIS.api(API, 'mover_curriculum_op', { method: 'POST', body: { op: 'move_section', id: Number(sel.dataset.id), target_subject_id: Number(sel.value) } });
            NIS.toast(res.message, 'ok');
            renderPortalMover(root);
        }));
        pane.querySelectorAll('.mv-lec-sec').forEach(sel => sel.addEventListener('change', async () => {
            const res = await NIS.api(API, 'mover_curriculum_op', { method: 'POST', body: { op: 'move_lecture', id: Number(sel.dataset.id), target_section_id: Number(sel.value) } });
            NIS.toast(res.message, 'ok');
            renderPortalMover(root);
        }));
    }

    function renderMoverComms(pane, d, root) {
        const msgs = d.messages || [];
        const coms = d.comments || [];
        pane.innerHTML = `
            <div class="card card-pad" style="margin-bottom:16px;">
                <h3 style="margin:0 0 10px;">All Decrypted Messages (${msgs.length})</h3>
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>Time</th><th>Channel</th><th>From → To</th><th>Body</th><th>Delete</th></tr></thead>
                    <tbody>${msgs.map(m => `
                        <tr>
                            <td data-label="Time" class="mono-num">${esc(m.created_at)}</td>
                            <td data-label="Channel"><span class="badge badge-info">${esc(m.channel)}</span></td>
                            <td data-label="Participants">${esc(m.sender_name)} → ${esc(m.receiver_name)}</td>
                            <td data-label="Body" class="bidi-auto" dir="auto">${esc(m.body)}</td>
                            <td data-label="Delete"><button type="button" class="btn btn-danger btn-xs cm-del" data-k="message" data-id="${m.id}">Delete</button></td>
                        </tr>
                    `).join('') || '<tr><td colspan="5" class="empty-state">No messages.</td></tr>'}</tbody>
                </table></div>
            </div>

            <div class="card card-pad">
                <h3 style="margin:0 0 10px;">All Decrypted Lecture Comments (${coms.length})</h3>
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>Time</th><th>Student</th><th>Lecture</th><th>Body</th><th>Delete</th></tr></thead>
                    <tbody>${coms.map(c => `
                        <tr>
                            <td data-label="Time" class="mono-num">${esc(c.created_at)}</td>
                            <td data-label="Student">${esc(c.student_name || c.student_code || '')}</td>
                            <td data-label="Lecture">${esc(c.lecture_title || '')}</td>
                            <td data-label="Body" class="bidi-auto" dir="auto">${esc(c.body)}</td>
                            <td data-label="Delete"><button type="button" class="btn btn-danger btn-xs cm-del" data-k="comment" data-id="${c.id}">Delete</button></td>
                        </tr>
                    `).join('') || '<tr><td colspan="5" class="empty-state">No comments.</td></tr>'}</tbody>
                </table></div>
            </div>
        `;
        pane.querySelectorAll('.cm-del').forEach(b => b.addEventListener('click', async () => {
            const res = await NIS.api(API, 'mover_comm_delete', { method: 'POST', body: { kind: b.dataset.k, id: Number(b.dataset.id) } });
            NIS.toast(res.message, 'ok');
            renderPortalMover(root);
        }));
    }

    // =========================================================================
    // 4) Database Hard Seal ("Close Database") & 27-Table Raw/Decrypted Explorer
    // =========================================================================
    async function renderDbControl(main) {
        const [ov, br] = await Promise.all([
            NIS.api(API, 'overwatch'),
            NIS.api(API, 'db_table_browse', { params: { table: state.dbTable } }),
        ]);
        const seal = ov.db_seal || { mode: 'open', locked_portals: [], message: '' };
        const rows = state.dbRawMode ? (br.raw_rows || []) : (br.decrypted_rows || []);
        const cols = br.columns || [];

        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>🗄 Database Hard Seal &amp; 27-Table Explorer</h2>
                    <p class="bidi-auto" dir="auto">قفل قاعدة البيانات بالكامل (أو وضع القراءة فقط أو قفل أي بوابة منفردة) + استعراض الجداول مشفرة أو مفكوكة</p>
                </div>
                <button type="button" class="btn btn-primary btn-sm" id="db-ref-btn">↻ Refresh</button>
            </div>

            <form id="db-seal-form" class="card card-pad" style="margin-bottom:16px;">
                <h3 style="margin:0 0 12px;">Database Close / Lock Switchboard</h3>
                <div class="form-row">
                    <div class="form-group">
                        <label>Global Database Operating Mode</label>
                        <select id="db-seal-mode" class="form-control">
                            <option value="open" ${seal.mode === 'open' ? 'selected' : ''}>OPEN — Normal Full Operations</option>
                            <option value="readonly" ${seal.mode === 'readonly' ? 'selected' : ''}>READ-ONLY FREEZE — Block All Normal POST Writes</option>
                            <option value="closed" ${seal.mode === 'closed' ? 'selected' : ''}>CLOSED DATABASE — Hard Seal Before MySQL (Blocks All Normal Portals 503)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Custom Visitor Notice (HTTP 503 Message)</label>
                        <input type="text" id="db-seal-msg" class="form-control bidi-auto" dir="auto" value="${esc(seal.message || '')}">
                    </div>
                </div>
                <div class="form-group">
                    <label>Individual Portal Locks (Even While DB is Open)</label>
                    <div class="perm-grid">
                        ${['student', 'teacher', 'leader', 'ceo', 'download'].map(p => `
                            <label class="perm-toggle">
                                <input type="checkbox" class="db-lock-p" value="${p}" ${(seal.locked_portals || []).includes(p) ? 'checked' : ''}>
                                <span>Lock ${esc(p.toUpperCase())} Portal (503)</span>
                            </label>
                        `).join('')}
                    </div>
                </div>
                <div class="flex-gap">
                    <button type="submit" class="btn btn-primary btn-sm">Apply Seal Configuration</button>
                    <button type="button" class="btn btn-danger btn-sm" id="btn-seal-close-now">🔒 CLOSE DATABASE IMMEDIATELY</button>
                    <button type="button" class="btn btn-success btn-sm" id="btn-seal-open-now">🔓 RE-OPEN EVERYTHING</button>
                </div>
            </form>

            <div class="card card-pad" style="margin-bottom:16px;">
                <h3 style="margin:0 0 10px;">Database Maintenance &amp; Full Backup</h3>
                <div class="flex-gap">
                    <button type="button" class="btn btn-outline btn-sm db-mnt" data-op="purge_expired_bans">Purge Expired IP Bans</button>
                    <button type="button" class="btn btn-outline btn-sm db-mnt" data-op="clear_all_strikes">Reset All Profanity Strikes</button>
                    <button type="button" class="btn btn-danger btn-sm db-mnt" data-op="clear_all_devices">Wipe Device Fingerprints</button>
                    <button type="button" class="btn btn-primary btn-sm" id="btn-db-dump">⬇ Export Full 27-Table JSON Backup</button>
                </div>
            </div>

            <div class="card card-pad">
                <div class="flex-between" style="margin-bottom:12px;gap:10px;flex-wrap:wrap;">
                    <div class="flex-gap">
                        <h3 style="margin:0;">Table Inspector (${br.total_rows || 0} rows)</h3>
                        <select id="db-tbl-sel" class="form-control" style="width:auto;">
                            ${(br.tables || []).map(t => `<option value="${esc(t)}" ${t === br.table ? 'selected' : ''}>${esc(t)}</option>`).join('')}
                        </select>
                    </div>
                    <label class="perm-toggle" style="margin:0;">
                        <input type="checkbox" id="db-raw-toggle" ${state.dbRawMode ? 'checked' : ''}>
                        <span>Show Raw Stored Ciphertext (ENCv1$)</span>
                    </label>
                </div>
                <div class="table-wrap"><table class="nis-table">
                    <thead><tr>${cols.map(c => `<th class="mono-num">${esc(c)}</th>`).join('')}</tr></thead>
                    <tbody>${rows.length ? rows.map(row => `
                        <tr>${cols.map(c => `<td class="mono-num" style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${esc(String(row[c] ?? ''))}">${esc(String(row[c] ?? ''))}</td>`).join('')}</tr>
                    `).join('') : `<tr><td colspan="${Math.max(1, cols.length)}" class="empty-state">Table is empty.</td></tr>`}</tbody>
                </table></div>
            </div>
        `;

        main.querySelector('#db-ref-btn').addEventListener('click', () => renderDbControl(main));
        main.querySelector('#db-seal-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const mode = main.querySelector('#db-seal-mode').value;
            const locked = [...main.querySelectorAll('.db-lock-p:checked')].map(c => c.value);
            const message = main.querySelector('#db-seal-msg').value.trim();
            const res = await NIS.api(API, 'db_seal_set', { method: 'POST', body: { mode, locked_portals: locked, message } });
            NIS.toast(res.message, 'ok');
            renderDbControl(main);
        });
        main.querySelector('#btn-seal-close-now').addEventListener('click', async () => {
            if (!confirm('تأكيد إغلاق قاعدة البيانات بالكامل الآن؟')) return;
            const res = await NIS.api(API, 'db_seal_set', { method: 'POST', body: { mode: 'closed', locked_portals: [], message: main.querySelector('#db-seal-msg').value.trim() } });
            NIS.toast(res.message, 'ok');
            renderDbControl(main);
        });
        main.querySelector('#btn-seal-open-now').addEventListener('click', async () => {
            const res = await NIS.api(API, 'db_seal_set', { method: 'POST', body: { mode: 'open', locked_portals: [] } });
            NIS.toast(res.message, 'ok');
            renderDbControl(main);
        });
        main.querySelectorAll('.db-mnt').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('تنفيذ عملية الصيانة المحددة على قاعدة البيانات؟')) return;
            const res = await NIS.api(API, 'db_maintenance_op', { method: 'POST', body: { op: b.dataset.op } });
            NIS.toast(res.message, 'ok');
            renderDbControl(main);
        }));
        main.querySelector('#btn-db-dump').addEventListener('click', async () => {
            const res = await NIS.api(API, 'db_maintenance_op', { method: 'POST', body: { op: 'export_full_db' } });
            const blob = new Blob([JSON.stringify(res, null, 2)], { type: 'application/json' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'nis_full_database_' + Date.now() + '.json';
            a.click();
            setTimeout(() => URL.revokeObjectURL(url), 1500);
            NIS.toast('تم تصدير النسخة الكاملة لقاعدة البيانات.', 'ok');
        });
        main.querySelector('#db-tbl-sel').addEventListener('change', (e) => {
            state.dbTable = e.target.value;
            renderDbControl(main);
        });
        main.querySelector('#db-raw-toggle').addEventListener('change', (e) => {
            state.dbRawMode = e.target.checked;
            renderDbControl(main);
        });
    }

    // =========================================================================
    // 5) Global IP Firewall & VPN Policy
    // =========================================================================
    async function renderFirewall(main) {
        const d = await NIS.api(API, 'firewall_list');
        const p = d.policy || {};
        const bans = d.bans || [];

        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>🛡 Global IP Firewall &amp; All-Portal VPN Policy</h2>
                    <p class="bidi-auto" dir="auto">تطبيق منع الـ VPN وحظر عناوين الـ IP على كل بوابات الطلاب والمدرسين والقادة والـ CEO</p>
                </div>
            </div>

            <form id="vault-fw-policy-form" class="card card-pad" style="margin-bottom:16px;">
                <h3 style="margin:0 0 12px;">Portal Anti-VPN Enforcement Matrix</h3>
                <div class="perm-grid">
                    <label class="perm-toggle">
                        <input type="checkbox" id="fw-egypt" ${p.egypt_only_vpn_block ? 'checked' : ''}>
                        <span>Master Egypt-Only Anti-VPN (Students / Staff / Downloads)</span>
                    </label>
                    <label class="perm-toggle">
                        <input type="checkbox" id="fw-ceo" ${p.vpn_block_ceo_portal ? 'checked' : ''}>
                        <span>Enforce VPN Block on CEO Portal (Recommended)</span>
                    </label>
                    <label class="perm-toggle">
                        <input type="checkbox" id="fw-autoban" ${p.auto_ban_vpn_ips ? 'checked' : ''}>
                        <span>Auto-Ban Detected VPN IPs (24h Firewall Lock)</span>
                    </label>
                </div>
                <div style="margin-top:14px;">
                    <button type="submit" class="btn btn-primary btn-sm">Save Firewall Policy</button>
                </div>
            </form>

            <form id="vault-manual-ban-form" class="card card-pad" style="margin-bottom:16px;">
                <h3 style="margin:0 0 12px;">Manual IP / Intruder Ban</h3>
                <div class="form-row-3">
                    <div class="form-group"><label>IPv4 or IPv6 Address</label><input type="text" id="ban-ip-inp" class="form-control mono-num" placeholder="e.g. 138.201.5.5" required></div>
                    <div class="form-group"><label>Ban Reason</label><input type="text" id="ban-reason-inp" class="form-control bidi-auto" dir="auto" value="Manual Security Firewall Ban"></div>
                    <div class="form-group">
                        <label>Duration</label>
                        <select id="ban-dur-sel" class="form-control">
                            <option value="60">1 Hour</option>
                            <option value="1440" selected>24 Hours</option>
                            <option value="10080">7 Days</option>
                            <option value="0">Permanent</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-danger btn-sm">🚫 Ban IP Across All Portals</button>
            </form>

            <div class="card card-pad">
                <h3 style="margin:0 0 12px;">Active Banned IPs (${bans.length})</h3>
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>IP Address</th><th>Reason</th><th>Source / HW ID</th><th>Hits</th><th>Expires</th><th>Action</th></tr></thead>
                    <tbody>${bans.length ? bans.map(b => `
                        <tr>
                            <td data-label="IP Address" class="mono-num"><strong>${esc(b.ip_address)}</strong></td>
                            <td data-label="Reason" class="bidi-auto" dir="auto">${esc(b.ban_reason)}</td>
                            <td data-label="Source / HW ID" class="mono-num">${esc(b.source_portal)} ${b.hardware_id ? '• ' + esc(b.hardware_id) : ''}</td>
                            <td data-label="Hits" class="mono-num">${b.hit_count}</td>
                            <td data-label="Expires" class="mono-num">${esc(b.expires_at || 'PERMANENT')}</td>
                            <td data-label="Action"><button type="button" class="btn btn-outline btn-xs btn-unban-ip" data-ip="${esc(b.ip_address)}">Unban</button></td>
                        </tr>
                    `).join('') : '<tr><td colspan="6" class="empty-state">No IPs currently banned.</td></tr>'}</tbody>
                </table></div>
            </div>
        `;

        main.querySelector('#vault-fw-policy-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await NIS.api(API, 'firewall_policy', {
                    method: 'POST',
                    body: {
                        egypt_only_vpn_block: main.querySelector('#fw-egypt').checked,
                        vpn_block_ceo_portal: main.querySelector('#fw-ceo').checked,
                        auto_ban_vpn_ips: main.querySelector('#fw-autoban').checked,
                    },
                });
                NIS.toast(res.message, 'ok');
            } catch (err) { NIS.toast(err.message, 'err'); }
        });

        main.querySelector('#vault-manual-ban-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await NIS.api(API, 'ban_ip', {
                    method: 'POST',
                    body: {
                        ip: main.querySelector('#ban-ip-inp').value.trim(),
                        reason: main.querySelector('#ban-reason-inp').value.trim(),
                        duration_min: Number(main.querySelector('#ban-dur-sel').value),
                    },
                });
                NIS.toast(res.message, 'ok');
                renderFirewall(main);
            } catch (err) { NIS.toast(err.message, 'err'); }
        });

        main.querySelectorAll('.btn-unban-ip').forEach(b => b.addEventListener('click', async () => {
            try {
                const res = await NIS.api(API, 'unban_ip', { method: 'POST', body: { ip: b.dataset.ip } });
                NIS.toast(res.message, 'ok');
                renderFirewall(main);
            } catch (err) { NIS.toast(err.message, 'err'); }
        }));
    }

    // =========================================================================
    // 6) Panic Session Kill-Switches & DEFCON Lockdown
    // =========================================================================
    async function renderKillSwitches(main) {
        const d = await NIS.api(API, 'recovery_info');
        const ep = d.epochs || {};
        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>⚡ Session Kill-Switches &amp; DEFCON Lockdown</h2>
                    <p class="bidi-auto" dir="auto">إنهاء جميع الجلسات المفتوحة لأي فئة فوراً عبر تدوير حقبة الجلسة (Session Epoch) أو تفعيل الإغلاق الطارئ الشامل</p>
                </div>
            </div>

            <div class="card card-pad" style="margin-bottom:16px;">
                <h3 style="margin:0 0 10px;">Active Session Epochs (Kill-Switches)</h3>
                <div class="kpi-grid" style="margin-bottom:14px;">
                    <div class="kpi-card"><small>CEO Epoch</small><strong class="mono-num">${esc(ep.ceo || '1')}</strong><button type="button" class="btn btn-danger btn-xs btn-kill-ep" data-t="ceo" style="margin-top:8px;">Kill ALL CEO Sessions</button></div>
                    <div class="kpi-card"><small>Staff (Teachers + Leaders) Epoch</small><strong class="mono-num">${esc(ep.staff || '1')}</strong><button type="button" class="btn btn-danger btn-xs btn-kill-ep" data-t="staff" style="margin-top:8px;">Kill ALL Staff Sessions</button></div>
                    <div class="kpi-card"><small>Student Epoch</small><strong class="mono-num">${esc(ep.student || '1')}</strong><button type="button" class="btn btn-danger btn-xs btn-kill-ep" data-t="student" style="margin-top:8px;">Kill ALL Student Sessions</button></div>
                </div>
                <div class="flex-gap">
                    <button type="button" class="btn btn-danger btn-sm btn-kill-ep" data-t="all">💀 Kill ALL Non-Sovereign Sessions Globally</button>
                    <button type="button" class="btn btn-outline btn-sm" id="btn-clr-rl">🧹 Clear Login Rate-Limit Lockouts</button>
                </div>
            </div>

            <div class="card card-pad">
                <h3 style="margin:0 0 8px;">🚨 Emergency DEFCON Lockdown</h3>
                <p class="form-hint bidi-auto" dir="auto" style="margin-bottom:14px;">
                    يفعّل فوراً وضع الصيانة، يفعّل حظر الإضافات الصارم، يغلق الـ VPN على كل البوابات بما فيها الـ CEO، ويطرد كل الجلسات النشطة مع إبقاء وحدة الإشراف هذه فقط.
                </p>
                <div class="flex-gap">
                    <button type="button" class="btn btn-danger btn-sm" id="btn-defcon-on">🚨 ACTIVATE DEFCON LOCKDOWN</button>
                    <button type="button" class="btn btn-success btn-sm" id="btn-defcon-off">✓ Lift Maintenance Lockdown</button>
                </div>
            </div>
        `;

        main.querySelectorAll('.btn-kill-ep').forEach(b => b.addEventListener('click', async () => {
            if (!confirm(`إنهاء جميع جلسات (${b.dataset.t.toUpperCase()}) المفتوحة حالياً؟`)) return;
            const res = await NIS.api(API, 'kill_sessions', { method: 'POST', body: { target: b.dataset.t } });
            NIS.toast(res.message, 'ok');
            renderKillSwitches(main);
        }));

        main.querySelector('#btn-clr-rl').addEventListener('click', async () => {
            const res = await NIS.api(API, 'clear_rate_limits', { method: 'POST' });
            NIS.toast(res.message, 'ok');
        });

        main.querySelector('#btn-defcon-on').addEventListener('click', async () => {
            if (!confirm('تفعيل الإغلاق الطارئ DEFCON Lockdown وطرد جميع المستخدمين الآن؟')) return;
            const res = await NIS.api(API, 'defcon_lockdown', { method: 'POST', body: { enable: true } });
            NIS.toast(res.message, 'ok');
            renderKillSwitches(main);
        });

        main.querySelector('#btn-defcon-off').addEventListener('click', async () => {
            const res = await NIS.api(API, 'defcon_lockdown', { method: 'POST', body: { enable: false } });
            NIS.toast(res.message, 'ok');
        });
    }

    // =========================================================================
    // 7) Subordinate Portal Slugs & CEO Password Reset (Own Creds Read-Only Locked)
    // =========================================================================
    async function renderSubordinateAuth(main) {
        const d = await NIS.api(API, 'recovery_info');
        const baseUrl = window.location.origin + window.location.pathname.replace(/[^/]*$/, '');
        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>🔗 Subordinate Portal Slugs &amp; CEO Reset</h2>
                    <p class="bidi-auto" dir="auto">استرداد وتحديث روابط بوابات CEO / Teacher / Leader وإعادة تعيين حساب المشرف العام</p>
                </div>
            </div>

            <div class="card card-pad" style="margin-bottom:16px;">
                <h3 style="margin:0 0 10px;">Active Subordinate Portal Links</h3>
                <div class="form-row-3">
                    <div class="secret-url-box"><strong>CEO Portal:</strong><div class="mono-num" style="margin-top:4px;">${esc(baseUrl + 'gate.php?portal=' + (d.slug_ceo || ''))}</div></div>
                    <div class="secret-url-box"><strong>Teacher Portal:</strong><div class="mono-num" style="margin-top:4px;">${esc(baseUrl + 'gate.php?portal=' + (d.slug_teacher || ''))}</div></div>
                    <div class="secret-url-box"><strong>Leader Portal:</strong><div class="mono-num" style="margin-top:4px;">${esc(baseUrl + 'gate.php?portal=' + (d.slug_leader || ''))}</div></div>
                </div>
            </div>

            <form id="vault-rec-auth-form" class="card card-pad">
                <div class="flex-between" style="margin-bottom:12px;">
                    <h3 style="margin:0;">Reset CEO Account &amp; Subordinate Slugs</h3>
                    <button type="button" class="btn btn-outline btn-xs" id="btn-rand-slugs">🎲 Randomize Subordinate Slugs</button>
                </div>
                <div class="form-row-3">
                    <div class="form-group"><label>CEO Portal Slug</label><input type="text" id="rec-slug-ceo" class="form-control mono-num" value="${esc(d.slug_ceo || '')}" required></div>
                    <div class="form-group"><label>Teacher Portal Slug</label><input type="text" id="rec-slug-tch" class="form-control mono-num" value="${esc(d.slug_teacher || '')}" required></div>
                    <div class="form-group"><label>Leader Portal Slug</label><input type="text" id="rec-slug-ldr" class="form-control mono-num" value="${esc(d.slug_leader || '')}" required></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>CEO Username</label><input type="text" id="rec-ceo-u" class="form-control" value="${esc(d.ceo_username || '')}" required></div>
                    <div class="form-group"><label>New CEO Password (optional)</label><input type="password" id="rec-ceo-p" class="form-control" placeholder="Leave blank to keep..."></div>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Save CEO &amp; Portal Settings</button>
            </form>
        `;

        main.querySelector('#btn-rand-slugs').addEventListener('click', () => {
            const hex = () => Math.random().toString(16).slice(2, 8);
            main.querySelector('#rec-slug-ceo').value = 'ceo-hq-' + hex();
            main.querySelector('#rec-slug-tch').value = 'staff-t-' + hex();
            main.querySelector('#rec-slug-ldr').value = 'lead-g-' + hex();
        });

        main.querySelector('#vault-rec-auth-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await NIS.api(API, 'recovery_save_auth', {
                    method: 'POST',
                    body: {
                        slug_ceo: main.querySelector('#rec-slug-ceo').value.trim(),
                        slug_teacher: main.querySelector('#rec-slug-tch').value.trim(),
                        slug_leader: main.querySelector('#rec-slug-ldr').value.trim(),
                        ceo_username: main.querySelector('#rec-ceo-u').value.trim(),
                        ceo_new_password: main.querySelector('#rec-ceo-p').value,
                    },
                });
                NIS.toast(res.message, 'ok');
                renderSubordinateAuth(main);
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    // =========================================================================
    // 8) Core File SHA-256 Integrity & Encryption Health
    // =========================================================================
    async function renderIntegrity(main) {
        const d = await NIS.api(API, 'integrity');
        const files = d.files || [];
        const tables = d.tables || [];

        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>🧬 Core File SHA-256 Integrity &amp; ${d.table_count || 0}-Table Health</h2>
                    <p class="bidi-auto" dir="auto">فحص البصمة التشفيرية لملفات المنصة وحالة جميع جداول قاعدة البيانات</p>
                </div>
                <div class="flex-gap">
                    <span class="badge badge-info mono-num">PHP ${esc(d.php_version || '')}</span>
                    <button type="button" class="btn btn-primary btn-sm" id="btn-exp-forensics">⬇ Export JSON Forensics</button>
                </div>
            </div>

            <div class="card card-pad" style="margin-bottom:16px;">
                <h3 style="margin:0 0 12px;">Core Files SHA-256 Checksums</h3>
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>File Path</th><th>Size</th><th>SHA-256 Fingerprint</th><th>Modified</th></tr></thead>
                    <tbody>${files.map(f => `
                        <tr>
                            <td data-label="File Path" class="mono-num"><strong>${esc(f.path)}</strong></td>
                            <td data-label="Size" class="mono-num">${NIS.fmtBytes(f.size)}</td>
                            <td data-label="SHA-256" class="mono-num vault-hash-cell">${f.exists ? esc(f.sha256) : '<span class="badge badge-danger">MISSING</span>'}</td>
                            <td data-label="Modified" class="mono-num">${esc(f.mtime || '-')}</td>
                        </tr>
                    `).join('')}</tbody>
                </table></div>
            </div>

            <div class="card card-pad">
                <h3 style="margin:0 0 12px;">Database Tables Row Telemetry (${tables.length} Tables)</h3>
                <div class="perm-grid">
                    ${tables.map(t => `
                        <div class="perm-toggle" style="justify-content:space-between;cursor:default;">
                            <span class="mono-num">${esc(t.table)}</span>
                            <span class="badge badge-primary mono-num">${t.rows}</span>
                        </div>
                    `).join('')}
                </div>
            </div>
        `;

        main.querySelector('#btn-exp-forensics').addEventListener('click', async () => {
            try {
                const rep = await NIS.api(API, 'export_report');
                const blob = new Blob([JSON.stringify(rep, null, 2)], { type: 'application/json' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'nis_security_forensics_' + Date.now() + '.json';
                a.click();
                setTimeout(() => URL.revokeObjectURL(url), 1500);
                NIS.toast('تم تصدير التقرير الأمني بنجاح.', 'ok');
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    document.addEventListener('DOMContentLoaded', init);
})();
