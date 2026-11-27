/**
 * ============================================================================
 * منصة نظم المعلومات — Student Portal Controller (Udemy UI, Quizzes, Comments, Chat)
 * ============================================================================
 */
(() => {
    const API = 'api/student_api.php';
    const state = {
        student: null,
        groups: [],
        subjects: [],
        activeView: 'catalog',
        activeSubjectId: 0,
        curriculum: null,
        activeLectureId: 0,
        activeVideoId: '',
        lectureData: null,
        activeLecTab: 'overview',
        activeChatRole: '',
        activeChatTargetId: 0,
        quizTimerHandle: null,
        liveSyncStarted: false,
    };

    const $ = id => document.getElementById(id);

    async function init() {
        NIS.initThemeButton('btn-open-themes');
        bindEvents();

        try {
            const boot = await NIS.api(API, 'bootstrap');
            NIS.startExtensionGuard(boot.platform?.extension_guard_mode || 'strict', (reason) => {
                NISPlayer.blockForExtension(reason);
                NIS.reportSecurityAlert(API, 'extension_blocked', reason);
            });
            state.groups = boot.groups || [];
            renderGroupOptions();
            if (boot.student) {
                setStudent(boot.student);
                await loadSubjects();
            } else {
                setStudent(null);
            }
            startStudentLiveSync();
        } catch (err) {
            if (err?.status === 503 && err?.data?.maintenance) {
                location.reload();
                return;
            }
            NIS.toast(err.message, 'err');
        }
    }

    function startStudentLiveSync() {
        if (state.liveSyncStarted) return;
        state.liveSyncStarted = true;
        NIS.startLiveSync({
            endpoint: API,
            intervalMs: 15000,
            onMaintenance: () => {
                NIS.toast('تم تفعيل وضع الصيانة المؤقتة من قبل الإدارة...', 'info');
                setTimeout(() => location.reload(), 600);
            },
            onVpnBlocked: () => {
                NIS.toast('تم اكتشاف VPN أو اتصال من خارج مصر...', 'err');
                setTimeout(() => location.reload(), 500);
            },
            onData: async (data, changed) => {
                // Live Extension Guard mode update (strip <-> strict)
                if (data.platform?.extension_guard_mode) {
                    NIS.startExtensionGuard(data.platform.extension_guard_mode, (reason) => {
                        NISPlayer.blockForExtension(reason);
                        NIS.reportSecurityAlert(API, 'extension_blocked', reason);
                    });
                }
                // Live branding update
                if (data.platform?.name_ar) {
                    const bAr = $('brand-name-ar');
                    if (bAr && bAr.textContent !== data.platform.name_ar) bAr.textContent = data.platform.name_ar;
                    const cHero = $('catalog-hero-title');
                    if (cHero) cHero.textContent = 'مرحباً بك في ' + data.platform.name_ar;
                }
                if (data.platform?.name_en) {
                    const bEn = $('brand-name-en');
                    if (bEn && bEn.textContent !== data.platform.name_en) bEn.textContent = data.platform.name_en;
                }

                // Session ended / student banned live check
                if (state.student && !data.authenticated) {
                    setStudent(null);
                    NIS.toast('تم إنهاء الجلسة أو تحديث حالة حسابك من قبل الإدارة.', 'err');
                    return;
                }
                if (!state.student) return;

                // Update student badges live (group / strike / status changed by CEO)
                if (data.student) {
                    state.student = { ...state.student, ...data.student };
                    $('top-student-badge').textContent = `${state.student.student_code} • ${state.student.group_code || 'NG'}`;
                    $('hero-student-name').textContent = state.student.full_name;
                    $('hero-student-code').textContent = 'Code: ' + state.student.student_code;
                    $('hero-student-group').textContent = state.student.group_name || 'NG — No Group';
                }

                // Update unread messages badge live
                const badge = $('st-unread-badge');
                if (badge) {
                    const unread = Number(data.unread_messages) || 0;
                    badge.textContent = unread;
                    badge.classList.toggle('hidden', unread <= 0);
                }

                if (!changed) return;

                // Non-disruptive live refresh based on current view
                if (state.activeView === 'catalog') {
                    await loadSubjects(true);
                } else if (state.activeView === 'course' && state.activeSubjectId > 0) {
                    await silentSyncActiveCourse();
                } else if (state.activeView === 'history') {
                    await loadHistory(true);
                } else if (state.activeView === 'leader-chat') {
                    const inp = $('st-leader-msg-inp');
                    if (!inp || inp.value.trim() === '') {
                        await loadLeaderChat(state.activeChatRole, state.activeChatTargetId, true);
                    }
                }
            },
        });
    }

    async function silentSyncActiveCourse() {
        try {
            const data = await NIS.api(API, 'subject_detail', { params: { subject_id: state.activeSubjectId } });
            state.curriculum = data;
            $('course-breadcrumb').textContent = data.subject.title;
            $('sidebar-subject-title').textContent = data.subject.title;
            $('sidebar-nav-mode').textContent = data.subject.free_navigation == 1 ? 'Free Navigation Enabled' : 'Sequential Unlock';
            $('course-progress-pill').textContent = data.stats.progress_percent + '%';
            $('sidebar-completed-txt').textContent = `${data.stats.completed_lectures} / ${data.stats.total_lectures}`;
            $('sidebar-progress-bar').style.width = data.stats.progress_percent + '%';
            renderCurriculumSidebar(state.activeLectureId);

            if (state.activeLectureId > 0) {
                const lData = await NIS.api(API, 'lecture_detail', { params: { lecture_id: state.activeLectureId } });
                state.lectureData = lData;
                const lec = lData.lecture;
                $('lec-section-badge').textContent = lec.section_title;
                $('lec-title').textContent = lec.title;
                $('lec-desc').textContent = lec.description || '';
                $('cnt-files').textContent = lData.attachments.length;
                $('cnt-quizzes').textContent = lData.quizzes.length;
                $('cnt-comments').textContent = lData.comments.length;

                // Only remount YouTube player if CEO actually changed the video ID (NEVER interrupt playback!)
                if (lec.youtube_video_id && lec.youtube_video_id !== state.activeVideoId) {
                    state.activeVideoId = lec.youtube_video_id;
                    const wm = `${state.student.student_code} • ${state.student.full_name.split(' ').slice(0, 2).join(' ')}`;
                    await NISPlayer.mount($('lecture-player-mount'), {
                        videoId: lec.youtube_video_id,
                        lectureTitle: lec.title,
                        watermarkText: wm,
                        startSec: lData.progress?.last_position_sec || 0,
                        onProgress: async (sec, done, dur) => {
                            try {
                                await NIS.api(API, 'save_progress', {
                                    method: 'POST',
                                    body: { lecture_id: state.activeLectureId, position_sec: sec, duration_sec: dur || 0, mark_completed: done },
                                });
                            } catch {}
                        },
                    });
                }

                renderLectureOverview();
                renderLectureFiles();
                if (!state.quizTimerHandle && !NIS.isModalOrTypingBusy()) {
                    renderLectureQuizzes();
                }
                const ae = document.activeElement;
                const typingComment = ae && (ae.id === 'new-comment-text' || ae.closest('#lec-tab-comments'));
                if (!typingComment) {
                    renderLectureComments();
                }
            }
        } catch (err) {
            if (err?.status === 404 || err?.status === 403) {
                NIS.toast('تم تحديث حالة هذه المادة أو إغلاقها للمراجعة.', 'info');
                $('tab-active-course').classList.add('hidden');
                switchMainView('catalog');
            }
        }
    }

    function renderGroupOptions() {
        const sel = $('st-group');
        if (!sel) return;
        sel.innerHTML = state.groups.map(g =>
            `<option value="${g.id}" ${g.is_default == 1 ? 'selected' : ''}>${NIS.esc(g.group_name)}</option>`
        ).join('');
    }

    function setStudent(st) {
        state.student = st;
        const loggedIn = Boolean(st);
        $('student-login-view').classList.toggle('hidden', loggedIn);
        $('student-app-view').classList.toggle('hidden', !loggedIn);
        $('top-student-badge').classList.toggle('hidden', !loggedIn);
        $('btn-student-logout').classList.toggle('hidden', !loggedIn);

        if (loggedIn) {
            $('top-student-badge').textContent = `${st.student_code} • ${st.group_code || 'NG'}`;
            $('hero-student-name').textContent = st.full_name;
            $('hero-student-code').textContent = 'Code: ' + st.student_code;
            $('hero-student-group').textContent = st.group_name || 'NG — No Group';
        } else {
            NISPlayer.destroy();
        }
    }

    function switchMainView(viewName) {
        state.activeView = viewName;
        ['catalog', 'course', 'history', 'leader-chat'].forEach(v => {
            $('view-' + v).classList.toggle('hidden', v !== viewName);
        });
        document.querySelectorAll('#student-nav-tabs .nav-tab').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.view === viewName);
        });
        if (viewName !== 'course') {
            NISPlayer.destroy();
        }
        if (viewName === 'catalog') loadSubjects();
        if (viewName === 'history') loadHistory();
        if (viewName === 'leader-chat') loadLeaderChat();
    }

    function bindEvents() {
        $('student-login-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = $('btn-st-login');
            btn.disabled = true;
            try {
                const res = await NIS.api(API, 'login', {
                    method: 'POST',
                    body: {
                        full_name: $('st-full-name').value.trim(),
                        student_code: $('st-code').value.trim(),
                        group_id: Number($('st-group').value) || 0,
                        device_fp: NIS.getDeviceFp(),
                        hw_id: NIS.getHardwareId(),
                        hw_summary: NIS.getHardwareSummary(),
                    },
                });
                setStudent(res.student);
                NIS.toast('تم تسجيل الدخول بنجاح! أهلاً بك في المنصة.', 'ok');
                if (res.group_lock_notice) {
                    setTimeout(() => NIS.toast(res.group_lock_notice, 'info'), 450);
                }
                await loadSubjects();
            } catch (err) {
                NIS.toast(err.message, 'err');
            } finally {
                btn.disabled = false;
            }
        });

        $('btn-student-logout').addEventListener('click', async () => {
            try { await NIS.api(API, 'logout', { method: 'POST' }); } catch {}
            setStudent(null);
            NIS.toast('تم تسجيل الخروج.', 'info');
        });

        document.querySelectorAll('#student-nav-tabs .nav-tab').forEach(btn => {
            btn.addEventListener('click', () => switchMainView(btn.dataset.view));
        });

        $('btn-back-catalog').addEventListener('click', () => switchMainView('catalog'));

        document.querySelectorAll('#lecture-tabs .lec-tab-btn').forEach(btn => {
            btn.addEventListener('click', () => setLectureTab(btn.dataset.ltab));
        });

        $('btn-mark-complete').addEventListener('click', async () => {
            if (!state.activeLectureId) return;
            try {
                await NIS.api(API, 'save_progress', {
                    method: 'POST',
                    body: { lecture_id: state.activeLectureId, position_sec: NISPlayer.getCurrentTime(), mark_completed: true },
                });
                NIS.toast('تم تحديد المحاضرة كمكتملة! تم فتح المحاضرة التالية إن وجدت.', 'ok');
                await openSubject(state.activeSubjectId, state.activeLectureId);
            } catch (err) {
                NIS.toast(err.message, 'err');
            }
        });
    }

    function setLectureTab(tab) {
        state.activeLecTab = tab;
        document.querySelectorAll('#lecture-tabs .lec-tab-btn').forEach(b => {
            b.classList.toggle('active', b.dataset.ltab === tab);
        });
        ['overview', 'files', 'quiz', 'comments'].forEach(t => {
            $('lec-tab-' + t).classList.toggle('hidden', t !== tab);
        });
    }

    function renderStudentAnalytics(an) {
        const hub = $('student-analytics-hub');
        if (!hub || !an) return;
        hub.classList.remove('hidden');
        hub.innerHTML = `
            <div class="chart-card bento-span-4">
                <div class="chart-head">
                    <div>
                        <h4>Overall Study Progress</h4>
                        <small>${an.completed_lectures} / ${an.total_lectures} Lectures Completed • ${an.quizzes_passed}/${an.quizzes_taken} Quizzes Passed</small>
                    </div>
                    <span class="badge badge-primary mono-num">${an.completed_lectures}/${an.total_lectures} Done</span>
                </div>
                <div class="chart-canvas" id="st-chart-gauge"></div>
            </div>
            <div class="chart-card bento-span-4">
                <div class="chart-head">
                    <div>
                        <h4>Subject Mastery</h4>
                        <small>Completion % across your published courses</small>
                    </div>
                </div>
                <div class="chart-canvas" id="st-chart-mastery"></div>
            </div>
            <div class="chart-card bento-span-4">
                <div class="chart-head">
                    <div>
                        <h4>Quiz Score Trend</h4>
                        <small>Average Score: <strong class="mono-num">${an.avg_score}%</strong></small>
                    </div>
                </div>
                <div class="chart-canvas" id="st-chart-trend"></div>
            </div>
        `;
        if (window.NISCharts) {
            NISCharts.radialGauge('st-chart-gauge', {
                value: an.progress_percent || 0,
                max: 100,
                label: (an.progress_percent || 0) + '%',
                sublabel: `${an.completed_lectures}/${an.total_lectures} Lecs`,
                color: 'var(--primary)',
            });
            NISCharts.radar('st-chart-mastery', {
                axes: an.subject_mastery || [],
                max: 100,
                color: 'var(--success)',
            });
            NISCharts.area('st-chart-trend', {
                points: an.quiz_trend || [],
                max: 100,
                unit: '%',
                color: 'var(--primary)',
            });
        }
    }

    // =========================================================================
    // 1) Subjects Catalog
    // =========================================================================
    async function loadSubjects(silent = false) {
        const grid = $('subjects-grid');
        if (!silent) grid.innerHTML = '<div class="empty-state">Loading subjects...</div>';
        try {
            const res = await NIS.api(API, 'subjects');
            state.subjects = res.subjects || [];
            if (res.analytics) {
                renderStudentAnalytics(res.analytics);
            }
            const badge = $('st-unread-badge');
            if ((res.unread_messages || 0) > 0) {
                badge.textContent = res.unread_messages;
                badge.classList.remove('hidden');
            } else {
                badge.classList.add('hidden');
            }

            if (!state.subjects.length) {
                grid.innerHTML = `<div class="empty-state bidi-auto" dir="auto">لا توجد مواد مفتوحة حالياً. انتظر حتى يتم إتاحة المواد الدراسية.</div>`;
                return;
            }

            grid.innerHTML = state.subjects.map(sub => {
                const total = Number(sub.lecture_count) || 0;
                const done = Number(sub.completed_count) || 0;
                const pct = total > 0 ? Math.round((done / total) * 100) : 0;
                return `
                    <article class="subject-card" data-sub-id="${sub.id}">
                        <div class="subject-banner" style="background:linear-gradient(135deg, ${NIS.esc(sub.accent_color || '#1D63ED')} 0%, #0f172a 100%);">
                            <div class="subject-icon">${NIS.esc(sub.icon_label || 'NIS')}</div>
                            <span class="subject-code-pill">${NIS.esc(sub.code_tag || 'COURSE')}</span>
                        </div>
                        <div class="subject-body">
                            <h3 class="bidi-auto" dir="auto">${NIS.esc(sub.title)}</h3>
                            <p class="bidi-auto" dir="auto">${NIS.esc(sub.description || '')}</p>
                            <div class="subject-meta-row">
                                <span class="subject-meta-chip">${sub.section_count} Sections • ${total} Lectures</span>
                                <span class="subject-meta-chip">${sub.quiz_count} Quizzes</span>
                            </div>
                            <div class="progress-bar-track"><div class="progress-bar-fill" style="width:${pct}%"></div></div>
                            <div class="subject-card-footer">
                                <span class="mono-num" style="color:var(--text-muted);">${pct}% Complete</span>
                                <span class="subject-open-cta">${pct > 0 ? 'Continue Learning →' : 'Start Course →'}</span>
                            </div>
                        </div>
                    </article>
                `;
            }).join('');

            grid.querySelectorAll('.subject-card').forEach(card => {
                card.addEventListener('click', () => openSubject(Number(card.dataset.subId)));
            });
        } catch (err) {
            grid.innerHTML = `<div class="empty-state">${NIS.esc(err.message)}</div>`;
        }
    }

    // =========================================================================
    // 2) Udemy Course View + Curriculum Sidebar
    // =========================================================================
    async function openSubject(subjectId, preferLectureId = 0) {
        state.activeSubjectId = subjectId;
        $('tab-active-course').classList.remove('hidden');
        switchMainView('course');

        try {
            const data = await NIS.api(API, 'subject_detail', { params: { subject_id: subjectId } });
            state.curriculum = data;

            $('course-breadcrumb').textContent = data.subject.title;
            $('sidebar-subject-title').textContent = data.subject.title;
            $('sidebar-nav-mode').textContent = data.subject.free_navigation == 1 ? 'Free Navigation Enabled' : 'Sequential Unlock';
            $('course-progress-pill').textContent = data.stats.progress_percent + '%';
            $('sidebar-completed-txt').textContent = `${data.stats.completed_lectures} / ${data.stats.total_lectures}`;
            $('sidebar-progress-bar').style.width = data.stats.progress_percent + '%';

            // Pick target lecture
            let targetLec = preferLectureId;
            if (!targetLec) {
                for (const sec of data.sections) {
                    for (const l of sec.lectures) {
                        if (l.is_unlocked && !l.is_completed) { targetLec = l.id; break; }
                    }
                    if (targetLec) break;
                }
                if (!targetLec && data.sections[0]?.lectures[0]) {
                    targetLec = data.sections[0].lectures[0].id;
                }
            }

            renderCurriculumSidebar(targetLec);
            if (targetLec) {
                await openLecture(targetLec);
            } else {
                NISPlayer.destroy();
                $('lecture-player-mount').innerHTML = `<div class="empty-state bidi-auto" dir="auto">لا توجد محاضرات مضافة لهذه المادة بعد.</div>`;
            }
        } catch (err) {
            NIS.toast(err.message, 'err');
        }
    }

    function renderCurriculumSidebar(activeLecId) {
        const data = state.curriculum;
        if (!data) return;
        const acc = $('curriculum-accordion');
        acc.innerHTML = data.sections.map((sec, sIdx) => `
            <div class="sec-block" data-sec-id="${sec.id}">
                <button type="button" class="sec-toggle">
                    <span class="bidi-auto" dir="auto">${sIdx + 1}. ${NIS.esc(sec.title)}</span>
                    <span class="badge badge-muted mono-num">${sec.lectures.length}</span>
                </button>
                <div class="sec-lectures">
                    ${sec.lectures.map((lec, lIdx) => {
                        const cls = ['lec-row'];
                        if (lec.id === activeLecId) cls.push('active');
                        if (lec.is_completed) cls.push('completed');
                        if (!lec.is_unlocked) cls.push('locked');
                        const dot = !lec.is_unlocked ? '🔒' : (lec.is_completed ? '✓' : (lIdx + 1));
                        return `
                            <button type="button" class="${cls.join(' ')}" data-lec-id="${lec.id}" data-unlocked="${lec.is_unlocked ? '1' : '0'}">
                                <span class="lec-status-dot">${dot}</span>
                                <span class="lec-info">
                                    <strong class="bidi-auto" dir="auto">${NIS.esc(lec.title)}</strong>
                                    <small>
                                        <span class="mono-num">▶ ${NIS.esc(lec.duration_label || '15:00')}</span>
                                        ${lec.attachment_count > 0 ? `<span>📎 ${lec.attachment_count}</span>` : ''}
                                        ${lec.quizzes.length > 0 ? `<span>📝 ${lec.quizzes.length}</span>` : ''}
                                    </small>
                                </span>
                            </button>
                        `;
                    }).join('')}
                </div>
            </div>
        `).join('');

        acc.querySelectorAll('.sec-toggle').forEach(btn => {
            btn.addEventListener('click', () => btn.closest('.sec-block').classList.toggle('collapsed'));
        });
        acc.querySelectorAll('.lec-row').forEach(btn => {
            btn.addEventListener('click', () => {
                if (btn.dataset.unlocked !== '1') {
                    NIS.toast('أكمل المحاضرة السابقة أولاً لفتح هذه المحاضرة.', 'err');
                    return;
                }
                openLecture(Number(btn.dataset.lecId));
            });
        });

        // Subject / Section level exams box
        const exBox = $('subject-exams-sidebar');
        if (data.subject_quizzes && data.subject_quizzes.length) {
            exBox.classList.remove('hidden');
            exBox.innerHTML = `
                <div style="font-size:0.78rem;font-weight:800;color:var(--text-muted);margin-bottom:8px;">SUBJECT &amp; SECTION EXAMS</div>
                ${data.subject_quizzes.map(q => `
                    <div class="flex-between" style="padding:8px 10px;border:1px solid var(--border);border-radius:10px;margin-bottom:6px;background:var(--surface-2);">
                        <div style="min-width:0;">
                            <strong class="bidi-auto" dir="auto" style="font-size:0.84rem;display:block;">${NIS.esc(q.title)}</strong>
                            <small class="mono-num" style="color:var(--text-muted);">${q.question_count} Qs${q.last_percent !== null ? ' • Last: ' + q.last_percent + '%' : ''}</small>
                        </div>
                        <button type="button" class="btn btn-primary btn-xs btn-launch-quiz" data-quiz-id="${q.id}">
                            ${q.is_taken == 1 && q.retake_unlocked != 1 ? 'Review' : 'Start'}
                        </button>
                    </div>
                `).join('')}
            `;
            exBox.querySelectorAll('.btn-launch-quiz').forEach(b => {
                b.addEventListener('click', () => launchQuizModal(Number(b.dataset.quizId)));
            });
        } else {
            exBox.classList.add('hidden');
        }
    }

    // =========================================================================
    // 3) Lecture Detail + Shielded Player + Notes + Attachments + Quizzes + Q&A
    // =========================================================================
    async function openLecture(lectureId) {
        state.activeLectureId = lectureId;
        renderCurriculumSidebar(lectureId);

        try {
            const data = await NIS.api(API, 'lecture_detail', { params: { lecture_id: lectureId } });
            state.lectureData = data;
            const lec = data.lecture;

            $('lec-section-badge').textContent = lec.section_title;
            $('lec-title').textContent = lec.title;
            $('lec-desc').textContent = lec.description || '';

            const compBtn = $('btn-mark-complete');
            compBtn.classList.remove('hidden');
            compBtn.textContent = data.progress?.is_completed ? '✓ Completed' : '✓ Mark Completed';
            compBtn.disabled = Boolean(data.progress?.is_completed);

            // Mount shielded player with smart edge pause masks & subtle corner watermark
            state.activeVideoId = lec.youtube_video_id || '';
            const wm = `${state.student.student_code} • ${state.student.full_name.split(' ').slice(0, 2).join(' ')}`;
            await NISPlayer.mount($('lecture-player-mount'), {
                videoId: lec.youtube_video_id,
                lectureTitle: lec.title,
                watermarkText: wm,
                startSec: data.progress?.last_position_sec || 0,
                onProgress: async (sec, done, dur) => {
                    try {
                        await NIS.api(API, 'save_progress', {
                            method: 'POST',
                            body: { lecture_id: lectureId, position_sec: sec, duration_sec: dur || 0, mark_completed: done },
                        });
                    } catch {}
                },
            });

            $('cnt-files').textContent = data.attachments.length;
            $('cnt-quizzes').textContent = data.quizzes.length;
            $('cnt-comments').textContent = data.comments.length;

            renderLectureOverview();
            renderLectureFiles();
            renderLectureQuizzes();
            renderLectureComments();
        } catch (err) {
            NIS.toast(err.message, 'err');
        }
    }

    function renderLectureOverview() {
        const lec = state.lectureData.lecture;
        $('lec-tab-overview').innerHTML = `
            <h4 style="margin:0 0 8px;">Lecture Summary &amp; Notes</h4>
            <div class="bidi-auto" dir="auto" style="white-space:pre-wrap;line-height:1.75;color:var(--text);">
                ${NIS.esc(lec.notes_text || lec.description || 'لا توجد ملاحظات نصية مضافة لهذه المحاضرة.')}
            </div>
        `;
    }

    function renderLectureFiles() {
        const atts = state.lectureData.attachments || [];
        const el = $('lec-tab-files');
        if (!atts.length) {
            el.innerHTML = `<div class="empty-state bidi-auto" dir="auto">لا توجد صور أو ملفات مرفقة بهذه المحاضرة حتى الآن.</div>`;
            return;
        }
        const photos = atts.filter(a => a.file_kind === 'photo');
        const txts = atts.filter(a => a.file_kind === 'txt');
        const pdfs = atts.filter(a => a.file_kind === 'pdf');

        let html = '';
        if (photos.length) {
            html += `<h4 style="margin:0 0 10px;">Photos &amp; Diagrams (${photos.length})</h4><div class="photo-grid">`;
            html += photos.map(p => `
                <div class="photo-tile" data-src="${NIS.esc(p.view_url)}" data-cap="${NIS.esc(p.title)}">
                    <img src="${NIS.esc(p.view_url)}" alt="${NIS.esc(p.title)}" loading="lazy" decoding="async">
                    <div class="photo-tile-cap bidi-auto" dir="auto">${NIS.esc(p.title)}</div>
                </div>
            `).join('') + '</div>';
        }
        if (txts.length) {
            html += `<h4 style="margin:14px 0 10px;">Text Files — TXT (${txts.length})</h4>`;
            html += txts.map(t => `
                <div class="txt-card">
                    <div class="txt-card-head">
                        <strong class="bidi-auto" dir="auto">${NIS.esc(t.title)}</strong>
                        <div class="flex-gap">
                            <span class="badge badge-muted mono-num">${NIS.fmtBytes(t.file_size)}</span>
                            <a class="btn btn-primary btn-xs" href="${NIS.esc(t.download_url)}">Download TXT</a>
                        </div>
                    </div>
                    <pre class="txt-pre bidi-auto" dir="auto">${NIS.esc(t.txt_preview || '')}</pre>
                </div>
            `).join('');
        }
        if (pdfs.length) {
            html += `<h4 style="margin:14px 0 10px;">PDF Documents (${pdfs.length})</h4>`;
            html += pdfs.map(f => `
                <div class="flex-between" style="padding:12px 14px;border:1px solid var(--border);border-radius:12px;margin-bottom:8px;background:var(--surface-2);">
                    <div>
                        <strong class="bidi-auto" dir="auto">${NIS.esc(f.title)}</strong>
                        <div class="form-hint mono-num">${NIS.esc(f.original_name)} • ${NIS.fmtBytes(f.file_size)}</div>
                    </div>
                    <div class="flex-gap">
                        <a class="btn btn-outline btn-xs" href="${NIS.esc(f.view_url)}" target="_blank" rel="noopener">Preview</a>
                        <a class="btn btn-primary btn-xs" href="${NIS.esc(f.download_url)}">Download</a>
                    </div>
                </div>
            `).join('');
        }

        el.innerHTML = html;
        el.querySelectorAll('.photo-tile').forEach(tile => {
            tile.addEventListener('click', () => NIS.openLightbox(tile.dataset.src, tile.dataset.cap));
        });
    }

    function renderLectureQuizzes() {
        const qzs = state.lectureData.quizzes || [];
        const el = $('lec-tab-quiz');
        if (!qzs.length) {
            el.innerHTML = `<div class="empty-state bidi-auto" dir="auto">لا يوجد اختبار مرتبط بهذه المحاضرة حالياً.</div>`;
            return;
        }
        el.innerHTML = qzs.map(q => {
            const locked = q.is_taken == 1 && q.retake_unlocked != 1;
            return `
                <div class="card card-pad" style="margin-bottom:12px;background:var(--surface-2);">
                    <div class="flex-between">
                        <div>
                            <h4 class="bidi-auto" dir="auto" style="margin:0 0 4px;">${NIS.esc(q.title)}</h4>
                            <p class="bidi-auto" dir="auto" style="margin:0 0 8px;font-size:0.84rem;color:var(--text-muted);">${NIS.esc(q.description || '')}</p>
                            <div class="flex-gap">
                                <span class="badge badge-primary mono-num">${q.question_count} Questions</span>
                                ${q.time_limit_min > 0 ? `<span class="badge badge-warning mono-num">⏱ ${q.time_limit_min} min</span>` : ''}
                                <span class="badge badge-muted mono-num">Pass: ${q.pass_percent}%</span>
                                ${locked
                                    ? `<span class="badge badge-danger">Locked (Taken Once)</span>`
                                    : (q.retake_unlocked == 1 ? `<span class="badge badge-success">Retake Open</span>` : `<span class="badge badge-success">Available (1 Attempt)</span>`)
                                }
                                ${q.last_percent !== null ? `<span class="badge ${q.last_passed == 1 ? 'badge-success' : 'badge-danger'} mono-num">Last Score: ${q.last_score}/${q.last_total} (${q.last_percent}%)</span>` : ''}
                            </div>
                        </div>
                        <button type="button" class="btn ${locked ? 'btn-outline' : 'btn-primary'} btn-sm btn-start-quiz" data-quiz-id="${q.id}">
                            ${locked ? 'View Result / Locked' : 'Start Quiz'}
                        </button>
                    </div>
                </div>
            `;
        }).join('');

        el.querySelectorAll('.btn-start-quiz').forEach(btn => {
            btn.addEventListener('click', () => launchQuizModal(Number(btn.dataset.quizId)));
        });
    }

    async function launchQuizModal(quizId) {
        if (state.quizTimerHandle) { clearInterval(state.quizTimerHandle); state.quizTimerHandle = null; }
        try {
            const res = await NIS.api(API, 'start_quiz', { method: 'POST', body: { quiz_id: quizId } });
            renderQuizRunner(res);
        } catch (err) {
            if (err.data?.locked && err.data?.last_attempt) {
                renderQuizReviewModal('Exam Locked (Already Submitted)', err.data.last_attempt, err.message);
            } else {
                NIS.toast(err.message, 'err');
            }
        }
    }

    function renderQuizRunner(data) {
        const qz = data.quiz;
        const answers = {};
        let secLeft = (qz.time_limit_min || 0) * 60;

        const html = `
            <div class="flex-between" style="margin-bottom:14px;">
                <span class="badge badge-warning bidi-auto" dir="auto">تنبيه: الامتحان متاح لمرة واحدة فقط ولا يُعاد إلا بإذن إدارة المنصة</span>
                ${secLeft > 0 ? `<span class="badge badge-danger mono-num" id="quiz-timer-badge">⏱ ${NIS.fmtTime(secLeft)}</span>` : ''}
            </div>
            <div id="quiz-q-list">
                ${data.questions.map((q, idx) => `
                    <div class="quiz-question-card" data-qid="${q.id}">
                        <div class="bidi-auto" dir="auto" style="font-weight:800;margin-bottom:8px;">
                            <span class="mono-num">${idx + 1}.</span> ${NIS.esc(q.question_text)}
                        </div>
                        ${q.question_image ? `<img src="${NIS.esc(q.question_image)}" alt="Question illustration" loading="lazy" decoding="async" style="max-height:240px;border-radius:10px;margin:8px 0;cursor:pointer;" class="quiz-q-img">` : ''}
                        ${q.options.map((opt, oi) => `
                            <label class="quiz-opt" data-qid="${q.id}" data-oi="${oi}">
                                <input type="radio" name="q_${q.id}" value="${oi}">
                                <span class="bidi-auto" dir="auto">${NIS.esc(opt)}</span>
                            </label>
                        `).join('')}
                    </div>
                `).join('')}
            </div>
            <button type="button" class="btn btn-primary btn-block" id="btn-submit-quiz-final">Submit Exam — تسليم الامتحان</button>
        `;

        const body = NIS.openModal(qz.title, html, true);
        body.querySelectorAll('.quiz-opt').forEach(lbl => {
            lbl.addEventListener('click', () => {
                const qid = lbl.dataset.qid;
                answers[qid] = Number(lbl.dataset.oi);
                body.querySelectorAll(`.quiz-opt[data-qid="${qid}"]`).forEach(x => x.classList.remove('selected'));
                lbl.classList.add('selected');
            });
        });

        const submitNow = async () => {
            if (state.quizTimerHandle) { clearInterval(state.quizTimerHandle); state.quizTimerHandle = null; }
            const btn = body.querySelector('#btn-submit-quiz-final');
            if (btn) btn.disabled = true;
            try {
                const sub = await NIS.api(API, 'submit_quiz', {
                    method: 'POST',
                    body: { run_token: data.run_token, answers },
                });
                NIS.toast('تم تسليم الامتحان وحفظ درجتك!', 'ok');
                renderQuizReviewModal(qz.title + ' — Result', sub.result, '');
                if (state.activeSubjectId) openSubject(state.activeSubjectId, state.activeLectureId);
            } catch (err) {
                NIS.toast(err.message, 'err');
                if (btn) btn.disabled = false;
            }
        };

        body.querySelector('#btn-submit-quiz-final').addEventListener('click', submitNow);

        if (secLeft > 0) {
            state.quizTimerHandle = setInterval(() => {
                secLeft--;
                const tb = document.getElementById('quiz-timer-badge');
                if (tb) tb.textContent = '⏱ ' + NIS.fmtTime(secLeft);
                if (secLeft <= 0) submitNow();
            }, 1000);
        }
    }

    function renderQuizReviewModal(title, res, lockMsg) {
        const reviewHtml = (res.show_answers && res.review && res.review.length)
            ? res.review.map((q, idx) => {
                const chosen = Number(res.answers?.[String(q.id)] ?? -1);
                return `
                    <div class="quiz-question-card">
                        <div class="bidi-auto" dir="auto" style="font-weight:800;margin-bottom:6px;">${idx + 1}. ${NIS.esc(q.question_text)}</div>
                        ${q.options.map((opt, oi) => {
                            let cls = 'quiz-opt';
                            if (oi === q.correct_index) cls += ' correct';
                            else if (oi === chosen && chosen !== q.correct_index) cls += ' wrong';
                            return `<div class="${cls}"><span class="bidi-auto" dir="auto">${NIS.esc(opt)}</span>${oi === q.correct_index ? ' ✓' : (oi === chosen ? ' ✕' : '')}</div>`;
                        }).join('')}
                        ${q.explanation ? `<div class="form-hint bidi-auto" dir="auto" style="margin-top:8px;">💡 ${NIS.esc(q.explanation)}</div>` : ''}
                    </div>
                `;
            }).join('')
            : '';

        NIS.openModal(title, `
            ${lockMsg ? `<div class="badge badge-danger bidi-auto" dir="auto" style="display:flex;padding:10px 14px;border-radius:10px;margin-bottom:14px;white-space:normal;">${NIS.esc(lockMsg)}</div>` : ''}
            <div class="card card-pad" style="text-align:center;margin-bottom:16px;background:var(--surface-2);">
                <div style="font-size:2rem;font-weight:800;" class="mono-num">${res.score} / ${res.total_questions} (${res.percent}%)</div>
                <div style="margin-top:8px;">
                    <span class="badge ${res.passed ? 'badge-success' : 'badge-danger'}">${res.passed ? 'PASSED — ناجح' : 'NEEDS REVIEW — راجع الدرس'}</span>
                </div>
            </div>
            ${reviewHtml}
        `, true);
    }

    // =========================================================================
    // 4) Q&A Comments (Profanity Filtered + Open Student Edit + CEO Delete Request)
    // =========================================================================
    function renderLectureComments() {
        const el = $('lec-tab-comments');
        const comments = state.lectureData.comments || [];
        const mode = state.lectureData.comments_mode;
        const muted = state.student.status === 'muted';

        let html = '';
        if (muted) {
            html += `<div class="badge badge-danger bidi-auto" dir="auto" style="display:flex;padding:12px;border-radius:10px;margin-bottom:14px;white-space:normal;">حسابك مكتوم حالياً من كتابة التعليقات بسبب مخالفات الألفاظ. تواصل مع الإدارة.</div>`;
        } else if (mode === 'disabled') {
            html += `<div class="empty-state bidi-auto" dir="auto" style="margin-bottom:14px;">التعليقات مغلقة مؤقتاً على هذه المحاضرة.</div>`;
        } else {
            html += `
                <form id="comment-post-form" style="margin-bottom:18px;">
                    <div class="form-group">
                        <label>
                            <span class="bidi-auto" dir="auto">اطرح سؤالك أو تعليقك حول المحاضرة</span>
                            <button type="button" class="btn btn-ghost btn-xs" id="btn-attach-ts">⏱ Attach Current Time</button>
                        </label>
                        <textarea id="comment-body-input" class="form-control bidi-auto" dir="auto" placeholder="اكتب سؤالك باحترام ووضوح... (يمنع استخدام أي ألفاظ غير لائقة)"></textarea>
                        <div class="flex-between">
                            <span class="form-hint" id="attached-ts-label"></span>
                            <button type="submit" class="btn btn-primary btn-sm">Post Question</button>
                        </div>
                    </div>
                </form>
            `;
        }

        if (!comments.length) {
            html += `<div class="empty-state bidi-auto" dir="auto">لا توجد تعليقات بعد. كن أول من يسأل!</div>`;
        } else {
            html += comments.map(c => {
                const roleBadge = c.author_role === 'ceo' ? '<span class="badge badge-danger">CEO</span>'
                    : (c.author_role === 'teacher' ? '<span class="badge badge-primary">Teacher</span>'
                    : (c.author_role === 'leader' ? '<span class="badge badge-accent">Leader</span>'
                    : `<span class="badge badge-muted mono-num">${NIS.esc(c.student_code || 'Student')}</span>`));
                return `
                    <div class="comment-card ${c.is_pinned == 1 ? 'pinned' : ''}" data-cid="${c.id}">
                        <div class="comment-head">
                            <div class="flex-gap">
                                <strong class="bidi-auto" dir="auto">${NIS.esc(c.author_name)}</strong>
                                ${roleBadge}
                                ${c.is_pinned == 1 ? '<span class="badge badge-accent">📌 Pinned</span>' : ''}
                                ${c.status === 'pending' ? '<span class="badge badge-warning">Pending Approval</span>' : ''}
                                ${c.is_edited == 1 ? '<span class="badge badge-muted">Edited</span>' : ''}
                                ${c.delete_requested == 1 ? '<span class="badge badge-warning">Deletion Pending Review</span>' : ''}
                            </div>
                            <div class="flex-gap">
                                ${c.video_timestamp_sec !== null ? `<button type="button" class="btn btn-ghost btn-xs mono-num btn-jump-ts" data-sec="${c.video_timestamp_sec}">▶ ${NIS.fmtTime(c.video_timestamp_sec)}</button>` : ''}
                                <span class="form-hint mono-num">${NIS.esc(c.created_at)}</span>
                            </div>
                        </div>
                        <div class="comment-body bidi-auto" dir="auto">${NIS.esc(c.body)}</div>
                        ${c.is_mine ? `
                            <div class="flex-gap" style="margin-top:10px;">
                                <button type="button" class="btn btn-outline btn-xs btn-edit-comment" data-cid="${c.id}">Edit</button>
                                ${c.delete_requested == 1
                                    ? `<span class="form-hint">Deletion requested</span>`
                                    : `<button type="button" class="btn btn-ghost btn-xs btn-req-del-comment" data-cid="${c.id}">Request Delete</button>`
                                }
                            </div>
                        ` : ''}
                        ${(c.replies && c.replies.length) ? `
                            <div class="comment-replies">
                                ${c.replies.map(r => `
                                    <div class="reply-bubble">
                                        <div class="flex-between" style="margin-bottom:4px;">
                                            <div class="flex-gap">
                                                <strong class="bidi-auto" dir="auto" style="font-size:0.85rem;">${NIS.esc(r.author_name)}</strong>
                                                <span class="badge ${r.author_role === 'ceo' ? 'badge-danger' : (r.author_role === 'teacher' ? 'badge-primary' : 'badge-accent')}">
                                                    ${r.author_role === 'ceo' ? 'CEO ✓' : (r.author_role === 'teacher' ? 'Teacher ✓' : 'Leader ✓')}
                                                </span>
                                            </div>
                                            <span class="form-hint mono-num">${NIS.esc(r.created_at)}</span>
                                        </div>
                                        <div class="comment-body bidi-auto" dir="auto" style="font-size:0.88rem;">${NIS.esc(r.body)}</div>
                                    </div>
                                `).join('')}
                            </div>
                        ` : ''}
                    </div>
                `;
            }).join('');
        }

        el.innerHTML = html;

        let attachedSec = '';
        const tsBtn = el.querySelector('#btn-attach-ts');
        if (tsBtn) {
            tsBtn.addEventListener('click', () => {
                attachedSec = NISPlayer.getCurrentTime();
                el.querySelector('#attached-ts-label').textContent = '⏱ Linked to video time: ' + NIS.fmtTime(attachedSec);
            });
        }

        const form = el.querySelector('#comment-post-form');
        if (form) {
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const txt = el.querySelector('#comment-body-input').value.trim();
                if (!txt) return;
                try {
                    const res = await NIS.api(API, 'post_comment', {
                        method: 'POST',
                        body: { lecture_id: state.activeLectureId, body: txt, video_timestamp_sec: attachedSec },
                    });
                    NIS.toast(res.message, 'ok');
                    await openLecture(state.activeLectureId);
                    setLectureTab('comments');
                } catch (err) {
                    if (err.data?.muted) state.student.status = 'muted';
                    NIS.toast(err.message, 'err');
                    if (err.data?.muted) renderLectureComments();
                }
            });
        }

        el.querySelectorAll('.btn-jump-ts').forEach(b => {
            b.addEventListener('click', () => NISPlayer.seekTo(Number(b.dataset.sec)));
        });

        el.querySelectorAll('.btn-edit-comment').forEach(b => {
            b.addEventListener('click', () => {
                const cid = Number(b.dataset.cid);
                const c = comments.find(x => x.id == cid);
                if (!c) return;
                const modal = NIS.openModal('Edit Your Comment', `
                    <form id="edit-comment-form">
                        <div class="form-group">
                            <label>Edit Comment — تعديل التعليق</label>
                            <textarea class="form-control bidi-auto" dir="auto" id="edit-com-text" required>${NIS.esc(c.body)}</textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-block">Save Changes</button>
                    </form>
                `);
                modal.querySelector('#edit-comment-form').addEventListener('submit', async (ev) => {
                    ev.preventDefault();
                    try {
                        const r = await NIS.api(API, 'edit_comment', {
                            method: 'POST',
                            body: { comment_id: cid, body: modal.querySelector('#edit-com-text').value.trim() },
                        });
                        NIS.closeModal();
                        NIS.toast(r.message, 'ok');
                        await openLecture(state.activeLectureId);
                        setLectureTab('comments');
                    } catch (err) {
                        NIS.toast(err.message, 'err');
                    }
                });
            });
        });

        el.querySelectorAll('.btn-req-del-comment').forEach(b => {
            b.addEventListener('click', () => {
                const cid = Number(b.dataset.cid);
                const modal = NIS.openModal('Request Comment Deletion', `
                    <form id="del-req-form">
                        <p class="form-hint bidi-auto" dir="auto" style="margin-top:0;">سيتم مراجعة طلب حذف التعليق من إدارة المنصة قبل الحذف.</p>
                        <div class="form-group">
                            <label>Reason (اختياري)</label>
                            <input type="text" class="form-control bidi-auto" dir="auto" id="del-req-reason" placeholder="سبب طلب الحذف...">
                        </div>
                        <button type="submit" class="btn btn-danger btn-block">Submit Delete Request</button>
                    </form>
                `);
                modal.querySelector('#del-req-form').addEventListener('submit', async (ev) => {
                    ev.preventDefault();
                    try {
                        const r = await NIS.api(API, 'request_delete_comment', {
                            method: 'POST',
                            body: { comment_id: cid, reason: modal.querySelector('#del-req-reason').value.trim() },
                        });
                        NIS.closeModal();
                        NIS.toast(r.message, 'ok');
                        await openLecture(state.activeLectureId);
                        setLectureTab('comments');
                    } catch (err) {
                        NIS.toast(err.message, 'err');
                    }
                });
            });
        });
    }

    // =========================================================================
    // 5) Student History
    // =========================================================================
    async function loadHistory(silent = false) {
        const el = $('view-history');
        if (!silent) el.innerHTML = '<div class="empty-state">Loading your history...</div>';
        try {
            const d = await NIS.api(API, 'my_history');
            el.innerHTML = `
                <div class="kpi-grid">
                    <div class="kpi-card"><small>Watched Lectures</small><strong class="mono-num">${d.watched.length}</strong></div>
                    <div class="kpi-card"><small>Quizzes Submitted</small><strong class="mono-num">${d.quiz_history.length}</strong></div>
                    <div class="kpi-card"><small>My Comments</small><strong class="mono-num">${d.comments.length}</strong></div>
                    <div class="kpi-card"><small>Account Status</small><strong>${NIS.esc(d.status.toUpperCase())}</strong><div class="kpi-sub">Strikes: ${d.strike_count}</div></div>
                </div>

                ${d.quiz_history.length ? `
                    <div class="bento-grid">
                        <div class="chart-card bento-span-7">
                            <div class="chart-head"><div><h4>Exam Performance Curve</h4><small>Latest quiz results (%)</small></div></div>
                            <div class="chart-canvas" id="st-hist-area"></div>
                        </div>
                        <div class="chart-card bento-span-5">
                            <div class="chart-head"><div><h4>Pass vs Fail Split</h4><small>All attempted exams</small></div></div>
                            <div class="chart-canvas" id="st-hist-donut"></div>
                        </div>
                    </div>
                ` : ''}

                <div class="card card-pad" style="margin-bottom:18px;">
                    <h3 style="margin:0 0 12px;">Exam &amp; Quiz Grades</h3>
                    ${d.quiz_history.length ? `
                        <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                            <thead><tr><th>Subject</th><th>Exam / Quiz</th><th>Score</th><th>Status</th><th>Date</th></tr></thead>
                            <tbody>${d.quiz_history.map(q => `
                                <tr>
                                    <td data-label="Subject"><span class="bidi-auto" dir="auto">${NIS.esc(q.subject_title)}</span></td>
                                    <td data-label="Exam / Quiz"><strong class="bidi-auto" dir="auto">${NIS.esc(q.quiz_title)}</strong></td>
                                    <td data-label="Score"><strong class="mono-num">${q.score}/${q.total_questions} (${q.percent}%)</strong></td>
                                    <td data-label="Status"><span class="badge ${q.passed == 1 ? 'badge-success' : 'badge-danger'}">${q.passed == 1 ? 'Passed' : 'Failed'}</span> ${q.retake_unlocked == 1 ? '<span class="badge badge-info">Retake Open</span>' : ''}</td>
                                    <td data-label="Date"><span class="mono-num">${NIS.esc(q.submitted_at)}</span></td>
                                </tr>
                            `).join('')}</tbody>
                        </table></div>
                    ` : '<div class="empty-state">No quizzes taken yet.</div>'}
                </div>

                <div class="card card-pad">
                    <h3 style="margin:0 0 12px;">My Comment History</h3>
                    ${d.comments.length ? `
                        <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                            <thead><tr><th>Lecture</th><th>Comment</th><th>Status</th><th>Replies</th><th>Date</th></tr></thead>
                            <tbody>${d.comments.map(c => `
                                <tr>
                                    <td data-label="Lecture"><span class="bidi-auto" dir="auto">${NIS.esc(c.subject_title)} — ${NIS.esc(c.lecture_title)}</span></td>
                                    <td data-label="Comment"><span class="bidi-auto" dir="auto">${NIS.esc(c.body)}</span></td>
                                    <td data-label="Status"><span class="badge badge-muted">${NIS.esc(c.status)}</span> ${c.is_edited == 1 ? '<span class="badge badge-info">Edited</span>' : ''} ${c.delete_requested == 1 ? '<span class="badge badge-warning">Del Req</span>' : ''}</td>
                                    <td data-label="Replies"><span class="mono-num">${c.reply_count}</span></td>
                                    <td data-label="Date"><span class="mono-num">${NIS.esc(c.created_at)}</span></td>
                                </tr>
                            `).join('')}</tbody>
                        </table></div>
                    ` : '<div class="empty-state">No comments posted yet.</div>'}
                </div>
            `;
            if (d.quiz_history.length && window.NISCharts) {
                const ordered = d.quiz_history.slice(0, 12).reverse().map(q => ({
                    label: String(q.quiz_title || '').slice(0, 14),
                    value: Number(q.percent || 0),
                    passed: q.passed == 1,
                }));
                const passedCnt = d.quiz_history.filter(q => q.passed == 1).length;
                const failedCnt = d.quiz_history.length - passedCnt;
                NISCharts.area('st-hist-area', { points: ordered, max: 100, unit: '%', color: 'var(--primary)' });
                NISCharts.donut('st-hist-donut', {
                    centerLabel: 'Quizzes',
                    centerValue: d.quiz_history.length,
                    segments: [
                        { label: 'Passed', value: passedCnt, color: 'var(--success)' },
                        { label: 'Needs Retake', value: failedCnt, color: 'var(--danger)' },
                    ],
                });
            }
        } catch (err) {
            el.innerHTML = `<div class="empty-state">${NIS.esc(err.message)}</div>`;
        }
    }

    // =========================================================================
    // 6) Student <-> Group Leaders & Permitted Teachers Chat (+ CEO Broadcasts)
    // =========================================================================
    async function loadLeaderChat(targetRole = '', targetId = 0, silent = false) {
        const el = $('view-leader-chat');
        if (!silent) el.innerHTML = '<div class="empty-state">Loading messages...</div>';
        try {
            const params = {};
            if (targetRole) params.target_role = targetRole;
            if (targetId) params.target_id = targetId;
            const d = await NIS.api(API, 'leader_chat_list', { params });
            state.activeChatRole = d.active_role || targetRole || '';
            state.activeChatTargetId = Number(d.active_target_id || targetId || 0);
            let html = '';

            if (d.broadcasts && d.broadcasts.length) {
                html += `
                    <div class="card card-pad" style="margin-bottom:16px;">
                        <h3 style="margin:0 0 10px;">📢 Platform Announcements (CEO)</h3>
                        ${d.broadcasts.map(b => `
                            <div style="padding:10px 14px;border-radius:10px;background:var(--accent-soft);margin-bottom:8px;">
                                <div class="bidi-auto" dir="auto" style="font-weight:700;">${NIS.esc(b.body)}</div>
                                <small class="mono-num" style="color:var(--text-muted);">${NIS.esc(b.created_at)}</small>
                            </div>
                        `).join('')}
                    </div>
                `;
            }

            const hasAny = (d.leaders && d.leaders.length) || (d.teachers && d.teachers.length);
            if (!hasAny) {
                html += `
                    <div class="card card-pad">
                        <div class="empty-state bidi-auto" dir="auto">
                            مجموعتك الحالية هي <strong>${NIS.esc(d.group_name)}</strong> ولا توجد قنوات تواصل مفتوحة مع القادة أو المدرسين حالياً.
                        </div>
                    </div>
                `;
                el.innerHTML = html;
                return;
            }

            html += `
                <div class="card card-pad">
                    <div style="margin-bottom:14px;">
                        <h3 style="margin:0 0 6px;">Direct Messages — Leaders &amp; Teachers</h3>
                        <span class="form-hint bidi-auto" dir="auto">${NIS.esc(d.group_name)}</span>
                        <div class="flex-gap" style="margin-top:10px;">
                            ${(d.leaders || []).map(l => `
                                <button type="button" class="btn ${(d.active_role === 'leader' && l.id == d.active_target_id) ? 'btn-primary' : 'btn-outline'} btn-sm btn-pick-target" data-role="leader" data-tid="${l.id}">
                                    ⭐ <span class="bidi-auto" dir="auto">${NIS.esc(l.full_name)}</span> (Leader)
                                </button>
                            `).join('')}
                            ${(d.teachers || []).map(t => `
                                <button type="button" class="btn ${(d.active_role === 'teacher' && t.id == d.active_target_id) ? 'btn-primary' : 'btn-outline'} btn-sm btn-pick-target" data-role="teacher" data-tid="${t.id}">
                                    👨‍🏫 <span class="bidi-auto" dir="auto">${NIS.esc(t.full_name)}</span> (Teacher)
                                </button>
                            `).join('')}
                        </div>
                    </div>
                    <div class="chat-box" id="st-leader-chat-box">
                        ${d.messages.length ? d.messages.map(m => `
                            <div class="chat-msg ${m.sender_role === 'student' ? 'mine' : ''}">
                                <div class="bidi-auto" dir="auto">${NIS.esc(m.body)}</div>
                                <small class="mono-num">${NIS.esc(m.sender_name)} • ${NIS.esc(m.created_at)}</small>
                            </div>
                        `).join('') : '<div class="empty-state">Start a conversation!</div>'}
                    </div>
                    <form id="st-leader-chat-form" class="flex-gap">
                        <input type="text" class="form-control bidi-auto" dir="auto" id="st-leader-msg-inp" style="flex:1;" placeholder="اكتب رسالتك هنا..." required>
                        <button type="submit" class="btn btn-primary">Send</button>
                    </form>
                </div>
            `;
            el.innerHTML = html;

            const box = el.querySelector('#st-leader-chat-box');
            if (box) box.scrollTop = box.scrollHeight;

            el.querySelectorAll('.btn-pick-target').forEach(b => {
                b.addEventListener('click', () => loadLeaderChat(b.dataset.role, Number(b.dataset.tid)));
            });
            el.querySelector('#st-leader-chat-form').addEventListener('submit', async (ev) => {
                ev.preventDefault();
                const inp = el.querySelector('#st-leader-msg-inp');
                const txt = inp.value.trim();
                if (!txt) return;
                try {
                    await NIS.api(API, 'leader_chat_send', {
                        method: 'POST',
                        body: { target_role: d.active_role, target_id: d.active_target_id, body: txt },
                    });
                    inp.value = '';
                    await loadLeaderChat(d.active_role, d.active_target_id);
                } catch (err) {
                    NIS.toast(err.message, 'err');
                }
            });
        } catch (err) {
            el.innerHTML = `<div class="empty-state">${NIS.esc(err.message)}</div>`;
        }
    }

    document.addEventListener('DOMContentLoaded', init);
})();
