/**
 * ============================================================================
 * منصة نظم المعلومات — CEO Master Control Center Controller (سيطرة تامة)
 * ============================================================================
 */
(() => {
    const API = 'api/ceo_api.php';
    const esc = NIS.esc;
    const $ = id => document.getElementById(id);

    const ALL_PERMS = {
        can_reply_comments: true, can_moderate_comments: true, can_edit_quizzes: true,
        can_upload_files: true, can_manage_content: true, can_unlock_retakes: true,
        can_view_grades: true, can_message_students: true, can_message_leaders: true,
        can_message_teachers: true, can_message_ceo: true,
    };

    const state = {
        ceo: null,
        subjects: [],
        groups: [],
        activeSec: 'dashboard',
        studentPage: 1,
        studentQ: '',
        studentGroup: 0,
        studentStatus: '',
        chatTarget: null,
        liveSyncStarted: false,
    };

    async function init() {
        NIS.initThemeButton('btn-open-themes');
        bindEvents();
        try {
            const res = await NIS.api(API, 'me');
            if (res.ceo) {
                setCeo(res.ceo);
                await preloadRefs();
                renderSection('dashboard');
            } else {
                setCeo(null);
            }
            startCeoLiveSync();
        } catch (err) { NIS.toast(err.message, 'err'); }
    }

    function startCeoLiveSync() {
        if (state.liveSyncStarted) return;
        state.liveSyncStarted = true;
        NIS.startLiveSync({
            endpoint: API,
            intervalMs: 15000,
            onData: async (data, changed) => {
                if (state.ceo && !data.authenticated) {
                    setCeo(null);
                    return;
                }
                if (!state.ceo) return;

                const delB = $('ceo-del-badge');
                if (delB) {
                    delB.textContent = data.delete_requests || 0;
                    delB.classList.toggle('hidden', !(data.delete_requests > 0));
                }
                const msgB = $('ceo-msg-badge');
                if (msgB) {
                    msgB.textContent = data.unread_messages || 0;
                    msgB.classList.toggle('hidden', !(data.unread_messages > 0));
                }

                if (!changed || NIS.isModalOrTypingBusy()) return;
                const liveSecs = ['dashboard', 'comments', 'messages', 'devices', 'logs'];
                if (liveSecs.includes(state.activeSec)) {
                    await renderSection(state.activeSec, true);
                }
            },
        });
    }

    function setCeo(c) {
        state.ceo = c;
        const ok = Boolean(c);
        $('ceo-login-view').classList.toggle('hidden', ok);
        $('ceo-app-view').classList.toggle('hidden', !ok);
        $('ceo-top-badge').classList.toggle('hidden', !ok);
        $('btn-ceo-logout').classList.toggle('hidden', !ok);
        if (ok) $('ceo-top-badge').textContent = c.full_name || 'CEO';
    }

    async function preloadRefs() {
        const [sRes, gRes] = await Promise.all([
            NIS.api(API, 'subjects_list'),
            NIS.api(API, 'groups_list'),
        ]);
        state.subjects = sRes.subjects || [];
        state.groups = gRes.groups || [];
    }

    function bindEvents() {
        $('ceo-login-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await NIS.api(API, 'login', {
                    method: 'POST',
                    body: { username: $('ceo-user').value.trim(), password: $('ceo-pass').value, hw_id: NIS.getHardwareId() },
                });
                setCeo(res.ceo);
                await preloadRefs();
                renderSection('dashboard');
                NIS.toast('تم تسجيل الدخول إلى لوحة السيطرة التامة (CEO).', 'ok');
            } catch (err) { NIS.toast(err.message, 'err'); }
        });

        $('btn-ceo-logout').addEventListener('click', async () => {
            await NIS.api(API, 'logout', { method: 'POST' });
            setCeo(null);
        });

        $('btn-ceo-mobile-nav').addEventListener('click', () => {
            $('ceo-sidebar').classList.toggle('mobile-open');
        });

        document.querySelectorAll('#ceo-sidebar .side-nav-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                $('ceo-sidebar').classList.remove('mobile-open');
                renderSection(btn.dataset.sec);
            });
        });
    }

    async function renderSection(sec, silent = false) {
        state.activeSec = sec;
        document.querySelectorAll('#ceo-sidebar .side-nav-btn').forEach(b => b.classList.toggle('active', b.dataset.sec === sec));
        const main = $('ceo-main-content');
        if (!silent) main.innerHTML = '<div class="empty-state">Loading...</div>';

        try {
            if (sec === 'dashboard')   return await renderDashboard(main);
            if (sec === 'subjects')    return await renderSubjects(main);
            if (sec === 'curriculum')  { await preloadRefs(); return await NISStaffTools.renderCurriculumManager(main, { apiUrl: API, subjects: state.subjects, perms: ALL_PERMS, isCeo: true }); }
            if (sec === 'quizzes')     { await preloadRefs(); return await NISStaffTools.renderQuizzesManager(main, { apiUrl: API, subjects: state.subjects, perms: ALL_PERMS }); }
            if (sec === 'students')    return await renderStudents(main);
            if (sec === 'groups')      return await renderGroups(main);
            if (sec === 'teachers')    return await renderTeachers(main);
            if (sec === 'leaders')     return await renderLeaders(main);
            if (sec === 'permissions') return await renderPermissionsMatrix(main);
            if (sec === 'comments')    return await NISStaffTools.renderCommentsManager(main, { apiUrl: API, perms: ALL_PERMS, isCeo: true });
            if (sec === 'profanity')   return await renderProfanity(main);
            if (sec === 'devices')     return await renderDeviceMonitor(main);
            if (sec === 'messages')    return await renderMessages(main);
            if (sec === 'settings')    return await renderSettings(main);
            if (sec === 'logs')        return await renderAuditLogs(main);
        } catch (err) {
            main.innerHTML = `<div class="empty-state">${esc(err.message)}</div>`;
        }
    }

    function updateSidebarBadges(st) {
        const setB = (id, val) => {
            const el = $(id);
            if (!el) return;
            el.textContent = val;
            el.classList.toggle('hidden', !(val > 0));
        };
        setB('ceo-del-badge', st.delete_requests || 0);
        setB('ceo-dev-badge', st.multi_device_alerts || 0);
        setB('ceo-msg-badge', st.unread_messages || 0);
    }

    // =========================================================================
    // 1) Dashboard Overview
    // =========================================================================
    async function renderDashboard(main) {
        const d = await NIS.api(API, 'dashboard');
        const st = d.stats;
        updateSidebarBadges(st);

        const baseUrl = window.location.origin + window.location.pathname.replace(/[^/]*$/, '');
        const ch = d.charts || {};
        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>Executive Command Overview</h2>
                    <p class="bidi-auto" dir="auto">نظرة شاملة على إحصائيات المنصة، التحليلات، البوابات الإدارية، وآخر الأنشطة</p>
                </div>
                <div class="flex-gap">
                    <span class="crypto-status-pill" title="Platform Firewall &amp; Live Services Operational"><span class="live-dot"></span> System Guard Active</span>
                    <button type="button" class="btn btn-primary btn-sm" id="dash-refresh">↻ Refresh Stats</button>
                </div>
            </div>

            <div class="kpi-grid">
                <div class="kpi-card"><small>Total Students</small><strong class="mono-num">${st.students_total}</strong><div class="kpi-sub">Active: ${st.students_active} • Muted: ${st.students_muted} • Banned: ${st.students_banned}</div></div>
                <div class="kpi-card"><small>Subjects (Open / Draft)</small><strong class="mono-num">${st.subjects_published} / ${st.subjects_draft}</strong><div class="kpi-sub">${st.lectures_total} Lectures • ${st.attachments_total} Files</div></div>
                <div class="kpi-card"><small>Staff &amp; Groups</small><strong class="mono-num">${st.teachers_total}T • ${st.leaders_total}L</strong><div class="kpi-sub">${st.groups_total} Study Groups</div></div>
                <div class="kpi-card"><small>Quizzes &amp; Attempts</small><strong class="mono-num">${st.quizzes_total} / ${st.attempts_total}</strong><div class="kpi-sub">Single-Attempt Exams</div></div>
                <div class="kpi-card"><small>Multi-Device &amp; Firewall</small><strong class="mono-num" style="color:var(--warning);">${st.multi_device_alerts}</strong><div class="kpi-sub">IP Bans: ${st.ip_bans_active || 0} • WAF: ${st.waf_blocks || 0}</div></div>
                <div class="kpi-card"><small>Comment Delete Queue</small><strong class="mono-num" style="color:var(--danger);">${st.delete_requests}</strong><div class="kpi-sub">Strikes: ${st.strikes_total} • Sec Events: ${st.security_events || 0}</div></div>
            </div>

            <div class="bento-grid">
                <div class="chart-card bento-span-4">
                    <div class="chart-head"><div><h4>Students per Group</h4><small>Distribution across active cohorts</small></div></div>
                    <div class="chart-canvas" id="ceo-chart-groups"></div>
                </div>
                <div class="chart-card bento-span-4">
                    <div class="chart-head"><div><h4>Subject Content &amp; Attempts</h4><small>Lectures + quiz submissions</small></div></div>
                    <div class="chart-canvas" id="ceo-chart-subjects"></div>
                </div>
                <div class="chart-card bento-span-4">
                    <div class="chart-head"><div><h4>Threat &amp; WAF Telemetry</h4><small>Blocked exploits, VPNs &amp; ext alerts</small></div></div>
                    <div class="chart-canvas" id="ceo-chart-security"></div>
                </div>
            </div>

            <div class="card card-pad" style="margin-bottom:18px;">
                <div class="flex-between" style="margin-bottom:12px;">
                    <div>
                        <h3 style="margin:0;">🔐 Executive &amp; Staff Portal Links</h3>
                        <small style="color:var(--text-muted);">Authorized staff portal URLs — customize portal paths inside Settings</small>
                    </div>
                    <button type="button" class="btn btn-outline btn-xs" id="go-edit-slugs">Customize Slugs</button>
                </div>
                <div class="form-row-3">
                    <div class="secret-url-box">
                        <div class="flex-between"><strong>CEO Portal</strong><button type="button" class="btn btn-ghost btn-xs btn-copy-url" data-copy="${esc(baseUrl + 'gate.php?portal=' + d.slugs.ceo)}">Copy Link</button></div>
                        <div class="mono-num" style="margin-top:6px;font-size:0.77rem;">${esc(baseUrl + 'gate.php?portal=' + d.slugs.ceo)}</div>
                    </div>
                    <div class="secret-url-box">
                        <div class="flex-between"><strong>Teacher Portal</strong><button type="button" class="btn btn-ghost btn-xs btn-copy-url" data-copy="${esc(baseUrl + 'gate.php?portal=' + d.slugs.teacher)}">Copy Link</button></div>
                        <div class="mono-num" style="margin-top:6px;font-size:0.77rem;">${esc(baseUrl + 'gate.php?portal=' + d.slugs.teacher)}</div>
                    </div>
                    <div class="secret-url-box">
                        <div class="flex-between"><strong>Leader Portal</strong><button type="button" class="btn btn-ghost btn-xs btn-copy-url" data-copy="${esc(baseUrl + 'gate.php?portal=' + d.slugs.leader)}">Copy Link</button></div>
                        <div class="mono-num" style="margin-top:6px;font-size:0.77rem;">${esc(baseUrl + 'gate.php?portal=' + d.slugs.leader)}</div>
                    </div>
                </div>
                <div class="flex-between" style="margin-top:14px;padding-top:12px;border-top:1px dashed var(--border);gap:10px;flex-wrap:wrap;">
                    <div class="mono-num" style="font-size:0.82rem;">
                        <strong>Live CEO Session:</strong> Real IP: ${esc(d.visitor_net?.real_ip || '-')} • Hardware/MAC: ${esc(d.visitor_net?.hardware_id || '-')} • ${esc(d.visitor_net?.device_label || '')}
                    </div>
                </div>
            </div>

            <div class="card card-pad">
                <h3 style="margin:0 0 12px;">Recent Platform Audit Trail</h3>
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>Time</th><th>Role</th><th>Actor</th><th>Action</th><th>IP</th></tr></thead>
                    <tbody>${(d.recent_logs || []).map(l => `
                        <tr>
                            <td data-label="Time" class="mono-num">${esc(l.created_at)}</td>
                            <td data-label="Role"><span class="badge badge-primary">${esc(l.actor_role.toUpperCase())}</span></td>
                            <td data-label="Actor"><span class="bidi-auto" dir="auto">${esc(l.actor_name)}</span></td>
                            <td data-label="Action" class="mono-num">${esc(l.action)}</td>
                            <td data-label="IP" class="mono-num">${esc(l.ip_address)}</td>
                        </tr>
                    `).join('')}</tbody>
                </table></div>
            </div>
        `;
        if (window.NISCharts) {
            NISCharts.bar('ceo-chart-groups', { items: ch.groups_breakdown || [] });
            NISCharts.bar('ceo-chart-subjects', { items: ch.subjects_breakdown || [], color: 'var(--success)' });
            NISCharts.donut('ceo-chart-security', {
                centerLabel: 'Sec Events',
                centerValue: st.security_events || 0,
                segments: ch.security_breakdown || [],
            });
        }
        main.querySelectorAll('.btn-copy-url').forEach(btn => {
            btn.addEventListener('click', async () => {
                const text = btn.dataset.copy || '';
                try {
                    await navigator.clipboard?.writeText(text);
                    NIS.toast('تم نسخ رابط البوابة بنجاح.', 'ok');
                } catch {
                    NIS.toast('Copied: ' + text, 'info');
                }
            });
        });
        main.querySelector('#dash-refresh').addEventListener('click', () => renderDashboard(main));
        main.querySelector('#go-edit-slugs').addEventListener('click', () => renderSection('settings'));
    }

    // =========================================================================
    // 2) Subjects & Draft -> Open Gate
    // =========================================================================
    async function renderSubjects(main) {
        await preloadRefs();
        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>Subjects &amp; Courses</h2>
                    <p class="bidi-auto" dir="auto">أي مادة جديدة تبدأ في وضع المسودة (Draft) حتى تراجعها وتفتحها، ويمكنك التعديل عليها وهي مفتوحة دائماً</p>
                </div>
                <button type="button" class="btn btn-primary btn-sm" id="ceo-add-sub">+ Add New Subject</button>
            </div>
            <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                <thead><tr><th>Subject</th><th>Content</th><th>Student Visibility</th><th>Navigation Mode</th><th>Actions</th></tr></thead>
                <tbody>${state.subjects.map(s => `
                    <tr>
                        <td data-label="Subject">
                            <div class="flex-gap">
                                <span style="width:14px;height:14px;border-radius:4px;background:${esc(s.accent_color)};display:inline-block;flex-shrink:0;"></span>
                                <strong class="bidi-auto" dir="auto">${esc(s.title)}</strong>
                                <span class="badge badge-muted mono-num">${esc(s.code_tag || '')}</span>
                            </div>
                            <div class="form-hint bidi-auto" dir="auto">${esc(s.description || '')}</div>
                        </td>
                        <td data-label="Content" class="mono-num">${s.section_count} Sec • ${s.lecture_count} Lec • ${s.quiz_count} Qz</td>
                        <td data-label="Student Visibility">
                            <button type="button" class="btn ${s.is_published == 1 ? 'btn-success' : 'btn-outline'} btn-xs btn-tog-sub"
                                data-id="${s.id}" data-field="is_published" data-val="${s.is_published == 1 ? '0' : '1'}">
                                ${s.is_published == 1 ? '✓ Open to Students' : '🔒 Draft (Review Mode)'}
                            </button>
                        </td>
                        <td data-label="Navigation Mode">
                            <button type="button" class="btn ${s.free_navigation == 1 ? 'btn-accent' : 'btn-ghost'} btn-xs btn-tog-sub"
                                data-id="${s.id}" data-field="free_navigation" data-val="${s.free_navigation == 1 ? '0' : '1'}">
                                ${s.free_navigation == 1 ? 'Free Jump ON' : 'Sequential Order'}
                            </button>
                        </td>
                        <td data-label="Actions">
                            <div class="flex-gap">
                                <button type="button" class="btn btn-primary btn-xs btn-cur-sub" data-id="${s.id}">Manage Content</button>
                                <button type="button" class="btn btn-outline btn-xs btn-ed-sub" data-id="${s.id}">Edit</button>
                                <button type="button" class="btn btn-danger btn-xs btn-dl-sub" data-id="${s.id}">Delete</button>
                            </div>
                        </td>
                    </tr>
                `).join('')}</tbody>
            </table></div>
        `;

        main.querySelector('#ceo-add-sub').addEventListener('click', () => openSubjectModal(null, () => renderSubjects(main)));
        main.querySelectorAll('.btn-tog-sub').forEach(b => b.addEventListener('click', async () => {
            await NIS.api(API, 'subject_toggle', { method: 'POST', body: { id: Number(b.dataset.id), field: b.dataset.field, value: b.dataset.val === '1' } });
            NIS.toast('تم تحديث حالة المادة فوراً.', 'ok');
            renderSubjects(main);
        }));
        main.querySelectorAll('.btn-cur-sub').forEach(b => b.addEventListener('click', () => {
            NISStaffTools.renderCurriculumManager(main, { apiUrl: API, subjects: state.subjects, perms: ALL_PERMS, isCeo: true, selectedSubjectId: Number(b.dataset.id) });
        }));
        main.querySelectorAll('.btn-ed-sub').forEach(b => b.addEventListener('click', () => {
            openSubjectModal(state.subjects.find(x => x.id == b.dataset.id), () => renderSubjects(main));
        }));
        main.querySelectorAll('.btn-dl-sub').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('حذف هذه المادة بكل سكاشنها ومحاضراتها وامتحاناتها؟')) return;
            await NIS.api(API, 'subject_delete', { method: 'POST', body: { id: Number(b.dataset.id) } });
            NIS.toast('تم حذف المادة.', 'ok');
            renderSubjects(main);
        }));
    }

    function openSubjectModal(sub, onDone) {
        const modal = NIS.openModal(sub ? 'Edit Subject (Live Editable)' : 'Create New Subject (Starts in Draft)', `
            <form id="sub-modal-form">
                <div class="form-row">
                    <div class="form-group">
                        <label>Subject Title (اسم المادة)</label>
                        <input type="text" class="form-control bidi-auto" dir="auto" id="sf-title" value="${esc(sub?.title || '')}" placeholder="مثال: VB6 أو SQL أو Math" required>
                    </div>
                    <div class="form-group">
                        <label>Code Tag</label>
                        <input type="text" class="form-control mono-num" id="sf-code" value="${esc(sub?.code_tag || '')}" placeholder="e.g. VB6-202">
                    </div>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea class="form-control bidi-auto" dir="auto" id="sf-desc">${esc(sub?.description || '')}</textarea>
                </div>
                <div class="form-row-3">
                    <div class="form-group"><label>Icon Short Text</label><input type="text" class="form-control" id="sf-icon" value="${esc(sub?.icon_label || 'NIS')}" maxlength="10"></div>
                    <div class="form-group"><label>Accent Color</label><input type="color" class="form-control" id="sf-color" value="${esc(sub?.accent_color || '#1D63ED')}" style="height:42px;padding:4px;"></div>
                    <div class="form-group"><label>Order</label><input type="number" class="form-control mono-num" id="sf-order" value="${sub?.sort_order || (state.subjects.length + 1)}" min="1"></div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Visibility Status</label>
                        <select class="form-control" id="sf-pub">
                            <option value="0" ${(!sub || sub.is_published == 0) ? 'selected' : ''}>Draft (Review First before opening)</option>
                            <option value="1" ${(sub && sub.is_published == 1) ? 'selected' : ''}>Open / Published to Students</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Lecture Navigation</label>
                        <select class="form-control" id="sf-fnav">
                            <option value="0" ${(!sub || sub.free_navigation == 0) ? 'selected' : ''}>Sequential (Must finish previous)</option>
                            <option value="1" ${(sub && sub.free_navigation == 1) ? 'selected' : ''}>Free Navigation Allowed</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Save Subject</button>
            </form>
        `, true);

        modal.querySelector('#sub-modal-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                await NIS.api(API, 'subject_save', {
                    method: 'POST',
                    body: {
                        id: sub?.id || 0,
                        title: modal.querySelector('#sf-title').value.trim(),
                        code_tag: modal.querySelector('#sf-code').value.trim(),
                        description: modal.querySelector('#sf-desc').value.trim(),
                        icon_label: modal.querySelector('#sf-icon').value.trim(),
                        accent_color: modal.querySelector('#sf-color').value,
                        sort_order: Number(modal.querySelector('#sf-order').value) || 1,
                        is_published: modal.querySelector('#sf-pub').value === '1',
                        free_navigation: modal.querySelector('#sf-fnav').value === '1',
                    },
                });
                NIS.closeModal();
                NIS.toast('تم حفظ المادة بنجاح.', 'ok');
                onDone();
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    // =========================================================================
    // 3) Students Roster (2,223+ Sync + CRUD + Full Profile Modal)
    // =========================================================================
    async function renderStudents(main) {
        const d = await NIS.api(API, 'students_list', {
            params: { page: state.studentPage, q: state.studentQ, group_id: state.studentGroup, status: state.studentStatus },
        });
        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>Students Roster (<span class="mono-num">${d.total}</span>)</h2>
                    <p class="bidi-auto" dir="auto">إضافة، تعديل، كتم، حظر، حذف، ومزامنة كشف الـ 2,223 طالب</p>
                </div>
                <div class="flex-gap">
                    <button type="button" class="btn btn-outline btn-sm" id="btn-sync-php">↻ Sync students.php</button>
                    <button type="button" class="btn btn-primary btn-sm" id="btn-add-student">+ Add Student</button>
                </div>
            </div>

            <div class="card card-pad" style="margin-bottom:14px;">
                <div class="flex-gap">
                    <input type="search" id="flt-st-q" class="form-control bidi-auto" dir="auto" style="flex:1;min-width:200px;" placeholder="بحث بالاسم أو الكود..." value="${esc(state.studentQ)}">
                    <select id="flt-st-grp" class="form-control" style="width:auto;">
                        <option value="0">All Groups</option>
                        ${state.groups.map(g => `<option value="${g.id}" ${state.studentGroup == g.id ? 'selected' : ''}>${esc(g.group_code)}</option>`).join('')}
                    </select>
                    <select id="flt-st-stat" class="form-control" style="width:auto;">
                        <option value="">All Status</option>
                        <option value="active" ${state.studentStatus === 'active' ? 'selected' : ''}>Active</option>
                        <option value="muted" ${state.studentStatus === 'muted' ? 'selected' : ''}>Muted</option>
                        <option value="banned" ${state.studentStatus === 'banned' ? 'selected' : ''}>Banned</option>
                    </select>
                    <button type="button" class="btn btn-primary btn-sm" id="flt-st-go">Filter</button>
                </div>
            </div>

            <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                <thead><tr><th>Code</th><th>Full Name</th><th>Group</th><th>Status / Strikes</th><th>Devices</th><th>Actions</th></tr></thead>
                <tbody>${d.students.map(s => `
                    <tr>
                        <td data-label="Code" class="mono-num"><strong>${esc(s.student_code)}</strong></td>
                        <td data-label="Full Name"><span class="bidi-auto" dir="auto">${esc(s.full_name)}</span></td>
                        <td data-label="Group"><span class="badge badge-muted">${esc(s.group_code || 'NG')}</span></td>
                        <td data-label="Status / Strikes">
                            <span class="badge ${s.status === 'active' ? 'badge-success' : (s.status === 'muted' ? 'badge-warning' : 'badge-danger')}">${esc(s.status)}</span>
                            ${s.strike_count > 0 ? `<span class="badge badge-danger mono-num">⚠ ${s.strike_count}</span>` : ''}
                        </td>
                        <td data-label="Devices" class="mono-num"><span class="badge ${s.device_count >= 2 ? 'badge-warning' : 'badge-muted'}">${s.device_count} dev</span></td>
                        <td data-label="Actions">
                            <div class="flex-gap">
                                <button type="button" class="btn btn-primary btn-xs btn-st-prof" data-id="${s.id}">Profile</button>
                                <button type="button" class="btn btn-outline btn-xs btn-st-ed" data-id="${s.id}">Edit</button>
                                <button type="button" class="btn btn-danger btn-xs btn-st-dl" data-id="${s.id}">Delete</button>
                            </div>
                        </td>
                    </tr>
                `).join('')}</tbody>
            </table></div>

            <div class="flex-between" style="margin-top:14px;">
                <span class="form-hint mono-num">Page ${d.page} of ${d.total_pages} (${d.total} students)</span>
                <div class="flex-gap">
                    <button type="button" class="btn btn-outline btn-xs" id="st-prev" ${d.page <= 1 ? 'disabled' : ''}>← Prev</button>
                    <button type="button" class="btn btn-outline btn-xs" id="st-next" ${d.page >= d.total_pages ? 'disabled' : ''}>Next →</button>
                </div>
            </div>
        `;

        const applyFlt = () => {
            state.studentPage = 1;
            state.studentQ = main.querySelector('#flt-st-q').value.trim();
            state.studentGroup = Number(main.querySelector('#flt-st-grp').value) || 0;
            state.studentStatus = main.querySelector('#flt-st-stat').value;
            renderStudents(main);
        };
        main.querySelector('#flt-st-go').addEventListener('click', applyFlt);
        main.querySelector('#st-prev').addEventListener('click', () => { state.studentPage--; renderStudents(main); });
        main.querySelector('#st-next').addEventListener('click', () => { state.studentPage++; renderStudents(main); });
        main.querySelector('#btn-add-student').addEventListener('click', () => openStudentModal(null, () => renderStudents(main)));
        main.querySelector('#btn-sync-php').addEventListener('click', async () => {
            const r = await NIS.api(API, 'sync_students_file', { method: 'POST' });
            NIS.toast(`تمت المزامنة: أُضيف ${r.imported} طالب جديد من أصل ${r.total_file} في students.php.`, 'ok');
            renderStudents(main);
        });
        main.querySelectorAll('.btn-st-ed').forEach(b => b.addEventListener('click', () => {
            openStudentModal(d.students.find(x => x.id == b.dataset.id), () => renderStudents(main));
        }));
        main.querySelectorAll('.btn-st-dl').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('حذف هذا الطالب نهائياً من قاعدة البيانات؟')) return;
            await NIS.api(API, 'student_delete', { method: 'POST', body: { id: Number(b.dataset.id) } });
            NIS.toast('تم حذف الطالب.', 'ok');
            renderStudents(main);
        }));
        main.querySelectorAll('.btn-st-prof').forEach(b => b.addEventListener('click', () => openStudentProfileModal(Number(b.dataset.id))));
    }

    function openStudentModal(st, onDone) {
        const modal = NIS.openModal(st ? 'Edit Student' : 'Add New Student', `
            <form id="st-ed-form">
                <div class="form-row">
                    <div class="form-group"><label>Student Code</label><input type="text" class="form-control mono-num" id="stm-code" value="${esc(st?.student_code || '')}" required></div>
                    <div class="form-group">
                        <label>Study Group</label>
                        <select class="form-control" id="stm-grp">
                            ${state.groups.map(g => `<option value="${g.id}" ${(st?.group_id == g.id || (!st && g.is_default == 1)) ? 'selected' : ''}>${esc(g.group_name)}</option>`).join('')}
                        </select>
                    </div>
                </div>
                <div class="form-group"><label>Full Name (الاسم الكامل)</label><input type="text" class="form-control bidi-auto" dir="auto" id="stm-name" value="${esc(st?.full_name || '')}" required></div>
                <div class="form-row">
                    <div class="form-group"><label>Phone (Optional)</label><input type="text" class="form-control mono-num" id="stm-phone" value="${esc(st?.phone || '')}"></div>
                    <div class="form-group">
                        <label>Status</label>
                        <select class="form-control" id="stm-status">
                            <option value="active" ${(!st || st.status === 'active') ? 'selected' : ''}>Active</option>
                            <option value="muted" ${st?.status === 'muted' ? 'selected' : ''}>Muted (No Comments)</option>
                            <option value="banned" ${st?.status === 'banned' ? 'selected' : ''}>Banned (Blocked Login)</option>
                        </select>
                    </div>
                </div>
                <div class="form-group"><label>Ban / Note Reason</label><input type="text" class="form-control bidi-auto" dir="auto" id="stm-reason" value="${esc(st?.ban_reason || '')}"></div>
                ${st ? `<label class="perm-toggle" style="margin-bottom:14px;"><input type="checkbox" id="stm-reset-strikes"> <span>Reset Bad-Word Strikes to 0</span></label>` : ''}
                <button type="submit" class="btn btn-primary btn-block">Save Student</button>
            </form>
        `);
        modal.querySelector('#st-ed-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                await NIS.api(API, 'student_save', {
                    method: 'POST',
                    body: {
                        id: st?.id || 0,
                        student_code: modal.querySelector('#stm-code').value.trim(),
                        full_name: modal.querySelector('#stm-name').value.trim(),
                        group_id: Number(modal.querySelector('#stm-grp').value) || 0,
                        phone: modal.querySelector('#stm-phone').value.trim(),
                        status: modal.querySelector('#stm-status').value,
                        ban_reason: modal.querySelector('#stm-reason').value.trim(),
                        reset_strikes: Boolean(modal.querySelector('#stm-reset-strikes')?.checked),
                    },
                });
                NIS.closeModal();
                NIS.toast('تم حفظ بيانات الطالب.', 'ok');
                onDone();
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    async function openStudentProfileModal(studentId) {
        const d = await NIS.api(API, 'student_profile', { params: { student_id: studentId } });
        const s = d.student;
        NIS.openModal(`Student Profile — ${s.full_name}`, `
            <div class="flex-gap" style="margin-bottom:14px;">
                <span class="badge badge-primary mono-num">Code: ${esc(s.student_code)}</span>
                <span class="badge badge-muted">${esc(s.group_name || 'NG')}</span>
                <span class="badge ${s.status === 'active' ? 'badge-success' : 'badge-danger'}">${esc(s.status.toUpperCase())}</span>
                <span class="badge badge-warning mono-num">Devices: ${d.devices.length}</span>
                <span class="badge badge-danger mono-num">Strikes: ${s.strike_count}</span>
            </div>

            <h4 style="margin:10px 0 6px;">Logged Devices (${d.devices.length})</h4>
            ${d.devices.length ? `<div class="table-wrap mobile-cards" style="margin-bottom:14px;"><table class="nis-table stack-mobile">
                <thead><tr><th>Device</th><th>IP</th><th>Logins</th><th>Last Seen</th></tr></thead>
                <tbody>${d.devices.map(dv => `<tr><td data-label="Device">${esc(dv.device_label)}</td><td data-label="IP" class="mono-num">${esc(dv.ip_address)}</td><td data-label="Logins" class="mono-num">${dv.login_count}</td><td data-label="Last Seen" class="mono-num">${esc(dv.last_seen_at)}</td></tr>`).join('')}</tbody>
            </table></div>` : '<p class="form-hint">No devices recorded yet.</p>'}

            <h4 style="margin:10px 0 6px;">Quiz Attempts (${d.attempts.length})</h4>
            ${d.attempts.length ? `<div class="table-wrap mobile-cards" style="margin-bottom:14px;"><table class="nis-table stack-mobile">
                <thead><tr><th>Quiz</th><th>Score</th><th>Date</th></tr></thead>
                <tbody>${d.attempts.map(a => `<tr><td data-label="Quiz"><span class="bidi-auto" dir="auto">${esc(a.quiz_title)}</span></td><td data-label="Score" class="mono-num"><strong>${a.score}/${a.total_questions} (${a.percent}%)</strong></td><td data-label="Date" class="mono-num">${esc(a.submitted_at)}</td></tr>`).join('')}</tbody>
            </table></div>` : '<p class="form-hint">No quizzes taken.</p>'}

            ${d.strikes.length ? `
                <h4 style="margin:10px 0 6px;color:var(--danger);">Profanity Strikes Evidence (${d.strikes.length})</h4>
                ${d.strikes.map(k => `<div style="padding:8px 10px;border-radius:8px;background:var(--danger-soft);margin-bottom:6px;font-size:0.84rem;"><strong class="mono-num">${esc(k.created_at)}</strong> — Matched: <strong>${esc(k.matched_word)}</strong><div class="bidi-auto" dir="auto">${esc(k.attempted_text)}</div></div>`).join('')}
            ` : ''}
        `, true);
    }

    // =========================================================================
    // 4) Dynamic Study Groups (NG Default Protected)
    // =========================================================================
    async function renderGroups(main) {
        await preloadRefs();
        main.innerHTML = `
            <div class="panel-header">
                <div><h2>Study Groups</h2><p class="bidi-auto" dir="auto">تعديل وإضافة وحذف المجموعات (مع بقاء NG كمجموعة افتراضية للطلاب)</p></div>
                <button type="button" class="btn btn-primary btn-sm" id="ceo-add-grp">+ Add Group</button>
            </div>
            <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                <thead><tr><th>Code</th><th>Group Name</th><th>Students</th><th>Leaders</th><th>Actions</th></tr></thead>
                <tbody>${state.groups.map(g => `
                    <tr>
                        <td data-label="Code" class="mono-num"><strong>${esc(g.group_code)}</strong> ${g.is_default == 1 ? '<span class="badge badge-info">DEFAULT</span>' : ''}</td>
                        <td data-label="Group Name"><span class="bidi-auto" dir="auto">${esc(g.group_name)}</span></td>
                        <td data-label="Students" class="mono-num">${g.student_count}</td>
                        <td data-label="Leaders" class="mono-num">${g.leader_count}</td>
                        <td data-label="Actions">
                            <div class="flex-gap">
                                <button type="button" class="btn btn-outline btn-xs btn-ed-grp" data-id="${g.id}">Edit</button>
                                ${g.is_default == 1 ? '' : `<button type="button" class="btn btn-danger btn-xs btn-dl-grp" data-id="${g.id}">Delete</button>`}
                            </div>
                        </td>
                    </tr>
                `).join('')}</tbody>
            </table></div>
        `;
        main.querySelector('#ceo-add-grp').addEventListener('click', () => openGroupModal(null, () => renderGroups(main)));
        main.querySelectorAll('.btn-ed-grp').forEach(b => b.addEventListener('click', () => openGroupModal(state.groups.find(x => x.id == b.dataset.id), () => renderGroups(main))));
        main.querySelectorAll('.btn-dl-grp').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('حذف المجموعة؟ سيتم نقل طلابها تلقائياً للمجموعة الافتراضية NG.')) return;
            await NIS.api(API, 'group_delete', { method: 'POST', body: { id: Number(b.dataset.id) } });
            NIS.toast('تم حذف المجموعة.', 'ok');
            renderGroups(main);
        }));
    }

    function openGroupModal(grp, onDone) {
        const modal = NIS.openModal(grp ? 'Edit Group' : 'New Study Group', `
            <form id="grp-form">
                <div class="form-group"><label>Group Code (e.g. G3)</label><input type="text" class="form-control mono-num" id="gf-code" value="${esc(grp?.group_code || '')}" ${grp?.is_default == 1 ? 'readonly' : ''} required></div>
                <div class="form-group"><label>Group Display Name</label><input type="text" class="form-control bidi-auto" dir="auto" id="gf-name" value="${esc(grp?.group_name || '')}" required></div>
                <button type="submit" class="btn btn-primary btn-block">Save Group</button>
            </form>
        `);
        modal.querySelector('#grp-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                await NIS.api(API, 'group_save', { method: 'POST', body: { id: grp?.id || 0, group_code: modal.querySelector('#gf-code').value.trim(), group_name: modal.querySelector('#gf-name').value.trim(), is_active: 1 } });
                NIS.closeModal();
                NIS.toast('تم حفظ المجموعة.', 'ok');
                onDone();
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    // =========================================================================
    // 5) Teachers Directory
    // =========================================================================
    async function renderTeachers(main) {
        await preloadRefs();
        const d = await NIS.api(API, 'teachers_list');
        const list = d.teachers || [];
        main.innerHTML = `
            <div class="panel-header">
                <div><h2>Teachers Directory</h2><p class="bidi-auto" dir="auto">إضافة وحذف وتعديل المدرسين وتخصيص مادة أو أكثر أو كل المواد لكل مدرس</p></div>
                <button type="button" class="btn btn-primary btn-sm" id="ceo-add-tch">+ Add Teacher</button>
            </div>
            <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                <thead><tr><th>Username</th><th>Full Name</th><th>Assigned Subjects</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>${list.map(t => `
                    <tr>
                        <td data-label="Username" class="mono-num"><strong>${esc(t.username)}</strong></td>
                        <td data-label="Full Name"><span class="bidi-auto" dir="auto">${esc(t.full_name)}</span><div class="form-hint"><span class="bidi-auto" dir="auto">${esc(t.specialty || '')}</span></div></td>
                        <td data-label="Assigned Subjects">${t.all_subjects == 1 ? '<span class="badge badge-primary">All Subjects</span>' : (t.subject_ids.map(id => `<span class="badge badge-muted bidi-auto" dir="auto">${esc(state.subjects.find(s => s.id == id)?.title || ('#' + id))}</span>`).join(' ') || '<span class="form-hint">None</span>')}</td>
                        <td data-label="Status"><span class="badge ${t.is_active == 1 ? 'badge-success' : 'badge-danger'}">${t.is_active == 1 ? 'Active' : 'Disabled'}</span></td>
                        <td data-label="Actions">
                            <div class="flex-gap">
                                <button type="button" class="btn btn-outline btn-xs btn-ed-t" data-id="${t.id}">Edit</button>
                                <button type="button" class="btn btn-danger btn-xs btn-dl-t" data-id="${t.id}">Delete</button>
                            </div>
                        </td>
                    </tr>
                `).join('')}</tbody>
            </table></div>
        `;
        main.querySelector('#ceo-add-tch').addEventListener('click', () => openTeacherModal(null, () => renderTeachers(main)));
        main.querySelectorAll('.btn-ed-t').forEach(b => b.addEventListener('click', () => openTeacherModal(list.find(x => x.id == b.dataset.id), () => renderTeachers(main))));
        main.querySelectorAll('.btn-dl-t').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('حذف هذا المدرس نهائياً؟')) return;
            await NIS.api(API, 'teacher_delete', { method: 'POST', body: { id: Number(b.dataset.id) } });
            NIS.toast('تم حذف المدرس.', 'ok');
            renderTeachers(main);
        }));
    }

    function openTeacherModal(t, onDone) {
        const modal = NIS.openModal(t ? 'Edit Teacher' : 'Add New Teacher', `
            <form id="tch-form">
                <div class="form-row">
                    <div class="form-group"><label>Username</label><input type="text" class="form-control" id="tf-user" value="${esc(t?.username || '')}" required></div>
                    <div class="form-group"><label>Password ${t ? '(Leave blank to keep)' : '(Required)'}</label><input type="password" class="form-control" id="tf-pass" ${t ? '' : 'required'}></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Full Name</label><input type="text" class="form-control bidi-auto" dir="auto" id="tf-name" value="${esc(t?.full_name || '')}" required></div>
                    <div class="form-group"><label>Specialty</label><input type="text" class="form-control bidi-auto" dir="auto" id="tf-spec" value="${esc(t?.specialty || '')}"></div>
                </div>
                <label class="perm-toggle" style="margin-bottom:10px;"><input type="checkbox" id="tf-all" ${t?.all_subjects == 1 ? 'checked' : ''}> <span>Grant Access to ALL Subjects</span></label>
                <div class="form-group">
                    <label>Or Select Specific Subjects</label>
                    <div class="perm-grid">
                        ${state.subjects.map(s => `<label class="perm-toggle"><input type="checkbox" class="tf-sub-cb" value="${s.id}" ${(t?.subject_ids || []).includes(Number(s.id)) ? 'checked' : ''}><span class="bidi-auto" dir="auto">${esc(s.title)}</span></label>`).join('')}
                    </div>
                </div>
                <label class="perm-toggle" style="margin-bottom:14px;"><input type="checkbox" id="tf-act" ${(!t || t.is_active == 1) ? 'checked' : ''}> <span>Account Active</span></label>
                <button type="submit" class="btn btn-primary btn-block">Save Teacher</button>
            </form>
        `, true);
        modal.querySelector('#tch-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const sIds = [...modal.querySelectorAll('.tf-sub-cb:checked')].map(x => Number(x.value));
            try {
                await NIS.api(API, 'teacher_save', {
                    method: 'POST',
                    body: {
                        id: t?.id || 0,
                        username: modal.querySelector('#tf-user').value.trim(),
                        password: modal.querySelector('#tf-pass').value,
                        full_name: modal.querySelector('#tf-name').value.trim(),
                        specialty: modal.querySelector('#tf-spec').value.trim(),
                        all_subjects: modal.querySelector('#tf-all').checked,
                        subject_ids: sIds,
                        is_active: modal.querySelector('#tf-act').checked,
                    },
                });
                NIS.closeModal();
                NIS.toast('تم حفظ بيانات المدرس.', 'ok');
                onDone();
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    // =========================================================================
    // 6) Group Leaders Directory
    // =========================================================================
    async function renderLeaders(main) {
        await preloadRefs();
        const d = await NIS.api(API, 'leaders_list');
        const list = d.leaders || [];
        main.innerHTML = `
            <div class="panel-header">
                <div><h2>Group Leaders Directory</h2><p class="bidi-auto" dir="auto">قادة المجموعات — يتابعون طلاب مجموعاتهم ويتواصلون معهم ومعك (وأي صلاحية إضافية تحددها من قسم الصلاحيات)</p></div>
                <button type="button" class="btn btn-primary btn-sm" id="ceo-add-ldr">+ Add Group Leader</button>
            </div>
            <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                <thead><tr><th>Username</th><th>Leader Name</th><th>Assigned Groups</th><th>Assigned Subjects</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>${list.map(l => `
                    <tr>
                        <td data-label="Username" class="mono-num"><strong>${esc(l.username)}</strong></td>
                        <td data-label="Leader Name"><span class="bidi-auto" dir="auto">${esc(l.full_name)}</span> ${l.student_code ? `<div class="form-hint mono-num">Code: ${esc(l.student_code)}</div>` : ''}</td>
                        <td data-label="Assigned Groups">${l.group_ids.map(id => `<span class="badge badge-accent">${esc(state.groups.find(g => g.id == id)?.group_code || ('#' + id))}</span>`).join(' ') || '<span class="form-hint">None</span>'}</td>
                        <td data-label="Assigned Subjects">${l.all_subjects == 1 ? '<span class="badge badge-primary">All</span>' : (l.subject_ids.map(id => `<span class="badge badge-muted bidi-auto" dir="auto">${esc(state.subjects.find(s => s.id == id)?.title || ('#' + id))}</span>`).join(' ') || '<span class="form-hint">None</span>')}</td>
                        <td data-label="Status"><span class="badge ${l.is_active == 1 ? 'badge-success' : 'badge-danger'}">${l.is_active == 1 ? 'Active' : 'Disabled'}</span></td>
                        <td data-label="Actions">
                            <div class="flex-gap">
                                <button type="button" class="btn btn-outline btn-xs btn-ed-l" data-id="${l.id}">Edit</button>
                                <button type="button" class="btn btn-danger btn-xs btn-dl-l" data-id="${l.id}">Delete</button>
                            </div>
                        </td>
                    </tr>
                `).join('')}</tbody>
            </table></div>
        `;
        main.querySelector('#ceo-add-ldr').addEventListener('click', () => openLeaderModal(null, () => renderLeaders(main)));
        main.querySelectorAll('.btn-ed-l').forEach(b => b.addEventListener('click', () => openLeaderModal(list.find(x => x.id == b.dataset.id), () => renderLeaders(main))));
        main.querySelectorAll('.btn-dl-l').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('حذف هذا القائد؟')) return;
            await NIS.api(API, 'leader_delete', { method: 'POST', body: { id: Number(b.dataset.id) } });
            NIS.toast('تم حذف القائد.', 'ok');
            renderLeaders(main);
        }));
    }

    function openLeaderModal(l, onDone) {
        const modal = NIS.openModal(l ? 'Edit Group Leader' : 'Add New Group Leader', `
            <form id="ldr-form">
                <div class="form-row">
                    <div class="form-group"><label>Username</label><input type="text" class="form-control" id="lf-user" value="${esc(l?.username || '')}" required></div>
                    <div class="form-group"><label>Password ${l ? '(Leave blank to keep)' : '(Required)'}</label><input type="password" class="form-control" id="lf-pass" ${l ? '' : 'required'}></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Leader Full Name</label><input type="text" class="form-control bidi-auto" dir="auto" id="lf-name" value="${esc(l?.full_name || '')}" required></div>
                    <div class="form-group"><label>Student Code (Optional)</label><input type="text" class="form-control mono-num" id="lf-code" value="${esc(l?.student_code || '')}"></div>
                </div>
                <div class="form-group">
                    <label>Assigned Groups (المجموعات التي يقودها)</label>
                    <div class="perm-grid">
                        ${state.groups.map(g => `<label class="perm-toggle"><input type="checkbox" class="lf-grp-cb" value="${g.id}" ${(l?.group_ids || []).includes(Number(g.id)) ? 'checked' : ''}><span class="bidi-auto" dir="auto">${esc(g.group_name)}</span></label>`).join('')}
                    </div>
                </div>
                <label class="perm-toggle" style="margin-bottom:10px;"><input type="checkbox" id="lf-all" ${l?.all_subjects == 1 ? 'checked' : ''}> <span>Grant Access to ALL Subjects</span></label>
                <div class="form-group">
                    <label>Assigned Subjects</label>
                    <div class="perm-grid">
                        ${state.subjects.map(s => `<label class="perm-toggle"><input type="checkbox" class="lf-sub-cb" value="${s.id}" ${(l?.subject_ids || []).includes(Number(s.id)) ? 'checked' : ''}><span class="bidi-auto" dir="auto">${esc(s.title)}</span></label>`).join('')}
                    </div>
                </div>
                <label class="perm-toggle" style="margin-bottom:14px;"><input type="checkbox" id="lf-act" ${(!l || l.is_active == 1) ? 'checked' : ''}> <span>Account Active</span></label>
                <button type="submit" class="btn btn-primary btn-block">Save Leader</button>
            </form>
        `, true);
        modal.querySelector('#ldr-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                await NIS.api(API, 'leader_save', {
                    method: 'POST',
                    body: {
                        id: l?.id || 0,
                        username: modal.querySelector('#lf-user').value.trim(),
                        password: modal.querySelector('#lf-pass').value,
                        full_name: modal.querySelector('#lf-name').value.trim(),
                        student_code: modal.querySelector('#lf-code').value.trim(),
                        all_subjects: modal.querySelector('#lf-all').checked,
                        group_ids: [...modal.querySelectorAll('.lf-grp-cb:checked')].map(x => Number(x.value)),
                        subject_ids: [...modal.querySelectorAll('.lf-sub-cb:checked')].map(x => Number(x.value)),
                        is_active: modal.querySelector('#lf-act').checked,
                    },
                });
                NIS.closeModal();
                NIS.toast('تم حفظ بيانات القائد.', 'ok');
                onDone();
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    // =========================================================================
    // 7) Granular CEO Permissions Control Center (قسم الصلاحيات — سيطرة تامة!)
    // =========================================================================
    async function renderPermissionsMatrix(main) {
        const d = await NIS.api(API, 'permissions_overview');
        const cat = d.catalog || {};
        const renderGroupCards = (title, role, items) => `
            <h3 style="margin:18px 0 10px;">${title} (${items.length})</h3>
            ${items.length ? items.map(u => `
                <div class="card card-pad" style="margin-bottom:12px;" data-perm-card="${role}_${u.id}">
                    <div class="flex-between" style="margin-bottom:8px;">
                        <div>
                            <strong class="bidi-auto" dir="auto">${esc(u.full_name)}</strong>
                            <span class="badge badge-muted mono-num" style="margin-left:6px;">@${esc(u.username)}</span>
                        </div>
                        <button type="button" class="btn btn-primary btn-xs btn-save-perms" data-role="${role}" data-id="${u.id}">Save Permissions</button>
                    </div>
                    <div class="perm-grid">
                        ${Object.entries(cat).map(([pk, info]) => `
                            <label class="perm-toggle">
                                <input type="checkbox" data-pk="${pk}" ${u.permissions[pk] ? 'checked' : ''}>
                                <span class="bidi-auto" dir="auto">${esc(info.label_ar)}<div class="form-hint">${esc(info.label_en)}</div></span>
                            </label>
                        `).join('')}
                    </div>
                </div>
            `).join('') : '<div class="empty-state">No accounts in this role yet.</div>'}
        `;

        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>Permissions Control Center (قسم الصلاحيات)</h2>
                    <p class="bidi-auto" dir="auto">سيطرة تامة: حدّد بدقة لكل مدرس ولكل قائد ما يُسمح له بفعله داخل المنصة</p>
                </div>
            </div>
            ${renderGroupCards('Teachers Permissions', 'teacher', d.teachers || [])}
            ${renderGroupCards('Group Leaders Permissions', 'leader', d.leaders || [])}
        `;

        main.querySelectorAll('.btn-save-perms').forEach(btn => {
            btn.addEventListener('click', async () => {
                const role = btn.dataset.role;
                const id = Number(btn.dataset.id);
                const card = main.querySelector(`[data-perm-card="${role}_${id}"]`);
                const perms = {};
                card.querySelectorAll('input[data-pk]').forEach(cb => { perms[cb.dataset.pk] = cb.checked; });
                try {
                    await NIS.api(API, 'permissions_save', { method: 'POST', body: { target_role: role, target_id: id, permissions: perms } });
                    NIS.toast('تم حفظ الصلاحيات وتفعيلها فوراً!', 'ok');
                } catch (err) { NIS.toast(err.message, 'err'); }
            });
        });
    }

    // =========================================================================
    // 8) Profanity Dictionary & Blocked Attempts Strikes
    // =========================================================================
    async function renderProfanity(main) {
        const d = await NIS.api(API, 'banned_words_list');
        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>Bad-Word Filter &amp; Profanity Strikes</h2>
                    <p class="bidi-auto" dir="auto">قائمة الألفاظ الممنوعة وسجل كل محاولات الشتم التي تم حظرها مع إمكانية فك الكتم</p>
                </div>
            </div>

            <div class="card card-pad" style="margin-bottom:18px;">
                <form id="bw-add-form" class="flex-gap" style="margin-bottom:14px;">
                    <input type="text" id="bw-inp" class="form-control bidi-auto" dir="auto" style="flex:1;" placeholder="أضف كلمة ممنوعة جديدة (عربي / إنجليزي / فرانكو)..." required>
                    <button type="submit" class="btn btn-primary btn-sm">+ Add Banned Word</button>
                </form>
                <div class="flex-gap">
                    ${(d.words || []).map(w => `
                        <span class="badge badge-danger">
                            <span class="bidi-auto" dir="auto">${esc(w.word)}</span>
                            <button type="button" class="btn-del-bw" data-id="${w.id}" style="border:0;background:none;color:inherit;cursor:pointer;font-weight:800;">×</button>
                        </span>
                    `).join('')}
                </div>
            </div>

            <div class="card card-pad">
                <h3 style="margin:0 0 12px;">Blocked Profanity Attempts &amp; Strikes (${(d.strikes || []).length})</h3>
                ${(d.strikes || []).length ? `
                    <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                        <thead><tr><th>Student</th><th>Matched Word</th><th>Attempted Text (Evidence)</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>${d.strikes.map(s => `
                            <tr>
                                <td data-label="Student"><strong class="bidi-auto" dir="auto">${esc(s.student_name)}</strong><div class="form-hint mono-num">${esc(s.student_code)} • ${esc(s.created_at)}</div></td>
                                <td data-label="Matched Word"><span class="badge badge-danger">${esc(s.matched_word)}</span></td>
                                <td data-label="Evidence"><span class="bidi-auto" dir="auto">${esc(s.attempted_text)}</span></td>
                                <td data-label="Status"><span class="badge ${s.student_status === 'muted' ? 'badge-danger' : 'badge-warning'}">${esc(s.student_status)} (${s.strike_count})</span></td>
                                <td data-label="Action">${s.student_status === 'muted' ? `<button type="button" class="btn btn-success btn-xs btn-unmute" data-sid="${s.student_id}">Unmute</button>` : '—'}</td>
                            </tr>
                        `).join('')}</tbody>
                    </table></div>
                ` : '<div class="empty-state">Zero bad-word violations logged yet.</div>'}
            </div>
        `;

        main.querySelector('#bw-add-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const inp = main.querySelector('#bw-inp');
            await NIS.api(API, 'banned_word_add', { method: 'POST', body: { word: inp.value.trim() } });
            NIS.toast('تمت إضافة الكلمة لقائمة الحظر.', 'ok');
            renderProfanity(main);
        });
        main.querySelectorAll('.btn-del-bw').forEach(b => b.addEventListener('click', async () => {
            await NIS.api(API, 'banned_word_delete', { method: 'POST', body: { id: Number(b.dataset.id) } });
            renderProfanity(main);
        }));
        main.querySelectorAll('.btn-unmute').forEach(b => b.addEventListener('click', async () => {
            await NIS.api(API, 'student_unmute', { method: 'POST', body: { student_id: Number(b.dataset.sid) } });
            NIS.toast('تم فك الكتم عن الطالب وتصفير المخالفات.', 'ok');
            renderProfanity(main);
        }));
    }

    // =========================================================================
    // 9) Multi-Device Security Monitor
    // =========================================================================
    async function renderDeviceMonitor(main, minDev = 1) {
        const d = await NIS.api(API, 'device_monitor', { params: { min_devices: minDev } });
        const accs = d.accounts || [];
        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>Multi-Device Account Security Monitor</h2>
                    <p class="bidi-auto" dir="auto">تتبع دقيق لعدد الأجهزة التي دخلت على كل حساب طالب (الأجهزة، المتصفح، الـ IP، وتاريخ الدخول)</p>
                </div>
                <div class="flex-gap">
                    ${[1, 2, 3].map(n => `<button type="button" class="btn ${minDev === n ? 'btn-primary' : 'btn-outline'} btn-xs btn-min-dev" data-n="${n}">${n}+ Devices</button>`).join('')}
                </div>
            </div>
            ${accs.length ? accs.map(a => `
                <div class="card card-pad" style="margin-bottom:12px;">
                    <div class="flex-between" style="margin-bottom:10px;">
                        <div class="flex-gap">
                            <strong class="bidi-auto" dir="auto">${esc(a.full_name)}</strong>
                            <span class="badge badge-muted mono-num">${esc(a.student_code)} (${esc(a.group_code || 'NG')})</span>
                            <span class="badge ${a.device_count >= 3 ? 'badge-danger' : (a.device_count >= 2 ? 'badge-warning' : 'badge-success')} mono-num">${a.device_count} Unique Devices</span>
                            <span class="badge badge-info mono-num">${a.total_logins} Logins</span>
                        </div>
                        <div class="flex-gap">
                            <button type="button" class="btn btn-outline btn-xs btn-clr-dev" data-sid="${a.student_id}">Reset Device List</button>
                            <button type="button" class="btn btn-primary btn-xs btn-open-sprof" data-sid="${a.student_id}">Full Profile</button>
                        </div>
                    </div>
                    <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                        <thead><tr><th>Device / Browser</th><th>Real IP Address</th><th>LAN MAC / Hardware ID</th><th>Logins</th><th>First Seen</th><th>Last Active</th><th>Firewall</th></tr></thead>
                        <tbody>${a.devices.map(dv => {
                            const rIp = dv.real_ip || dv.ip_address || '';
                            const hw = dv.hardware_id || 'Legacy Session';
                            return `
                            <tr>
                                <td data-label="Device / Browser"><strong>${esc(dv.device_label)}</strong></td>
                                <td data-label="Real IP Address" class="mono-num">${esc(rIp)}${dv.ip_address && dv.ip_address !== rIp ? `<div class="form-hint">Sock: ${esc(dv.ip_address)}</div>` : ''}</td>
                                <td data-label="LAN MAC / Hardware ID" class="mono-num">${esc(hw)}</td>
                                <td data-label="Logins" class="mono-num">${dv.login_count}</td>
                                <td data-label="First Seen" class="mono-num">${esc(dv.first_seen_at)}</td>
                                <td data-label="Last Active" class="mono-num">${esc(dv.last_seen_at)}</td>
                                <td data-label="Firewall"><button type="button" class="btn btn-danger btn-xs btn-ban-dev-ip" data-ip="${esc(rIp)}" data-hw="${esc(dv.hardware_id || '')}">🚫 Ban IP</button></td>
                            </tr>`;
                        }).join('')}</tbody>
                    </table></div>
                </div>
            `).join('') : '<div class="empty-state">No student accounts match this device count filter yet.</div>'}
        `;
        main.querySelectorAll('.btn-min-dev').forEach(b => b.addEventListener('click', () => renderDeviceMonitor(main, Number(b.dataset.n))));
        main.querySelectorAll('.btn-clr-dev').forEach(b => b.addEventListener('click', async () => {
            await NIS.api(API, 'device_clear', { method: 'POST', body: { student_id: Number(b.dataset.sid) } });
            NIS.toast('تم تصفير سجل الأجهزة لهذا الطالب.', 'ok');
            renderDeviceMonitor(main, minDev);
        }));
        main.querySelectorAll('.btn-ban-dev-ip').forEach(b => b.addEventListener('click', async () => {
            const ip = b.dataset.ip;
            if (!ip || !confirm(`حظر العنوان ${ip} على جميع البوابات (Student / Staff / CEO) لمدة 24 ساعة؟`)) return;
            try {
                const res = await NIS.api(API, 'ip_ban_toggle', { method: 'POST', body: { ip, hw_id: b.dataset.hw || '', ban: true, reason: 'Banned from CEO Multi-Device Monitor' } });
                NIS.toast(res.message, 'ok');
            } catch (err) { NIS.toast(err.message, 'err'); }
        }));
        main.querySelectorAll('.btn-open-sprof').forEach(b => b.addEventListener('click', () => openStudentProfileModal(Number(b.dataset.sid))));
    }

    // =========================================================================
    // 10) Unified CEO Messages (Teachers + Leaders) & Global Chat Kill Switches
    // =========================================================================
    async function renderMessages(main) {
        const d = await NIS.api(API, 'messages_contacts');
        const flags = d.chat_flags || {};
        const allContacts = [...(d.teachers || []), ...(d.leaders || [])];
        if (!state.chatTarget && allContacts.length) {
            state.chatTarget = { role: allContacts[0].role, id: allContacts[0].id, name: allContacts[0].full_name };
        }

        main.innerHTML = `
            <div class="panel-header">
                <div><h2>Chats, Channel Locks &amp; Broadcasts</h2><p class="bidi-auto" dir="auto">فتح أو إغلاق قنوات المحادثات على المنصة بالكامل + محادثاتك الخاصة مع المدرسين والقادة</p></div>
                <button type="button" class="btn btn-outline btn-sm" id="go-perm-chat">⚙ Per-User Chat Permissions</button>
            </div>

            <div class="card card-pad" style="margin-bottom:16px;">
                <h4 style="margin:0 0 10px;">🔒 Global Chat Channel Controls (فتح / قفل قنوات التواصل)</h4>
                <div class="perm-grid">
                    <label class="perm-toggle">
                        <input type="checkbox" class="ceo-chat-switch" data-key="chat_teacher_student_enabled" ${flags.chat_teacher_student_enabled ? 'checked' : ''}>
                        <span class="bidi-auto" dir="auto">محادثات المدرسين ↔ الطلاب<div class="form-hint">Teachers ↔ Students</div></span>
                    </label>
                    <label class="perm-toggle">
                        <input type="checkbox" class="ceo-chat-switch" data-key="chat_teacher_leader_enabled" ${flags.chat_teacher_leader_enabled ? 'checked' : ''}>
                        <span class="bidi-auto" dir="auto">محادثات المدرسين ↔ القادة<div class="form-hint">Teachers ↔ Leaders</div></span>
                    </label>
                    <label class="perm-toggle">
                        <input type="checkbox" class="ceo-chat-switch" data-key="chat_leader_student_enabled" ${flags.chat_leader_student_enabled ? 'checked' : ''}>
                        <span class="bidi-auto" dir="auto">محادثات القادة ↔ الطلاب<div class="form-hint">Leaders ↔ Students</div></span>
                    </label>
                    <label class="perm-toggle">
                        <input type="checkbox" class="ceo-chat-switch" data-key="chat_teacher_teacher_enabled" ${flags.chat_teacher_teacher_enabled ? 'checked' : ''}>
                        <span class="bidi-auto" dir="auto">محادثات المدرسين ↔ بعضهم<div class="form-hint">Teachers ↔ Teachers</div></span>
                    </label>
                    <label class="perm-toggle">
                        <input type="checkbox" class="ceo-chat-switch" data-key="chat_leader_leader_enabled" ${flags.chat_leader_leader_enabled ? 'checked' : ''}>
                        <span class="bidi-auto" dir="auto">محادثات القادة ↔ بعضهم<div class="form-hint">Leaders ↔ Leaders</div></span>
                    </label>
                </div>
            </div>

            <div class="card card-pad" style="margin-bottom:16px;">
                <form id="ceo-bcast-form" class="flex-gap">
                    <select id="bcast-role" class="form-control" style="width:auto;">
                        <option value="student">Broadcast to ALL Students</option>
                        <option value="leader">Broadcast to ALL Leaders</option>
                        <option value="teacher">Broadcast to ALL Teachers</option>
                    </select>
                    <input type="text" id="bcast-body" class="form-control bidi-auto" dir="auto" style="flex:1;" placeholder="اكتب إعلاناً جماعياً..." required>
                    <button type="submit" class="btn btn-accent btn-sm">📢 Send Broadcast</button>
                </form>
            </div>

            <div class="chat-workspace">
                <div class="card card-pad">
                    <h4 style="margin:0 0 8px;">Teachers &amp; Leaders</h4>
                    <div class="contact-list">
                        ${allContacts.map(c => `
                            <button type="button" class="contact-item ${(state.chatTarget?.role === c.role && state.chatTarget?.id == c.id) ? 'active' : ''}" data-role="${c.role}" data-id="${c.id}" data-name="${esc(c.full_name)}">
                                <div>
                                    <strong class="bidi-auto" dir="auto" style="display:block;font-size:0.84rem;">${esc(c.full_name)}</strong>
                                    <span class="badge ${c.role === 'teacher' ? 'badge-primary' : 'badge-accent'}">${c.role.toUpperCase()}</span>
                                </div>
                                ${c.unread > 0 ? `<span class="badge badge-danger mono-num">${c.unread}</span>` : ''}
                            </button>
                        `).join('') || '<div class="empty-state">No teachers or leaders yet.</div>'}
                    </div>
                </div>
                <div class="card card-pad" id="ceo-chat-pane"><div class="empty-state">Select a teacher or leader to start chatting.</div></div>
            </div>
        `;

        main.querySelector('#go-perm-chat').addEventListener('click', () => renderSection('permissions'));
        main.querySelectorAll('.ceo-chat-switch').forEach(cb => {
            cb.addEventListener('change', async () => {
                try {
                    await NIS.api(API, 'chat_channels_toggle', { method: 'POST', body: { channel_key: cb.dataset.key, enabled: cb.checked } });
                    NIS.toast(cb.checked ? 'تم فتح قناة التواصل.' : 'تم إغلاق قناة التواصل فوراً.', 'ok');
                } catch (err) {
                    cb.checked = !cb.checked;
                    NIS.toast(err.message, 'err');
                }
            });
        });

        main.querySelector('#ceo-bcast-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            await NIS.api(API, 'broadcast_send', { method: 'POST', body: { target_role: main.querySelector('#bcast-role').value, body: main.querySelector('#bcast-body').value.trim() } });
            main.querySelector('#bcast-body').value = '';
            NIS.toast('تم إرسال الإعلان الجماعي بنجاح!', 'ok');
        });

        main.querySelectorAll('.contact-item').forEach(b => b.addEventListener('click', () => {
            state.chatTarget = { role: b.dataset.role, id: Number(b.dataset.id), name: b.dataset.name };
            renderMessages(main);
        }));

        if (state.chatTarget) await loadCeoThread();
    }

    async function loadCeoThread() {
        const pane = $('ceo-chat-pane');
        if (!pane || !state.chatTarget) return;
        const t = state.chatTarget;
        const d = await NIS.api(API, 'messages_thread', { params: { role: t.role, id: t.id } });
        pane.innerHTML = `
            <div class="flex-between" style="margin-bottom:10px;">
                <div><strong class="bidi-auto" dir="auto">${esc(t.name)}</strong> <span class="badge badge-primary">${t.role.toUpperCase()}</span></div>
                <button type="button" class="btn btn-ghost btn-xs" id="ceo-ref-th">↻ Refresh</button>
            </div>
            <div class="chat-box" id="ceo-msg-box">
                ${d.messages.length ? d.messages.map(m => `
                    <div class="chat-msg ${m.sender_role === 'ceo' ? 'mine' : ''}">
                        <div class="bidi-auto" dir="auto">${esc(m.body)}</div>
                        <small class="mono-num">${esc(m.sender_name)} • ${esc(m.created_at)}</small>
                    </div>
                `).join('') : '<div class="empty-state">No messages in this thread yet.</div>'}
            </div>
            <form id="ceo-send-msg" class="flex-gap">
                <input type="text" id="ceo-msg-inp" class="form-control bidi-auto" dir="auto" style="flex:1;" placeholder="اكتب ردك..." required>
                <button type="submit" class="btn btn-primary btn-sm">Send</button>
            </form>
        `;
        const box = pane.querySelector('#ceo-msg-box');
        if (box) box.scrollTop = box.scrollHeight;
        pane.querySelector('#ceo-ref-th').addEventListener('click', loadCeoThread);
        pane.querySelector('#ceo-send-msg').addEventListener('submit', async (e) => {
            e.preventDefault();
            const inp = pane.querySelector('#ceo-msg-inp');
            if (!inp.value.trim()) return;
            await NIS.api(API, 'message_send', { method: 'POST', body: { role: t.role, id: t.id, body: inp.value.trim() } });
            inp.value = '';
            loadCeoThread();
        });
    }

    // =========================================================================
    // 11) Settings, Standalone Contact Page & Customizable Hidden Portal Slugs
    // =========================================================================
    async function renderSettings(main) {
        const d = await NIS.api(API, 'settings_get');
        const s = d.settings || {};
        main.innerHTML = `
            <div class="panel-header">
                <div><h2>Platform Settings, Contact &amp; Hidden Portal URLs</h2><p class="bidi-auto" dir="auto">تخصيص الروابط السرية للبوابات المخفية، صفحة Contact، وإعدادات المنصة وكلمة مرور الـ CEO</p></div>
            </div>
            <form id="ceo-settings-form" class="card card-pad">
                <h3 style="margin:0 0 12px;">🔐 Custom Secret Hidden Portal Slugs</h3>
                <p class="form-hint bidi-auto" dir="auto" style="margin:-6px 0 12px;">بمجرد التغيير، تتعطل الروابط القديمة فوراً وتُرجع 404 وتعمل الروابط الجديدة مباشرة.</p>
                <div class="form-row-3">
                    <div class="form-group"><label>CEO Portal Slug</label><input type="text" class="form-control mono-num" id="set-slug-ceo" value="${esc(s.slug_ceo || '')}" required></div>
                    <div class="form-group"><label>Teacher Portal Slug</label><input type="text" class="form-control mono-num" id="set-slug-tch" value="${esc(s.slug_teacher || '')}" required></div>
                    <div class="form-group"><label>Leader Portal Slug</label><input type="text" class="form-control mono-num" id="set-slug-ldr" value="${esc(s.slug_leader || '')}" required></div>
                </div>

                <hr style="border:0;border-top:1px solid var(--border);margin:16px 0;">
                <h3 style="margin:0 0 12px;">🏫 Branding &amp; Policies</h3>
                <div class="form-row">
                    <div class="form-group"><label>Platform Name (Arabic)</label><input type="text" class="form-control bidi-auto" dir="auto" id="set-name-ar" value="${esc(s.platform_name_ar || '')}"></div>
                    <div class="form-group"><label>Platform Name (English)</label><input type="text" class="form-control" id="set-name-en" value="${esc(s.platform_name_en || '')}"></div>
                </div>
                <div class="form-group"><label>Tagline</label><input type="text" class="form-control bidi-auto" dir="auto" id="set-tagline" value="${esc(s.platform_tagline || '')}"></div>
                <div class="form-row-3">
                    <div class="form-group">
                        <label>Default Comment Mode</label>
                        <select class="form-control" id="set-cmode">
                            <option value="instant" ${s.comment_mode === 'instant' ? 'selected' : ''}>Instant (Filtered + Auto-Block Bad Words)</option>
                            <option value="approval" ${s.comment_mode === 'approval' ? 'selected' : ''}>Approval Required First</option>
                        </select>
                    </div>
                    <div class="form-group"><label>Max Profanity Strikes Before Auto-Mute</label><input type="number" class="form-control mono-num" id="set-strikes" value="${esc(s.max_strikes || '3')}" min="1" max="10"></div>
                    <div class="form-group">
                        <label>Default Theme</label>
                        <select class="form-control" id="set-theme">
                            ${NIS.THEMES.map(t => `<option value="${t.id}" ${s.default_theme === t.id ? 'selected' : ''}>${esc(t.name)}</option>`).join('')}
                        </select>
                    </div>
                </div>

                <hr style="border:0;border-top:1px solid var(--border);margin:16px 0;">
                <h3 style="margin:0 0 12px;">🛡 Extension Defense, Egypt-Only Anti-VPN &amp; Emergency Maintenance</h3>
                <div class="form-row">
                    <div class="form-group">
                        <label>Browser Extension Defense Mode (7-Layer Shield)</label>
                        <select class="form-control" id="set-ext-guard">
                            <option value="strip" ${s.extension_guard_mode === 'strip' ? 'selected' : ''}>Option A — Auto-Strip &amp; Lock Speed Silently</option>
                            <option value="strict" ${(s.extension_guard_mode || 'strict') === 'strict' ? 'selected' : ''}>Option B — Strict Block Video Until Extension Disabled (Default)</option>
                        </select>
                        <span class="form-hint bidi-auto" dir="auto">يكشف ويزيل إضافات التسريع والتحميل والتصوير (VSC / ShadowDOM / IDM / CocoCut / Loom) ويثبت سرعة الفيديو تلقائياً.</span>
                    </div>
                    <div class="form-group">
                        <label>Egypt-Only Geo-IP &amp; Anti-VPN Block (مصر فقط — منع الـ VPN)</label>
                        <label class="perm-toggle" style="margin-top:0;">
                            <input type="checkbox" id="set-egypt-vpn" ${(s.egypt_only_vpn_block ?? '1') !== '0' ? 'checked' : ''}>
                            <span>Block all non-Egypt traffic &amp; VPN / Proxy / Tor connections</span>
                        </label>
                        <label class="perm-toggle" style="margin-top:8px;">
                            <input type="checkbox" id="set-vpn-ceo" ${(s.vpn_block_ceo_portal ?? '1') !== '0' ? 'checked' : ''}>
                            <span>Enforce Anti-VPN Block on CEO Portal Too (All-Portal Firewall)</span>
                        </label>
                        <label class="perm-toggle" style="margin-top:8px;">
                            <input type="checkbox" id="set-autoban-vpn" ${s.auto_ban_vpn_ips === '1' ? 'checked' : ''}>
                            <span>Auto-Ban Detected VPN IPs for 24h Across All Portals</span>
                        </label>
                        <div class="flex-gap" style="margin-top:8px;">
                            <button type="button" class="btn btn-outline btn-xs" id="btn-test-geo-vpn">🔍 Test My IP &amp; VPN Guard</button>
                            <span id="geo-diag-out" class="form-hint mono-num" style="margin:0;"></span>
                        </div>
                        <span class="form-hint bidi-auto" dir="auto">يمنع استخدام VPN أو الدخول من خارج مصر على جميع البوابات الإدارية والطلابية.</span>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Emergency Maintenance Mode (قفل المنصة مؤقتاً على الطلاب)</label>
                        <label class="perm-toggle" style="margin-top:0;">
                            <input type="checkbox" id="set-maint-mode" ${s.maintenance_mode === '1' ? 'checked' : ''}>
                            <span>Enable Maintenance Mode (CEO &amp; Staff stay open)</span>
                        </label>
                    </div>
                    <div class="form-group">
                        <label>Maintenance Message for Students</label>
                        <input type="text" class="form-control bidi-auto" dir="auto" id="set-maint-msg" value="${esc(s.maintenance_message || '')}">
                    </div>
                </div>

                <hr style="border:0;border-top:1px solid var(--border);margin:16px 0;">
                <h3 style="margin:0 0 12px;">📞 Standalone Contact Page Info</h3>
                <div class="form-row-3">
                    <div class="form-group"><label>WhatsApp Digits (no +)</label><input type="text" class="form-control mono-num" id="set-wa" value="${esc(s.contact_whatsapp || '')}"></div>
                    <div class="form-group"><label>Phone Display</label><input type="text" class="form-control mono-num" id="set-phone" value="${esc(s.contact_phone || '')}"></div>
                    <div class="form-group"><label>Support Email</label><input type="email" class="form-control" id="set-email" value="${esc(s.contact_email || '')}"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Working Hours</label><input type="text" class="form-control bidi-auto" dir="auto" id="set-hours" value="${esc(s.contact_hours || '')}"></div>
                    <div class="form-group"><label>Contact Note</label><input type="text" class="form-control bidi-auto" dir="auto" id="set-note" value="${esc(s.contact_note || '')}"></div>
                </div>

                <hr style="border:0;border-top:1px solid var(--border);margin:16px 0;">
                <h3 style="margin:0 0 12px;">🔑 CEO Account Security</h3>
                <div class="form-row-3">
                    <div class="form-group"><label>CEO Display Name</label><input type="text" class="form-control bidi-auto" dir="auto" id="set-ceo-name" value="${esc(s.ceo_name || '')}"></div>
                    <div class="form-group"><label>CEO Username</label><input type="text" class="form-control" id="set-ceo-user" value="${esc(s.ceo_username || '')}"></div>
                    <div class="form-group"><label>New Password (Leave blank to keep)</label><input type="password" class="form-control" id="set-ceo-pass" placeholder="Min 6 chars..."></div>
                </div>

                <button type="submit" class="btn btn-primary">Save All Settings</button>
            </form>
        `;

        main.querySelector('#btn-test-geo-vpn')?.addEventListener('click', async () => {
            const out = main.querySelector('#geo-diag-out');
            out.textContent = 'Checking...';
            try {
                const g = await NIS.api(API, 'geo_diag');
                const ver = g.student_would_be === 'BLOCKED' ? '🚫 BLOCKED' : '✅ ALLOWED';
                out.textContent = `IP: ${g.visitor_ip} | Egypt CIDR: ${g.egypt_cidr === true ? 'YES' : (g.egypt_cidr === false ? 'NO' : 'IPv6')} | Reason: ${g.geo?.reason || '-'} | Student: ${ver}`;
            } catch (err) {
                out.textContent = err.message;
            }
        });

        main.querySelector('#ceo-settings-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await NIS.api(API, 'settings_save', {
                    method: 'POST',
                    body: {
                        slug_ceo: main.querySelector('#set-slug-ceo').value.trim(),
                        slug_teacher: main.querySelector('#set-slug-tch').value.trim(),
                        slug_leader: main.querySelector('#set-slug-ldr').value.trim(),
                        platform_name_ar: main.querySelector('#set-name-ar').value.trim(),
                        platform_name_en: main.querySelector('#set-name-en').value.trim(),
                        platform_tagline: main.querySelector('#set-tagline').value.trim(),
                        comment_mode: main.querySelector('#set-cmode').value,
                        max_strikes: Number(main.querySelector('#set-strikes').value) || 3,
                        default_theme: main.querySelector('#set-theme').value,
                        extension_guard_mode: main.querySelector('#set-ext-guard').value,
                        egypt_only_vpn_block: main.querySelector('#set-egypt-vpn').checked,
                        vpn_block_ceo_portal: main.querySelector('#set-vpn-ceo').checked,
                        auto_ban_vpn_ips: main.querySelector('#set-autoban-vpn').checked,
                        maintenance_mode: main.querySelector('#set-maint-mode').checked,
                        maintenance_message: main.querySelector('#set-maint-msg').value.trim(),
                        contact_whatsapp: main.querySelector('#set-wa').value.trim(),
                        contact_phone: main.querySelector('#set-phone').value.trim(),
                        contact_email: main.querySelector('#set-email').value.trim(),
                        contact_hours: main.querySelector('#set-hours').value.trim(),
                        contact_note: main.querySelector('#set-note').value.trim(),
                        ceo_name: main.querySelector('#set-ceo-name').value.trim(),
                        ceo_username: main.querySelector('#set-ceo-user').value.trim(),
                        ceo_new_password: main.querySelector('#set-ceo-pass').value,
                    },
                });
                NIS.toast(res.message, 'ok');
                // Update URL bar smoothly if CEO renamed their own slug!
                if (res.slugs?.ceo) {
                    const u = new URL(window.location.href);
                    if (u.searchParams.has('portal')) {
                        u.searchParams.set('portal', res.slugs.ceo);
                        window.history.replaceState({}, '', u.toString());
                    } else if (u.searchParams.has('p')) {
                        u.searchParams.set('p', res.slugs.ceo);
                        window.history.replaceState({}, '', u.toString());
                    } else if (!/\/gate\.php$/i.test(u.pathname)) {
                        u.pathname = u.pathname.replace(/\/[^/]+\/?$/, '/' + res.slugs.ceo);
                        window.history.replaceState({}, '', u.toString());
                    }
                }
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    // =========================================================================
    // 12) Global Audit Logs
    // =========================================================================
    async function renderAuditLogs(main, roleFilter = '') {
        const d = await NIS.api(API, 'audit_logs', { params: roleFilter ? { role: roleFilter } : {} });
        main.innerHTML = `
            <div class="panel-header">
                <div><h2>Global Accountability &amp; Audit Logs</h2><p class="bidi-auto" dir="auto">سجل كامل لكل إجراء داخل المنصة (تعديلات المدرسين، القادة، الطلاب، والـ CEO)</p></div>
                <div class="flex-gap">
                    ${['', 'ceo', 'teacher', 'leader', 'student'].map(r => `
                        <button type="button" class="btn ${roleFilter === r ? 'btn-primary' : 'btn-outline'} btn-xs btn-log-flt" data-r="${r}">${r ? r.toUpperCase() : 'ALL'}</button>
                    `).join('')}
                </div>
            </div>
            <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                <thead><tr><th>Timestamp</th><th>Role</th><th>Actor</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
                <tbody>${(d.logs || []).map(l => `
                    <tr>
                        <td data-label="Timestamp" class="mono-num">${esc(l.created_at)}</td>
                        <td data-label="Role"><span class="badge badge-primary">${esc(l.actor_role.toUpperCase())}</span></td>
                        <td data-label="Actor"><span class="bidi-auto" dir="auto">${esc(l.actor_name)}</span></td>
                        <td data-label="Action" class="mono-num"><strong>${esc(l.action)}</strong></td>
                        <td data-label="Details" class="mono-num" style="max-width:320px;word-break:break-word;">${esc(l.details_json)}</td>
                        <td data-label="IP" class="mono-num">${esc(l.ip_address)}</td>
                    </tr>
                `).join('')}</tbody>
            </table></div>
        `;
        main.querySelectorAll('.btn-log-flt').forEach(b => b.addEventListener('click', () => renderAuditLogs(main, b.dataset.r)));
    }

    document.addEventListener('DOMContentLoaded', init);
})();
