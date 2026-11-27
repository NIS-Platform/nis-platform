/**
 * ============================================================================
 * منصة نظم المعلومات — Group Leader Portal Controller
 * ============================================================================
 */
(() => {
    const API = 'api/leader_api.php';
    const esc = NIS.esc;
    const $ = id => document.getElementById(id);

    const state = {
        leader: null,
        groups: [],
        students: [],
        subjects: [],
        analytics: null,
        perms: {},
        chatFlags: {},
        activeSec: 'students',
        activeChatStudentId: 0,
        activeTeacherId: 0,
        activePeerLeaderId: 0,
        liveSyncStarted: false,
    };

    async function init() {
        NIS.initThemeButton('btn-open-themes');
        bindEvents();
        try {
            const res = await NIS.api(API, 'me');
            if (res.leader) {
                setLeader(res.leader);
                await refreshBase();
                renderSection('students');
            } else {
                setLeader(null);
            }
            startLeaderLiveSync();
        } catch (err) { NIS.toast(err.message, 'err'); }
    }

    function startLeaderLiveSync() {
        if (state.liveSyncStarted) return;
        state.liveSyncStarted = true;
        NIS.startLiveSync({
            endpoint: API,
            intervalMs: 15000,
            onData: async (data, changed) => {
                if (state.leader && !data.authenticated) {
                    setLeader(null);
                    NIS.toast('تم تعطيل الحساب أو إنهاء الجلسة من قبل الإدارة.', 'err');
                    return;
                }
                if (!state.leader) return;

                const setB = (id, val) => {
                    const el = $(id);
                    if (!el) return;
                    el.textContent = val || 0;
                    el.classList.toggle('hidden', !(val > 0));
                };
                setB('ldr-ceo-unread', data.unread_ceo);
                setB('ldr-tch-unread', data.unread_teachers);
                setB('ldr-ldr-unread', data.unread_leaders);

                if (!changed) return;
                await refreshBase();
                if (!NIS.isModalOrTypingBusy()) {
                    const liveSecs = ['students', 'leader-chat', 'teacher-chat', 'ceo-chat', 'comments', 'perms'];
                    if (liveSecs.includes(state.activeSec)) {
                        await renderSection(state.activeSec);
                    }
                }
            },
        });
    }

    function setLeader(l) {
        state.leader = l;
        const ok = Boolean(l);
        $('leader-login-view').classList.toggle('hidden', ok);
        $('leader-app-view').classList.toggle('hidden', !ok);
        $('leader-top-badge').classList.toggle('hidden', !ok);
        $('btn-leader-logout').classList.toggle('hidden', !ok);
        if (ok) {
            $('leader-top-badge').textContent = l.full_name;
            state.perms = l.permissions || {};
        }
    }

    async function refreshBase(q = '') {
        const d = await NIS.api(API, 'group_students', { params: q ? { q } : {} });
        state.groups = d.groups || [];
        state.students = d.students || [];
        state.subjects = d.subjects || [];
        state.analytics = d.analytics || null;
        state.perms = d.permissions || state.perms;
        state.chatFlags = d.chat_flags || {};

        const ub = $('ldr-ceo-unread');
        ub.textContent = d.unread_ceo || 0;
        ub.classList.toggle('hidden', !(d.unread_ceo > 0));

        const ut = $('ldr-tch-unread');
        if (ut) {
            ut.textContent = d.unread_teachers || 0;
            ut.classList.toggle('hidden', !(d.unread_teachers > 0));
        }

        const ul = $('ldr-ldr-unread');
        if (ul) {
            ul.textContent = d.unread_leaders || 0;
            ul.classList.toggle('hidden', !(d.unread_leaders > 0));
        }

        $('ldr-nav-leader-chat')?.classList.toggle('hidden', !state.chatFlags.leader_leader);
        $('ldr-nav-teacher-chat')?.classList.toggle('hidden', !state.chatFlags.teacher_leader);
        $('ldr-nav-ceo-chat')?.classList.toggle('hidden', !state.perms.can_message_ceo);
        $('ldr-nav-comments').classList.toggle('hidden', !(state.perms.can_reply_comments || state.perms.can_moderate_comments));
        $('ldr-nav-quizzes').classList.toggle('hidden', !(state.perms.can_edit_quizzes || state.perms.can_view_grades));
        $('ldr-nav-content').classList.toggle('hidden', !(state.perms.can_manage_content || state.perms.can_upload_files));
    }

    function bindEvents() {
        $('leader-login-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await NIS.api(API, 'login', {
                    method: 'POST',
                    body: { username: $('ldr-user').value.trim(), password: $('ldr-pass').value },
                });
                setLeader(res.leader);
                await refreshBase();
                renderSection('students');
                NIS.toast('مرحباً بك في بوابة القادة!', 'ok');
            } catch (err) { NIS.toast(err.message, 'err'); }
        });

        $('btn-leader-logout').addEventListener('click', async () => {
            await NIS.api(API, 'logout', { method: 'POST' });
            setLeader(null);
        });

        $('btn-ldr-mobile-nav').addEventListener('click', () => {
            $('leader-sidebar').classList.toggle('mobile-open');
        });

        document.querySelectorAll('#leader-sidebar .side-nav-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                $('leader-sidebar').classList.remove('mobile-open');
                renderSection(btn.dataset.sec);
            });
        });
    }

    async function renderSection(sec) {
        state.activeSec = sec;
        document.querySelectorAll('#leader-sidebar .side-nav-btn').forEach(b => b.classList.toggle('active', b.dataset.sec === sec));
        const main = $('leader-main-content');

        if (sec === 'students')     return renderGroupStudents(main);
        if (sec === 'leader-chat')  return renderLeaderPeerChat(main);
        if (sec === 'teacher-chat') return renderTeacherChat(main);
        if (sec === 'ceo-chat')     return renderCeoChat(main);
        if (sec === 'comments')     return NISStaffTools.renderCommentsManager(main, { apiUrl: API, perms: state.perms, isCeo: false });
        if (sec === 'quizzes')      return NISStaffTools.renderQuizzesManager(main, { apiUrl: API, subjects: state.subjects, perms: state.perms });
        if (sec === 'content')      return NISStaffTools.renderCurriculumManager(main, { apiUrl: API, subjects: state.subjects, perms: state.perms, isCeo: false });
        if (sec === 'perms')        return renderMyPermissions(main);
    }

    function renderGroupStudents(main) {
        const an = state.analytics || {};
        const gBadges = state.groups.map(g => `<span class="badge badge-primary bidi-auto" dir="auto">${esc(g.group_name)}</span>`).join(' ');
        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>My Group Students &amp; Cohort Pulse</h2>
                    <div class="flex-gap" style="margin-top:6px;">${gBadges || '<span class="badge badge-warning">No groups assigned yet</span>'}</div>
                </div>
                <div class="flex-gap">
                    <span class="badge badge-primary mono-num">${an.students_total ?? state.students.length} Students</span>
                    <input type="search" id="ldr-st-search" class="form-control bidi-auto" dir="auto" style="width:240px;" placeholder="بحث بالاسم أو الكود...">
                    <button type="button" class="btn btn-primary btn-sm" id="ldr-st-go">Search</button>
                </div>
            </div>

            <div class="kpi-grid">
                <div class="kpi-card"><small>Group Students</small><strong class="mono-num">${an.students_total ?? state.students.length}</strong><div class="kpi-sub">Across assigned groups</div></div>
                <div class="kpi-card"><small>Active Learners</small><strong class="mono-num" style="color:var(--success);">${an.active_logged_in || 0}</strong><div class="kpi-sub">Muted/Banned: ${an.muted_or_banned || 0}</div></div>
                <div class="kpi-card"><small>Completed Lectures</small><strong class="mono-num">${an.completed_total || 0}</strong><div class="kpi-sub">Cumulative cohort completions</div></div>
                <div class="kpi-card"><small>Quizzes Taken</small><strong class="mono-num">${an.quizzes_total || 0}</strong><div class="kpi-sub">Group exam submissions</div></div>
            </div>

            <div class="bento-grid">
                <div class="chart-card bento-span-5">
                    <div class="chart-head"><div><h4>Cohort Status Mix</h4><small>Engagement across your group(s)</small></div></div>
                    <div class="chart-canvas" id="ldr-chart-status"></div>
                </div>
                <div class="chart-card bento-span-7">
                    <div class="chart-head"><div><h4>Top Active Students</h4><small>Score = Completed lectures + 2× quizzes</small></div></div>
                    <div class="chart-canvas" id="ldr-chart-top"></div>
                </div>
            </div>

            <div class="chat-workspace">
                <div class="card card-pad">
                    <h4 style="margin:0 0 10px;">Students (${state.students.length})</h4>
                    <div class="contact-list" id="ldr-st-list">
                        ${state.students.length ? state.students.map(s => `
                            <button type="button" class="contact-item ${s.id == state.activeChatStudentId ? 'active' : ''}" data-sid="${s.id}">
                                <div style="min-width:0;">
                                    <strong class="bidi-auto" dir="auto" style="display:block;font-size:0.84rem;">${esc(s.full_name)}</strong>
                                    <small class="mono-num" style="color:var(--text-muted);">${esc(s.student_code)} • ✓${s.completed_lectures} • 📝${s.quizzes_taken}</small>
                                </div>
                                ${s.unread_from_student > 0 ? `<span class="badge badge-danger mono-num">${s.unread_from_student}</span>` : ''}
                            </button>
                        `).join('') : '<div class="empty-state">No students in your group yet.</div>'}
                    </div>
                </div>

                <div class="card card-pad" id="ldr-st-chat-pane">
                    <div class="empty-state bidi-auto" dir="auto">اختر طالباً من القائمة للتواصل معه ومساعدته مباشرة.</div>
                </div>
            </div>
        `;

        const doSearch = async () => {
            await refreshBase(main.querySelector('#ldr-st-search').value.trim());
            renderGroupStudents(main);
        };
        if (window.NISCharts) {
            NISCharts.donut('ldr-chart-status', {
                centerLabel: 'Students',
                centerValue: an.students_total ?? state.students.length,
                segments: an.status_donut || [],
            });
            NISCharts.bar('ldr-chart-top', {
                items: an.top_students || [],
                horizontal: true,
                unit: ' pts',
                color: 'var(--primary)',
            });
        }
        main.querySelector('#ldr-st-go').addEventListener('click', doSearch);
        main.querySelectorAll('.contact-item').forEach(btn => {
            btn.addEventListener('click', () => openStudentChat(Number(btn.dataset.sid)));
        });
        if (state.activeChatStudentId) openStudentChat(state.activeChatStudentId);
    }

    async function openStudentChat(studentId) {
        state.activeChatStudentId = studentId;
        document.querySelectorAll('#ldr-st-list .contact-item').forEach(b => b.classList.toggle('active', Number(b.dataset.sid) === studentId));
        const pane = $('ldr-st-chat-pane');
        if (!pane) return;

        try {
            const d = await NIS.api(API, 'student_chat_messages', { params: { student_id: studentId } });
            pane.innerHTML = `
                <div class="flex-between" style="margin-bottom:12px;">
                    <div>
                        <strong class="bidi-auto" dir="auto">${esc(d.student.full_name)}</strong>
                        <span class="badge badge-muted mono-num" style="margin-left:6px;">${esc(d.student.student_code)}</span>
                    </div>
                    <button type="button" class="btn btn-ghost btn-xs" id="ldr-refresh-st-chat">↻ Refresh</button>
                </div>
                <div class="chat-box" id="ldr-st-msgs">
                    ${d.messages.length ? d.messages.map(m => `
                        <div class="chat-msg ${m.sender_role === 'leader' ? 'mine' : ''}">
                            <div class="bidi-auto" dir="auto">${esc(m.body)}</div>
                            <small class="mono-num">${esc(m.sender_name)} • ${esc(m.created_at)}</small>
                        </div>
                    `).join('') : '<div class="empty-state">No messages yet. Say hello to this student!</div>'}
                </div>
                ${d.can_send ? `
                    <form id="ldr-st-send-form" class="flex-gap">
                        <input type="text" class="form-control bidi-auto" dir="auto" id="ldr-st-msg-inp" style="flex:1;" placeholder="اكتب ردك للطالب..." required>
                        <button type="submit" class="btn btn-primary btn-sm">Send</button>
                    </form>
                ` : '<div class="badge badge-danger">Student messaging is currently closed by CEO.</div>'}
            `;
            const box = pane.querySelector('#ldr-st-msgs');
            if (box) box.scrollTop = box.scrollHeight;
            pane.querySelector('#ldr-refresh-st-chat').addEventListener('click', () => openStudentChat(studentId));
            pane.querySelector('#ldr-st-send-form')?.addEventListener('submit', async (e) => {
                e.preventDefault();
                const inp = pane.querySelector('#ldr-st-msg-inp');
                const body = inp.value.trim();
                if (!body) return;
                try {
                    await NIS.api(API, 'student_chat_send', { method: 'POST', body: { student_id: studentId, body } });
                    inp.value = '';
                    openStudentChat(studentId);
                } catch (err) { NIS.toast(err.message, 'err'); }
            });
        } catch (err) {
            pane.innerHTML = `<div class="empty-state">${esc(err.message)}</div>`;
        }
    }

    async function renderLeaderPeerChat(main) {
        try {
            const d = await NIS.api(API, 'leader_chat_list');
            const list = d.leaders || [];
            if (!state.activePeerLeaderId && list.length) state.activePeerLeaderId = list[0].id;
            main.innerHTML = `
                <div class="panel-header">
                    <div><h2>Chat with Colleague Leaders</h2><p class="bidi-auto" dir="auto">تواصل وتنسيق مباشر مع باقي قادة المجموعات</p></div>
                </div>
                <div class="chat-workspace">
                    <div class="card card-pad">
                        <h4 style="margin:0 0 10px;">Colleague Leaders (${list.length})</h4>
                        <div class="contact-list" id="ldr-peer-list">
                            ${list.length ? list.map(l => `
                                <button type="button" class="contact-item ${l.id == state.activePeerLeaderId ? 'active' : ''}" data-lid="${l.id}">
                                    <div style="min-width:0;">
                                        <strong class="bidi-auto" dir="auto" style="display:block;font-size:0.84rem;">${esc(l.full_name)}</strong>
                                        <small class="mono-num" style="color:var(--text-muted);">@${esc(l.username)}</small>
                                    </div>
                                    ${l.unread > 0 ? `<span class="badge badge-danger mono-num">${l.unread}</span>` : ''}
                                </button>
                            `).join('') : '<div class="empty-state">No other permitted leaders available yet.</div>'}
                        </div>
                    </div>
                    <div class="card card-pad" id="ldr-peer-pane">
                        <div class="empty-state bidi-auto" dir="auto">اختر قائداً من القائمة لفتح المحادثة.</div>
                    </div>
                </div>
            `;
            main.querySelectorAll('#ldr-peer-list .contact-item').forEach(b => {
                b.addEventListener('click', () => openLeaderPeerThread(Number(b.dataset.lid)));
            });
            if (state.activePeerLeaderId && list.some(l => l.id == state.activePeerLeaderId)) {
                openLeaderPeerThread(state.activePeerLeaderId);
            }
        } catch (err) {
            main.innerHTML = `<div class="empty-state bidi-auto" dir="auto">${esc(err.message)}</div>`;
        }
    }

    async function openLeaderPeerThread(peerId) {
        state.activePeerLeaderId = peerId;
        document.querySelectorAll('#ldr-peer-list .contact-item').forEach(b => b.classList.toggle('active', Number(b.dataset.lid) === peerId));
        const pane = $('ldr-peer-pane');
        if (!pane) return;
        const d = await NIS.api(API, 'leader_chat_messages', { params: { leader_id: peerId } });
        const myId = Number(state.leader?.id || 0);
        pane.innerHTML = `
            <div class="flex-between" style="margin-bottom:10px;">
                <div><strong class="bidi-auto" dir="auto">${esc(d.leader.full_name)}</strong> <span class="badge badge-accent">LEADER</span></div>
                <button type="button" class="btn btn-ghost btn-xs" id="ldr-peer-ref">↻ Refresh</button>
            </div>
            <div class="chat-box" id="ldr-peer-msgs">
                ${d.messages.length ? d.messages.map(m => `
                    <div class="chat-msg ${Number(m.sender_id) === myId ? 'mine' : ''}">
                        <div class="bidi-auto" dir="auto">${esc(m.body)}</div>
                        <small class="mono-num">${esc(m.sender_name)} • ${esc(m.created_at)}</small>
                    </div>
                `).join('') : '<div class="empty-state">No messages yet. Say hello to your fellow leader!</div>'}
            </div>
            <form id="ldr-peer-form" class="flex-gap">
                <input type="text" id="ldr-peer-inp" class="form-control bidi-auto" dir="auto" style="flex:1;" placeholder="اكتب رسالتك للقائد..." required>
                <button type="submit" class="btn btn-primary btn-sm">Send</button>
            </form>
        `;
        const box = pane.querySelector('#ldr-peer-msgs');
        if (box) box.scrollTop = box.scrollHeight;
        pane.querySelector('#ldr-peer-ref').addEventListener('click', () => openLeaderPeerThread(peerId));
        pane.querySelector('#ldr-peer-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const inp = pane.querySelector('#ldr-peer-inp');
            if (!inp.value.trim()) return;
            await NIS.api(API, 'leader_chat_send', { method: 'POST', body: { leader_id: peerId, body: inp.value.trim() } });
            inp.value = '';
            openLeaderPeerThread(peerId);
        });
    }

    async function renderTeacherChat(main) {
        try {
            const d = await NIS.api(API, 'teacher_chat_list');
            const list = d.teachers || [];
            if (!state.activeTeacherId && list.length) state.activeTeacherId = list[0].id;
            main.innerHTML = `
                <div class="panel-header">
                    <div><h2>Chat with Teachers</h2><p class="bidi-auto" dir="auto">تواصل وتنسيق مباشر مع المدرسين</p></div>
                </div>
                <div class="chat-workspace">
                    <div class="card card-pad">
                        <h4 style="margin:0 0 10px;">Available Teachers (${list.length})</h4>
                        <div class="contact-list" id="ldr-tch-list">
                            ${list.length ? list.map(t => `
                                <button type="button" class="contact-item ${t.id == state.activeTeacherId ? 'active' : ''}" data-tid="${t.id}">
                                    <div style="min-width:0;">
                                        <strong class="bidi-auto" dir="auto" style="display:block;font-size:0.84rem;">${esc(t.full_name)}</strong>
                                        <small class="bidi-auto" dir="auto" style="color:var(--text-muted);">${esc(t.specialty || t.username)}</small>
                                    </div>
                                    ${t.unread > 0 ? `<span class="badge badge-danger mono-num">${t.unread}</span>` : ''}
                                </button>
                            `).join('') : '<div class="empty-state">No teachers currently open for leader chat.</div>'}
                        </div>
                    </div>
                    <div class="card card-pad" id="ldr-tch-pane">
                        <div class="empty-state bidi-auto" dir="auto">اختر مدرساً من القائمة لفتح المحادثة.</div>
                    </div>
                </div>
            `;
            main.querySelectorAll('#ldr-tch-list .contact-item').forEach(b => {
                b.addEventListener('click', () => openTeacherThread(Number(b.dataset.tid)));
            });
            if (state.activeTeacherId) openTeacherThread(state.activeTeacherId);
        } catch (err) {
            main.innerHTML = `<div class="empty-state bidi-auto" dir="auto">${esc(err.message)}</div>`;
        }
    }

    async function openTeacherThread(teacherId) {
        state.activeTeacherId = teacherId;
        document.querySelectorAll('#ldr-tch-list .contact-item').forEach(b => b.classList.toggle('active', Number(b.dataset.tid) === teacherId));
        const pane = $('ldr-tch-pane');
        if (!pane) return;
        const d = await NIS.api(API, 'teacher_chat_messages', { params: { teacher_id: teacherId } });
        pane.innerHTML = `
            <div class="flex-between" style="margin-bottom:10px;">
                <div><strong class="bidi-auto" dir="auto">${esc(d.teacher.full_name)}</strong> <span class="badge badge-primary">TEACHER</span></div>
                <button type="button" class="btn btn-ghost btn-xs" id="ldr-tch-ref">↻ Refresh</button>
            </div>
            <div class="chat-box" id="ldr-tch-msgs">
                ${d.messages.length ? d.messages.map(m => `
                    <div class="chat-msg ${m.sender_role === 'leader' ? 'mine' : ''}">
                        <div class="bidi-auto" dir="auto">${esc(m.body)}</div>
                        <small class="mono-num">${esc(m.sender_name)} • ${esc(m.created_at)}</small>
                    </div>
                `).join('') : '<div class="empty-state">No messages yet. Say hello!</div>'}
            </div>
            <form id="ldr-tch-form" class="flex-gap">
                <input type="text" id="ldr-tch-inp" class="form-control bidi-auto" dir="auto" style="flex:1;" placeholder="اكتب رسالتك للمدرس..." required>
                <button type="submit" class="btn btn-primary btn-sm">Send</button>
            </form>
        `;
        const box = pane.querySelector('#ldr-tch-msgs');
        if (box) box.scrollTop = box.scrollHeight;
        pane.querySelector('#ldr-tch-ref').addEventListener('click', () => openTeacherThread(teacherId));
        pane.querySelector('#ldr-tch-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const inp = pane.querySelector('#ldr-tch-inp');
            if (!inp.value.trim()) return;
            await NIS.api(API, 'teacher_chat_send', { method: 'POST', body: { teacher_id: teacherId, body: inp.value.trim() } });
            inp.value = '';
            openTeacherThread(teacherId);
        });
    }

    async function renderCeoChat(main) {
        const d = await NIS.api(API, 'ceo_chat_messages');
        $('ldr-ceo-unread').classList.add('hidden');
        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>Private Channel with CEO</h2>
                    <p class="bidi-auto" dir="auto">تواصل مباشر مع المشرف العام واستقبال التنبيهات الإدارية</p>
                </div>
                <button type="button" class="btn btn-outline btn-sm" id="ldr-ceo-refresh">↻ Refresh</button>
            </div>
            <div class="card card-pad">
                <div class="chat-box" id="ldr-ceo-box">
                    ${d.messages.length ? d.messages.map(m => `
                        <div class="chat-msg ${m.sender_role === 'leader' ? 'mine' : ''}">
                            ${m.is_broadcast == 1 ? '<span class="badge badge-accent" style="margin-bottom:4px;">📢 Broadcast from CEO</span>' : ''}
                            <div class="bidi-auto" dir="auto">${esc(m.body)}</div>
                            <small class="mono-num">${esc(m.sender_name)} • ${esc(m.created_at)}</small>
                        </div>
                    `).join('') : '<div class="empty-state">No messages with CEO yet.</div>'}
                </div>
                ${d.can_send ? `
                    <form id="ldr-ceo-form" class="flex-gap">
                        <input type="text" class="form-control bidi-auto" dir="auto" id="ldr-ceo-inp" style="flex:1;" placeholder="اكتب رسالتك للمشرف العام..." required>
                        <button type="submit" class="btn btn-primary">Send to CEO</button>
                    </form>
                ` : '<div class="badge badge-danger">Messaging to CEO is currently closed for this account.</div>'}
            </div>
        `;
        const box = main.querySelector('#ldr-ceo-box');
        if (box) box.scrollTop = box.scrollHeight;
        main.querySelector('#ldr-ceo-refresh').addEventListener('click', () => renderCeoChat(main));
        main.querySelector('#ldr-ceo-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const inp = main.querySelector('#ldr-ceo-inp');
            if (!inp.value.trim()) return;
            await NIS.api(API, 'ceo_chat_send', { method: 'POST', body: { body: inp.value.trim() } });
            inp.value = '';
            renderCeoChat(main);
        });
    }

    function renderMyPermissions(main) {
        const items = Object.entries(state.perms);
        main.innerHTML = `
            <div class="panel-header"><div><h2>My CEO-Granted Permissions</h2><p>Controlled live by the CEO Permissions Center.</p></div></div>
            <div class="card card-pad">
                <div class="perm-grid">
                    ${items.map(([k, v]) => `
                        <div class="perm-toggle" style="cursor:default;">
                            <span class="badge ${v ? 'badge-success' : 'badge-danger'}">${v ? 'ENABLED' : 'LOCKED'}</span>
                            <span>${esc(k.replace(/^can_/, '').replace(/_/g, ' '))}</span>
                        </div>
                    `).join('')}
                </div>
            </div>
        `;
    }

    document.addEventListener('DOMContentLoaded', init);
})();
