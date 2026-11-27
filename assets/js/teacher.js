/**
 * ============================================================================
 * منصة نظم المعلومات — Teacher Portal Controller (V4: Student + Leader + CEO Chats)
 * ============================================================================
 */
(() => {
    const API = 'api/teacher_api.php';
    const esc = NIS.esc;
    const $ = id => document.getElementById(id);

    const state = {
        teacher: null,
        subjects: [],
        analytics: null,
        perms: {},
        chatFlags: {},
        activeSec: 'subjects',
        activeStudentId: 0,
        activeLeaderId: 0,
        activePeerTeacherId: 0,
        studentSearch: '',
        liveSyncStarted: false,
    };

    async function init() {
        NIS.initThemeButton('btn-open-themes');
        bindEvents();
        try {
            const res = await NIS.api(API, 'me');
            if (res.teacher) {
                setTeacher(res.teacher);
                await refreshBase();
                renderSection('subjects');
            } else {
                setTeacher(null);
            }
            startTeacherLiveSync();
        } catch (err) { NIS.toast(err.message, 'err'); }
    }

    function startTeacherLiveSync() {
        if (state.liveSyncStarted) return;
        state.liveSyncStarted = true;
        NIS.startLiveSync({
            endpoint: API,
            intervalMs: 15000,
            onData: async (data, changed) => {
                if (state.teacher && !data.authenticated) {
                    setTeacher(null);
                    NIS.toast('تم تعطيل الحساب أو إنهاء الجلسة من قبل الإدارة.', 'err');
                    return;
                }
                if (!state.teacher) return;

                const setB = (id, val) => {
                    const el = $(id);
                    if (!el) return;
                    el.textContent = val || 0;
                    el.classList.toggle('hidden', !(val > 0));
                };
                setB('tch-ceo-unread', data.unread_ceo);
                setB('tch-stu-unread', data.unread_students);
                setB('tch-ldr-unread', data.unread_leaders);
                setB('tch-tch-unread', data.unread_teachers);

                if (!changed) return;
                await refreshBase();
                if (!NIS.isModalOrTypingBusy()) {
                    const liveSecs = ['subjects', 'comments', 'perms', 'student-chat', 'teacher-chat', 'leader-chat', 'ceo-chat'];
                    if (liveSecs.includes(state.activeSec)) {
                        await renderSection(state.activeSec, true);
                    }
                }
            },
        });
    }

    function setTeacher(t) {
        state.teacher = t;
        const ok = Boolean(t);
        $('teacher-login-view').classList.toggle('hidden', ok);
        $('teacher-app-view').classList.toggle('hidden', !ok);
        $('teacher-top-badge').classList.toggle('hidden', !ok);
        $('btn-teacher-logout').classList.toggle('hidden', !ok);
        if (ok) {
            $('teacher-top-badge').textContent = t.full_name;
            state.perms = t.permissions || {};
        }
    }

    async function refreshBase() {
        const d = await NIS.api(API, 'overview');
        state.subjects = d.subjects || [];
        state.analytics = d.analytics || null;
        state.perms = d.permissions || state.perms;
        state.chatFlags = d.chat_flags || {};

        const setB = (id, val) => {
            const el = $(id);
            if (!el) return;
            el.textContent = val || 0;
            el.classList.toggle('hidden', !(val > 0));
        };
        setB('tch-ceo-unread', d.unread_ceo);
        setB('tch-stu-unread', d.unread_students);
        setB('tch-ldr-unread', d.unread_leaders);
        setB('tch-tch-unread', d.unread_teachers);

        // Show/hide chat items dynamically based on live CEO permissions & global switches!
        $('tch-nav-student-chat')?.classList.toggle('hidden', !state.chatFlags.teacher_student);
        $('tch-nav-teacher-chat')?.classList.toggle('hidden', !state.chatFlags.teacher_teacher);
        $('tch-nav-leader-chat')?.classList.toggle('hidden', !state.chatFlags.teacher_leader);
        $('tch-nav-ceo-chat')?.classList.toggle('hidden', !state.perms.can_message_ceo);
    }

    function bindEvents() {
        $('teacher-login-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await NIS.api(API, 'login', {
                    method: 'POST',
                    body: { username: $('tch-user').value.trim(), password: $('tch-pass').value },
                });
                setTeacher(res.teacher);
                await refreshBase();
                renderSection('subjects');
                NIS.toast('أهلاً بك في بوابة المدرسين!', 'ok');
            } catch (err) { NIS.toast(err.message, 'err'); }
        });

        $('btn-teacher-logout').addEventListener('click', async () => {
            await NIS.api(API, 'logout', { method: 'POST' });
            setTeacher(null);
        });

        $('btn-tch-mobile-nav').addEventListener('click', () => {
            $('teacher-sidebar').classList.toggle('mobile-open');
        });

        document.querySelectorAll('#teacher-sidebar .side-nav-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                $('teacher-sidebar').classList.remove('mobile-open');
                renderSection(btn.dataset.sec);
            });
        });
    }

    async function renderSection(sec, silent = false) {
        state.activeSec = sec;
        document.querySelectorAll('#teacher-sidebar .side-nav-btn').forEach(b => b.classList.toggle('active', b.dataset.sec === sec));
        const main = $('teacher-main-content');
        if (!silent) main.innerHTML = '<div class="empty-state">Loading...</div>';

        try {
            if (sec === 'subjects')     return renderSubjects(main);
            if (sec === 'quizzes')      return await NISStaffTools.renderQuizzesManager(main, { apiUrl: API, subjects: state.subjects, perms: state.perms });
            if (sec === 'comments')     return await NISStaffTools.renderCommentsManager(main, { apiUrl: API, perms: state.perms, isCeo: false });
            if (sec === 'curriculum')   return await NISStaffTools.renderCurriculumManager(main, { apiUrl: API, subjects: state.subjects, perms: state.perms, isCeo: false });
            if (sec === 'student-chat') return await renderStudentChat(main);
            if (sec === 'teacher-chat') return await renderTeacherPeerChat(main);
            if (sec === 'leader-chat')  return await renderLeaderChat(main);
            if (sec === 'ceo-chat')     return await renderCeoChat(main);
            if (sec === 'perms')        return renderMyPermissions(main);
        } catch (err) {
            main.innerHTML = `<div class="empty-state bidi-auto" dir="auto">${esc(err.message)}</div>`;
        }
    }

    function renderSubjects(main) {
        const an = state.analytics || {};
        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>My Assigned Subjects &amp; Teaching Analytics</h2>
                    <p class="bidi-auto" dir="auto">المواد المخصصة لك من المشرف العام وإحصائيات الدرجات والأسئلة</p>
                </div>
                <span class="badge badge-primary mono-num">${state.subjects.length} Assigned Courses</span>
            </div>
            <div class="kpi-grid">
                <div class="kpi-card"><small>Assigned Subjects</small><strong class="mono-num">${state.subjects.length}</strong><div class="kpi-sub">${an.lectures_total || 0} Lectures</div></div>
                <div class="kpi-card"><small>Quizzes &amp; Attempts</small><strong class="mono-num">${an.quizzes_total || 0} / ${an.attempts_total || 0}</strong><div class="kpi-sub">Submitted by students</div></div>
                <div class="kpi-card"><small>Average Student Score</small><strong class="mono-num">${an.avg_score || 0}%</strong><div class="kpi-sub">Across all attempts</div></div>
                <div class="kpi-card"><small>Q&amp;A Queue</small><strong class="mono-num" style="color:var(--warning);">${an.unanswered_comments || 0}</strong><div class="kpi-sub">${an.answered_comments || 0} Answered threads</div></div>
            </div>
            <div class="bento-grid">
                <div class="chart-card bento-span-7">
                    <div class="chart-head"><div><h4>Subject Content &amp; Attempts</h4><small>Lectures + quiz submissions per course</small></div></div>
                    <div class="chart-canvas" id="tch-chart-subs"></div>
                </div>
                <div class="chart-card bento-span-5">
                    <div class="chart-head"><div><h4>Student Score Tiers</h4><small>Distribution across all attempts</small></div></div>
                    <div class="chart-canvas" id="tch-chart-grades"></div>
                </div>
            </div>
            ${state.subjects.length ? `
                <div class="subjects-grid">
                    ${state.subjects.map(s => `
                        <div class="card card-pad">
                            <div class="flex-between" style="margin-bottom:8px;">
                                <span class="badge badge-primary">${esc(s.code_tag || 'SUB')}</span>
                                <span class="badge ${s.is_published == 1 ? 'badge-success' : 'badge-warning'}">${s.is_published == 1 ? 'Open' : 'Draft'}</span>
                            </div>
                            <h3 class="bidi-auto" dir="auto" style="margin:0 0 6px;">${esc(s.title)}</h3>
                            <p class="form-hint bidi-auto" dir="auto" style="margin:0 0 14px;">${esc(s.description || '')}</p>
                            <div class="flex-between" style="font-size:0.8rem;margin-bottom:12px;">
                                <span>${s.section_count} Sections • ${s.lecture_count} Lectures</span>
                                <span>${s.quiz_count} Quizzes</span>
                            </div>
                            <div class="flex-gap">
                                <button type="button" class="btn btn-primary btn-xs btn-tch-open-cur" data-sub="${s.id}">Inspect Curriculum</button>
                                <button type="button" class="btn btn-outline btn-xs btn-tch-open-qz" data-sub="${s.id}">Manage Quizzes</button>
                            </div>
                        </div>
                    `).join('')}
                </div>
            ` : '<div class="empty-state">No subjects assigned yet. Contact the CEO.</div>'}
        `;
        if (window.NISCharts) {
            NISCharts.bar('tch-chart-subs', { items: an.subject_bars || [] });
            NISCharts.donut('tch-chart-grades', {
                centerLabel: 'Attempts',
                centerValue: an.attempts_total || 0,
                segments: an.grade_buckets || [],
            });
        }
        main.querySelectorAll('.btn-tch-open-cur').forEach(b => b.addEventListener('click', () => {
            NISStaffTools.renderCurriculumManager(main, { apiUrl: API, subjects: state.subjects, perms: state.perms, isCeo: false, selectedSubjectId: Number(b.dataset.sub) });
        }));
        main.querySelectorAll('.btn-tch-open-qz').forEach(b => b.addEventListener('click', () => {
            NISStaffTools.renderQuizzesManager(main, { apiUrl: API, subjects: state.subjects, perms: state.perms });
        }));
    }

    // ------------------------------------------------------------------------
    // Teacher <-> ALL Students Chat (Searchable)
    // ------------------------------------------------------------------------
    async function renderStudentChat(main) {
        const d = await NIS.api(API, 'student_chat_list', { params: state.studentSearch ? { q: state.studentSearch } : {} });
        const list = d.students || [];
        main.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>Chat with Students</h2>
                    <p class="bidi-auto" dir="auto">ابحث عن أي طالب بالاسم أو الكود وتواصل معه مباشرة</p>
                </div>
                <div class="flex-gap">
                    <input type="search" id="tch-st-search" class="form-control bidi-auto" dir="auto" style="width:240px;" placeholder="بحث بالاسم أو الكود..." value="${esc(state.studentSearch)}">
                    <button type="button" class="btn btn-primary btn-sm" id="tch-st-search-go">Search</button>
                </div>
            </div>
            <div class="chat-workspace">
                <div class="card card-pad">
                    <h4 style="margin:0 0 10px;">Students (${list.length})</h4>
                    <div class="contact-list" id="tch-st-list">
                        ${list.length ? list.map(s => `
                            <button type="button" class="contact-item ${s.id == state.activeStudentId ? 'active' : ''}" data-sid="${s.id}">
                                <div style="min-width:0;">
                                    <strong class="bidi-auto" dir="auto" style="display:block;font-size:0.84rem;">${esc(s.full_name)}</strong>
                                    <small class="mono-num" style="color:var(--text-muted);">${esc(s.student_code)} • ${esc(s.group_code || 'NG')}</small>
                                </div>
                                ${s.unread > 0 ? `<span class="badge badge-danger mono-num">${s.unread}</span>` : ''}
                            </button>
                        `).join('') : '<div class="empty-state">No students found.</div>'}
                    </div>
                </div>
                <div class="card card-pad" id="tch-st-pane">
                    <div class="empty-state bidi-auto" dir="auto">اختر طالباً من القائمة لفتح المحادثة معه.</div>
                </div>
            </div>
        `;
        main.querySelector('#tch-st-search-go').addEventListener('click', () => {
            state.studentSearch = main.querySelector('#tch-st-search').value.trim();
            renderStudentChat(main);
        });
        main.querySelectorAll('#tch-st-list .contact-item').forEach(b => {
            b.addEventListener('click', () => openStudentThread(Number(b.dataset.sid)));
        });
        if (state.activeStudentId) openStudentThread(state.activeStudentId);
    }

    async function openStudentThread(studentId) {
        state.activeStudentId = studentId;
        document.querySelectorAll('#tch-st-list .contact-item').forEach(b => b.classList.toggle('active', Number(b.dataset.sid) === studentId));
        const pane = $('tch-st-pane');
        if (!pane) return;
        const d = await NIS.api(API, 'student_chat_messages', { params: { student_id: studentId } });
        pane.innerHTML = `
            <div class="flex-between" style="margin-bottom:10px;">
                <div><strong class="bidi-auto" dir="auto">${esc(d.student.full_name)}</strong> <span class="badge badge-muted mono-num">${esc(d.student.student_code)}</span></div>
                <button type="button" class="btn btn-ghost btn-xs" id="tch-st-ref">↻ Refresh</button>
            </div>
            <div class="chat-box" id="tch-st-msgs">
                ${d.messages.length ? d.messages.map(m => `
                    <div class="chat-msg ${m.sender_role === 'teacher' ? 'mine' : ''}">
                        <div class="bidi-auto" dir="auto">${esc(m.body)}</div>
                        <small class="mono-num">${esc(m.sender_name)} • ${esc(m.created_at)}</small>
                    </div>
                `).join('') : '<div class="empty-state">No messages yet. Start the conversation!</div>'}
            </div>
            <form id="tch-st-form" class="flex-gap">
                <input type="text" id="tch-st-inp" class="form-control bidi-auto" dir="auto" style="flex:1;" placeholder="اكتب رسالتك للطالب..." required>
                <button type="submit" class="btn btn-primary btn-sm">Send</button>
            </form>
        `;
        const box = pane.querySelector('#tch-st-msgs');
        if (box) box.scrollTop = box.scrollHeight;
        pane.querySelector('#tch-st-ref').addEventListener('click', () => openStudentThread(studentId));
        pane.querySelector('#tch-st-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const inp = pane.querySelector('#tch-st-inp');
            if (!inp.value.trim()) return;
            await NIS.api(API, 'student_chat_send', { method: 'POST', body: { student_id: studentId, body: inp.value.trim() } });
            inp.value = '';
            openStudentThread(studentId);
        });
    }

    // ------------------------------------------------------------------------
    // Teacher <-> Colleague Teachers Chat (Peer-to-Peer)
    // ------------------------------------------------------------------------
    async function renderTeacherPeerChat(main) {
        const d = await NIS.api(API, 'teacher_chat_list');
        const list = d.teachers || [];
        if (!state.activePeerTeacherId && list.length) state.activePeerTeacherId = list[0].id;
        main.innerHTML = `
            <div class="panel-header">
                <div><h2>Chat with Colleague Teachers</h2><p class="bidi-auto" dir="auto">تواصل وتنسيق مباشر مع زملائك المدرسين</p></div>
            </div>
            <div class="chat-workspace">
                <div class="card card-pad">
                    <h4 style="margin:0 0 10px;">Colleague Teachers (${list.length})</h4>
                    <div class="contact-list" id="tch-peer-list">
                        ${list.length ? list.map(t => `
                            <button type="button" class="contact-item ${t.id == state.activePeerTeacherId ? 'active' : ''}" data-tid="${t.id}">
                                <div style="min-width:0;">
                                    <strong class="bidi-auto" dir="auto" style="display:block;font-size:0.84rem;">${esc(t.full_name)}</strong>
                                    <small class="bidi-auto" dir="auto" style="color:var(--text-muted);">${esc(t.specialty || ('@' + t.username))}</small>
                                </div>
                                ${t.unread > 0 ? `<span class="badge badge-danger mono-num">${t.unread}</span>` : ''}
                            </button>
                        `).join('') : '<div class="empty-state">No other permitted teachers available yet.</div>'}
                    </div>
                </div>
                <div class="card card-pad" id="tch-peer-pane">
                    <div class="empty-state bidi-auto" dir="auto">اختر مدرساً من القائمة لبدء المحادثة.</div>
                </div>
            </div>
        `;
        main.querySelectorAll('#tch-peer-list .contact-item').forEach(b => {
            b.addEventListener('click', () => openTeacherPeerThread(Number(b.dataset.tid)));
        });
        if (state.activePeerTeacherId && list.some(t => t.id == state.activePeerTeacherId)) {
            openTeacherPeerThread(state.activePeerTeacherId);
        }
    }

    async function openTeacherPeerThread(peerId) {
        state.activePeerTeacherId = peerId;
        document.querySelectorAll('#tch-peer-list .contact-item').forEach(b => b.classList.toggle('active', Number(b.dataset.tid) === peerId));
        const pane = $('tch-peer-pane');
        if (!pane) return;
        const d = await NIS.api(API, 'teacher_chat_messages', { params: { teacher_id: peerId } });
        const myId = Number(state.teacher?.id || 0);
        pane.innerHTML = `
            <div class="flex-between" style="margin-bottom:10px;">
                <div><strong class="bidi-auto" dir="auto">${esc(d.teacher.full_name)}</strong> <span class="badge badge-primary">TEACHER</span></div>
                <button type="button" class="btn btn-ghost btn-xs" id="tch-peer-ref">↻ Refresh</button>
            </div>
            <div class="chat-box" id="tch-peer-msgs">
                ${d.messages.length ? d.messages.map(m => `
                    <div class="chat-msg ${Number(m.sender_id) === myId ? 'mine' : ''}">
                        <div class="bidi-auto" dir="auto">${esc(m.body)}</div>
                        <small class="mono-num">${esc(m.sender_name)} • ${esc(m.created_at)}</small>
                    </div>
                `).join('') : '<div class="empty-state">No messages yet. Say hello to your colleague!</div>'}
            </div>
            <form id="tch-peer-form" class="flex-gap">
                <input type="text" id="tch-peer-inp" class="form-control bidi-auto" dir="auto" style="flex:1;" placeholder="اكتب رسالتك لزميلك المدرس..." required>
                <button type="submit" class="btn btn-primary btn-sm">Send</button>
            </form>
        `;
        const box = pane.querySelector('#tch-peer-msgs');
        if (box) box.scrollTop = box.scrollHeight;
        pane.querySelector('#tch-peer-ref').addEventListener('click', () => openTeacherPeerThread(peerId));
        pane.querySelector('#tch-peer-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const inp = pane.querySelector('#tch-peer-inp');
            if (!inp.value.trim()) return;
            await NIS.api(API, 'teacher_chat_send', { method: 'POST', body: { teacher_id: peerId, body: inp.value.trim() } });
            inp.value = '';
            openTeacherPeerThread(peerId);
        });
    }

    // ------------------------------------------------------------------------
    // Teacher <-> Group Leaders Chat
    // ------------------------------------------------------------------------
    async function renderLeaderChat(main) {
        const d = await NIS.api(API, 'leader_chat_list');
        const list = d.leaders || [];
        if (!state.activeLeaderId && list.length) state.activeLeaderId = list[0].id;
        main.innerHTML = `
            <div class="panel-header">
                <div><h2>Chat with Group Leaders</h2><p class="bidi-auto" dir="auto">تواصل وتنسيق مباشر مع قادة المجموعات</p></div>
            </div>
            <div class="chat-workspace">
                <div class="card card-pad">
                    <h4 style="margin:0 0 10px;">Available Leaders (${list.length})</h4>
                    <div class="contact-list" id="tch-ldr-list">
                        ${list.length ? list.map(l => `
                            <button type="button" class="contact-item ${l.id == state.activeLeaderId ? 'active' : ''}" data-lid="${l.id}">
                                <div style="min-width:0;">
                                    <strong class="bidi-auto" dir="auto" style="display:block;font-size:0.84rem;">${esc(l.full_name)}</strong>
                                    <small class="mono-num" style="color:var(--text-muted);">@${esc(l.username)}</small>
                                </div>
                                ${l.unread > 0 ? `<span class="badge badge-danger mono-num">${l.unread}</span>` : ''}
                            </button>
                        `).join('') : '<div class="empty-state">No leaders currently open for teacher chat.</div>'}
                    </div>
                </div>
                <div class="card card-pad" id="tch-ldr-pane">
                    <div class="empty-state bidi-auto" dir="auto">اختر قائداً من القائمة لبدء المحادثة.</div>
                </div>
            </div>
        `;
        main.querySelectorAll('#tch-ldr-list .contact-item').forEach(b => {
            b.addEventListener('click', () => openLeaderThread(Number(b.dataset.lid)));
        });
        if (state.activeLeaderId) openLeaderThread(state.activeLeaderId);
    }

    async function openLeaderThread(leaderId) {
        state.activeLeaderId = leaderId;
        document.querySelectorAll('#tch-ldr-list .contact-item').forEach(b => b.classList.toggle('active', Number(b.dataset.lid) === leaderId));
        const pane = $('tch-ldr-pane');
        if (!pane) return;
        const d = await NIS.api(API, 'leader_chat_messages', { params: { leader_id: leaderId } });
        pane.innerHTML = `
            <div class="flex-between" style="margin-bottom:10px;">
                <div><strong class="bidi-auto" dir="auto">${esc(d.leader.full_name)}</strong> <span class="badge badge-accent">LEADER</span></div>
                <button type="button" class="btn btn-ghost btn-xs" id="tch-ldr-ref">↻ Refresh</button>
            </div>
            <div class="chat-box" id="tch-ldr-msgs">
                ${d.messages.length ? d.messages.map(m => `
                    <div class="chat-msg ${m.sender_role === 'teacher' ? 'mine' : ''}">
                        <div class="bidi-auto" dir="auto">${esc(m.body)}</div>
                        <small class="mono-num">${esc(m.sender_name)} • ${esc(m.created_at)}</small>
                    </div>
                `).join('') : '<div class="empty-state">No messages yet. Say hello!</div>'}
            </div>
            <form id="tch-ldr-form" class="flex-gap">
                <input type="text" id="tch-ldr-inp" class="form-control bidi-auto" dir="auto" style="flex:1;" placeholder="اكتب رسالتك للقائد..." required>
                <button type="submit" class="btn btn-primary btn-sm">Send</button>
            </form>
        `;
        const box = pane.querySelector('#tch-ldr-msgs');
        if (box) box.scrollTop = box.scrollHeight;
        pane.querySelector('#tch-ldr-ref').addEventListener('click', () => openLeaderThread(leaderId));
        pane.querySelector('#tch-ldr-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const inp = pane.querySelector('#tch-ldr-inp');
            if (!inp.value.trim()) return;
            await NIS.api(API, 'leader_chat_send', { method: 'POST', body: { leader_id: leaderId, body: inp.value.trim() } });
            inp.value = '';
            openLeaderThread(leaderId);
        });
    }

    async function renderCeoChat(main) {
        const d = await NIS.api(API, 'ceo_chat_messages');
        $('tch-ceo-unread').classList.add('hidden');
        main.innerHTML = `
            <div class="panel-header">
                <div><h2>Private Channel with CEO</h2><p class="bidi-auto" dir="auto">تواصل مباشر مع المشرف العام</p></div>
                <button type="button" class="btn btn-outline btn-sm" id="tch-ceo-refresh">↻ Refresh</button>
            </div>
            <div class="card card-pad">
                <div class="chat-box" id="tch-ceo-box">
                    ${d.messages.length ? d.messages.map(m => `
                        <div class="chat-msg ${m.sender_role === 'teacher' ? 'mine' : ''}">
                            ${m.is_broadcast == 1 ? '<span class="badge badge-accent" style="margin-bottom:4px;">📢 Broadcast from CEO</span>' : ''}
                            <div class="bidi-auto" dir="auto">${esc(m.body)}</div>
                            <small class="mono-num">${esc(m.sender_name)} • ${esc(m.created_at)}</small>
                        </div>
                    `).join('') : '<div class="empty-state">No messages with CEO yet.</div>'}
                </div>
                ${d.can_send ? `
                    <form id="tch-ceo-form" class="flex-gap">
                        <input type="text" class="form-control bidi-auto" dir="auto" id="tch-ceo-inp" style="flex:1;" placeholder="اكتب رسالتك للمشرف العام..." required>
                        <button type="submit" class="btn btn-primary">Send to CEO</button>
                    </form>
                ` : '<div class="badge badge-danger">Messaging to CEO is currently closed for this account.</div>'}
            </div>
        `;
        const box = main.querySelector('#tch-ceo-box');
        if (box) box.scrollTop = box.scrollHeight;
        main.querySelector('#tch-ceo-refresh').addEventListener('click', () => renderCeoChat(main));
        main.querySelector('#tch-ceo-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const inp = main.querySelector('#tch-ceo-inp');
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
