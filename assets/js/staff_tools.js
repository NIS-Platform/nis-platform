/**
 * ============================================================================
 * منصة نظم المعلومات — Shared Permission-Aware Staff Tools (CEO / Teacher / Leader)
 * Provides Curriculum & Files Manager, Quiz/Question Builder, Grades & Retake
 * Unlocking, and Comments Q&A & Moderation across all 3 staff portals.
 * ============================================================================
 */
window.NISStaffTools = (() => {
    const esc = NIS.esc;

    // ------------------------------------------------------------------------
    // 1) Curriculum & Files Builder (Sections -> Lectures -> Attachments)
    // ------------------------------------------------------------------------
    async function renderCurriculumManager(container, { apiUrl, subjects, perms, isCeo = false, selectedSubjectId = 0 }) {
        if (!subjects || !subjects.length) {
            container.innerHTML = `<div class="empty-state bidi-auto" dir="auto">لا توجد مواد مخصصة لك حالياً.</div>`;
            return;
        }
        const subId = selectedSubjectId || subjects[0].id;
        container.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>Curriculum, Lectures &amp; Files</h2>
                    <p class="bidi-auto" dir="auto">إدارة السكاشن، المحاضرات (روابط يوتيوب Unlisted)، والصور وملفات TXT و PDF</p>
                </div>
                <div class="flex-gap">
                    <select id="st-curr-sub-sel" class="form-control bidi-auto" dir="auto" style="width:auto;min-width:220px;">
                        ${subjects.map(s => `<option value="${s.id}" ${s.id == subId ? 'selected' : ''}>${esc(s.title)} ${s.is_published == 1 ? '(Open)' : '(Draft)'}</option>`).join('')}
                    </select>
                    ${perms.can_manage_content ? `<button type="button" class="btn btn-primary btn-sm" id="st-add-section-btn">+ Add Section</button>` : ''}
                </div>
            </div>
            <div id="st-curr-tree"><div class="empty-state">Loading curriculum...</div></div>
        `;

        container.querySelector('#st-curr-sub-sel').addEventListener('change', (e) => {
            renderCurriculumManager(container, { apiUrl, subjects, perms, isCeo, selectedSubjectId: Number(e.target.value) });
        });

        const data = await NIS.api(apiUrl, 'curriculum', { params: { subject_id: subId } });
        const tree = container.querySelector('#st-curr-tree');

        const addSecBtn = container.querySelector('#st-add-section-btn');
        if (addSecBtn) {
            addSecBtn.addEventListener('click', () => openSectionModal(apiUrl, subId, null, () => {
                renderCurriculumManager(container, { apiUrl, subjects, perms, isCeo, selectedSubjectId: subId });
            }));
        }

        if (!data.sections.length) {
            tree.innerHTML = `<div class="empty-state bidi-auto" dir="auto">لا توجد سكاشن داخل هذه المادة بعد. أضف أول سكشن الآن!</div>`;
            return;
        }

        tree.innerHTML = data.sections.map((sec, idx) => `
            <div class="builder-section">
                <div class="builder-sec-head">
                    <div>
                        <strong class="bidi-auto" dir="auto">${idx + 1}. ${esc(sec.title)}</strong>
                        <span class="badge badge-muted mono-num" style="margin-left:8px;">${sec.lectures.length} Lectures</span>
                        ${sec.is_published == 0 ? '<span class="badge badge-warning">Hidden</span>' : ''}
                    </div>
                    <div class="flex-gap">
                        ${perms.can_manage_content ? `<button type="button" class="btn btn-primary btn-xs btn-add-lec" data-sec="${sec.id}">+ Lecture</button>` : ''}
                        ${perms.can_manage_content ? `<button type="button" class="btn btn-outline btn-xs btn-edit-sec" data-sec="${sec.id}">Edit</button>` : ''}
                        ${isCeo ? `<button type="button" class="btn btn-danger btn-xs btn-del-sec" data-sec="${sec.id}">Delete</button>` : ''}
                    </div>
                </div>
                <div>
                    ${sec.lectures.length ? sec.lectures.map((lec, lIdx) => `
                        <div class="builder-lec-item">
                            <div class="builder-lec-info">
                                <div class="builder-lec-title-row">
                                    <span class="badge badge-primary mono-num">#${lIdx + 1}</span>
                                    <strong class="bidi-auto" dir="auto">${esc(lec.title)}</strong>
                                </div>
                                <div class="builder-lec-meta">
                                    <span class="badge badge-muted mono-num">⏱ ${esc(lec.duration_label || '15:00')}</span>
                                    ${lec.free_access == 1 ? '<span class="badge badge-success">Free Unlock</span>' : ''}
                                    ${lec.youtube_video_id ? `<span class="badge badge-info mono-num">YT: ${esc(lec.youtube_video_id)}</span>` : '<span class="badge badge-warning">No Video</span>'}
                                </div>
                                ${lec.attachments && lec.attachments.length ? `
                                    <div class="flex-gap" style="margin-top:8px;">
                                        ${lec.attachments.map(a => `
                                            <span class="badge badge-muted">
                                                ${a.file_kind === 'photo' ? '🖼' : (a.file_kind === 'txt' ? '📄' : '📕')}
                                                <span class="bidi-auto" dir="auto">${esc(a.title)}</span>
                                                <a href="download.php?id=${a.id}&inline=1" target="_blank" rel="noopener noreferrer" style="color:var(--primary);margin-left:4px;">View</a>
                                                ${perms.can_upload_files ? `<button type="button" class="btn-del-att" data-att="${a.id}" style="border:0;background:none;color:var(--danger);cursor:pointer;font-weight:800;padding:0 2px;">×</button>` : ''}
                                            </span>
                                        `).join('')}
                                    </div>
                                ` : ''}
                            </div>
                            <div class="builder-lec-actions">
                                ${perms.can_upload_files ? `<button type="button" class="btn btn-accent btn-xs btn-up-att" data-lec="${lec.id}">📎 Upload Photo/TXT/PDF</button>` : ''}
                                ${perms.can_manage_content ? `<button type="button" class="btn btn-outline btn-xs btn-edit-lec" data-lec="${lec.id}" data-sec="${sec.id}">Edit</button>` : ''}
                                ${isCeo ? `<button type="button" class="btn btn-danger btn-xs btn-del-lec" data-lec="${lec.id}">Delete</button>` : ''}
                            </div>
                        </div>
                    `).join('') : `<div style="padding:14px 16px;color:var(--text-muted);font-size:0.84rem;">No lectures in this section yet.</div>`}
                </div>
            </div>
        `).join('');

        const reload = () => renderCurriculumManager(container, { apiUrl, subjects, perms, isCeo, selectedSubjectId: subId });

        tree.querySelectorAll('.btn-edit-sec').forEach(b => {
            b.addEventListener('click', () => {
                const sec = data.sections.find(s => s.id == b.dataset.sec);
                openSectionModal(apiUrl, subId, sec, reload);
            });
        });
        tree.querySelectorAll('.btn-del-sec').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('حذف هذا السكشن وكل محاضراته وملفاته؟')) return;
                await NIS.api(apiUrl, 'delete_section', { method: 'POST', body: { id: Number(b.dataset.sec) } });
                NIS.toast('تم حذف السكشن.', 'ok');
                reload();
            });
        });
        tree.querySelectorAll('.btn-add-lec').forEach(b => {
            b.addEventListener('click', () => openLectureModal(apiUrl, Number(b.dataset.sec), null, reload));
        });
        tree.querySelectorAll('.btn-edit-lec').forEach(b => {
            b.addEventListener('click', () => {
                const sec = data.sections.find(s => s.id == b.dataset.sec);
                const lec = sec?.lectures.find(l => l.id == b.dataset.lec);
                openLectureModal(apiUrl, Number(b.dataset.sec), lec, reload);
            });
        });
        tree.querySelectorAll('.btn-del-lec').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('حذف هذه المحاضرة وملفاتها؟')) return;
                await NIS.api(apiUrl, 'delete_lecture', { method: 'POST', body: { id: Number(b.dataset.lec) } });
                NIS.toast('تم حذف المحاضرة.', 'ok');
                reload();
            });
        });
        tree.querySelectorAll('.btn-up-att').forEach(b => {
            b.addEventListener('click', () => openUploadModal(apiUrl, Number(b.dataset.lec), reload));
        });
        tree.querySelectorAll('.btn-del-att').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('حذف هذا الملف المرفق؟')) return;
                await NIS.api(apiUrl, 'delete_attachment', { method: 'POST', body: { id: Number(b.dataset.att) } });
                NIS.toast('تم حذف الملف.', 'ok');
                reload();
            });
        });
    }

    function openSectionModal(apiUrl, subjectId, sec, onDone) {
        const modal = NIS.openModal(sec ? 'Edit Section' : 'New Section', `
            <form id="sec-modal-form">
                <div class="form-group">
                    <label>Section Title (عنوان السكشن)</label>
                    <input type="text" class="form-control bidi-auto" dir="auto" id="sec-title" value="${esc(sec?.title || '')}" required>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea class="form-control bidi-auto" dir="auto" id="sec-desc">${esc(sec?.description || '')}</textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Sort Order</label>
                        <input type="number" class="form-control mono-num" id="sec-order" value="${sec?.sort_order || 1}" min="1">
                    </div>
                    <div class="form-group">
                        <label>Visibility</label>
                        <select class="form-control" id="sec-pub">
                            <option value="1" ${(!sec || sec.is_published == 1) ? 'selected' : ''}>Published</option>
                            <option value="0" ${(sec && sec.is_published == 0) ? 'selected' : ''}>Hidden</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Save Section</button>
            </form>
        `);
        modal.querySelector('#sec-modal-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                await NIS.api(apiUrl, 'save_section', {
                    method: 'POST',
                    body: {
                        id: sec?.id || 0,
                        subject_id: subjectId,
                        title: modal.querySelector('#sec-title').value.trim(),
                        description: modal.querySelector('#sec-desc').value.trim(),
                        sort_order: Number(modal.querySelector('#sec-order').value) || 1,
                        is_published: modal.querySelector('#sec-pub').value === '1',
                    },
                });
                NIS.closeModal();
                NIS.toast('تم حفظ السكشن بنجاح.', 'ok');
                onDone();
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    let ytProbeApiReady = false;
    let ytProbeWaiters = [];

    function extractYtId(raw) {
        const s = String(raw || '').trim();
        if (!s) return '';
        if (/^[A-Za-z0-9_-]{11}$/.test(s)) return s;
        const pats = [
            /(?:youtube\.com\/watch\?[^#]*v=)([A-Za-z0-9_-]{11})/i,
            /(?:youtu\.be\/)([A-Za-z0-9_-]{11})/i,
            /(?:youtube(?:-nocookie)?\.com\/embed\/)([A-Za-z0-9_-]{11})/i,
            /(?:youtube\.com\/shorts\/)([A-Za-z0-9_-]{11})/i,
            /(?:youtube\.com\/live\/)([A-Za-z0-9_-]{11})/i,
        ];
        for (const p of pats) {
            const m = s.match(p);
            if (m) return m[1];
        }
        return '';
    }

    function ensureYtProbeApi() {
        return new Promise((resolve) => {
            if (ytProbeApiReady || (window.YT && window.YT.Player)) {
                ytProbeApiReady = true;
                resolve();
                return;
            }
            ytProbeWaiters.push(resolve);
            if (!document.getElementById('nis-yt-iframe-api')) {
                const prev = window.onYouTubeIframeAPIReady;
                window.onYouTubeIframeAPIReady = () => {
                    ytProbeApiReady = true;
                    if (typeof prev === 'function') prev();
                    ytProbeWaiters.forEach(fn => fn());
                    ytProbeWaiters = [];
                };
                const tag = document.createElement('script');
                tag.id = 'nis-yt-iframe-api';
                tag.src = 'https://www.youtube.com/iframe_api';
                tag.async = true;
                document.head.appendChild(tag);
            }
        });
    }

    function probeYoutubeDuration(videoId) {
        return new Promise(async (resolve) => {
            if (!/^[A-Za-z0-9_-]{11}$/.test(videoId)) return resolve('');
            await ensureYtProbeApi();
            const hostWrap = document.createElement('div');
            hostWrap.style.cssText = 'position:fixed;left:-9999px;top:-9999px;width:2px;height:2px;opacity:0;pointer-events:none;overflow:hidden;';
            const innerId = 'nis-yt-probe-' + Date.now() + '-' + Math.floor(Math.random() * 9999);
            const inner = document.createElement('div');
            inner.id = innerId;
            hostWrap.appendChild(inner);
            document.body.appendChild(hostWrap);

            let settled = false;
            let player = null;
            const done = (label) => {
                if (settled) return;
                settled = true;
                try { player?.destroy?.(); } catch {}
                try { hostWrap.remove(); } catch {}
                resolve(label);
            };
            const timer = setTimeout(() => done(''), 5000);
            try {
                player = new window.YT.Player(innerId, {
                    host: 'https://www.youtube-nocookie.com',
                    videoId,
                    playerVars: { controls: 0, playsinline: 1, mute: 1 },
                    events: {
                        onReady: (ev) => {
                            const sec = Math.round(Number(ev.target.getDuration?.() || 0));
                            clearTimeout(timer);
                            done(sec > 0 ? NIS.fmtTime(sec) : '');
                        },
                        onError: () => {
                            clearTimeout(timer);
                            done('');
                        },
                    },
                });
            } catch {
                clearTimeout(timer);
                done('');
            }
        });
    }

    function openLectureModal(apiUrl, sectionId, lec, onDone) {
        const initDur = (lec?.duration_label && lec.duration_label !== '--:--') ? lec.duration_label : '';
        const modal = NIS.openModal(lec ? 'Edit Lecture' : 'New Lecture', `
            <form id="lec-modal-form">
                <div class="form-group">
                    <label>Lecture Title (عنوان المحاضرة)</label>
                    <input type="text" class="form-control bidi-auto" dir="auto" id="lec-f-title" value="${esc(lec?.title || '')}" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>YouTube Unlisted URL or Video ID</label>
                        <input type="text" class="form-control mono-num" id="lec-f-yt" value="${esc(lec?.youtube_video_id || '')}" placeholder="https://youtu.be/... or 11-char ID">
                    </div>
                    <div class="form-group">
                        <label>Duration <span class="badge badge-info" id="lec-dur-status">Auto-Detect</span></label>
                        <input type="text" class="form-control mono-num" id="lec-f-dur" value="${esc(initDur)}" placeholder="تلقائي من يوتيوب (Auto)">
                    </div>
                </div>
                <div class="form-group">
                    <label>Short Description</label>
                    <input type="text" class="form-control bidi-auto" dir="auto" id="lec-f-desc" value="${esc(lec?.description || '')}">
                </div>
                <div class="form-group">
                    <label>Lecture Notes / Summary</label>
                    <textarea class="form-control bidi-auto" dir="auto" id="lec-f-notes">${esc(lec?.notes_text || '')}</textarea>
                </div>
                <div class="form-row-3">
                    <div class="form-group">
                        <label>Sort Order</label>
                        <input type="number" class="form-control mono-num" id="lec-f-order" value="${lec?.sort_order || 1}" min="1">
                    </div>
                    <div class="form-group">
                        <label>Unlock Override</label>
                        <select class="form-control" id="lec-f-free">
                            <option value="0" ${(!lec || lec.free_access == 0) ? 'selected' : ''}>Follow Sequential Gate</option>
                            <option value="1" ${(lec && lec.free_access == 1) ? 'selected' : ''}>Always Unlocked</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Comments Mode</label>
                        <select class="form-control" id="lec-f-cmode">
                            <option value="default" ${(!lec || lec.comments_mode === 'default') ? 'selected' : ''}>Platform Default</option>
                            <option value="instant" ${lec?.comments_mode === 'instant' ? 'selected' : ''}>Instant (Filtered)</option>
                            <option value="approval" ${lec?.comments_mode === 'approval' ? 'selected' : ''}>Require Approval</option>
                            <option value="disabled" ${lec?.comments_mode === 'disabled' ? 'selected' : ''}>Disabled</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block" id="lec-save-btn">Save Lecture</button>
            </form>
        `, true);

        const ytInp = modal.querySelector('#lec-f-yt');
        const durInp = modal.querySelector('#lec-f-dur');
        const durStatus = modal.querySelector('#lec-dur-status');
        let lastProbedId = lec?.youtube_video_id || '';
        let probePromise = null;

        async function runAutoDetect(force = false) {
            const vid = extractYtId(ytInp.value);
            if (!vid) return '';
            if (!force && vid === lastProbedId && durInp.value.trim()) return durInp.value.trim();
            lastProbedId = vid;
            durStatus.textContent = 'Detecting...';
            probePromise = probeYoutubeDuration(vid);
            const detected = await probePromise;
            if (detected) {
                durInp.value = detected;
                durStatus.textContent = '✓ Auto: ' + detected;
            } else {
                durStatus.textContent = 'Auto on Save';
            }
            return detected;
        }

        ytInp.addEventListener('input', () => {
            const vid = extractYtId(ytInp.value);
            if (vid && vid !== lastProbedId) runAutoDetect(true);
        });
        ytInp.addEventListener('change', () => runAutoDetect(false));

        modal.querySelector('#lec-modal-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const saveBtn = modal.querySelector('#lec-save-btn');
            saveBtn.disabled = true;
            try {
                // If duration is blank and a YouTube ID was pasted, auto-detect before saving!
                if (!durInp.value.trim() && extractYtId(ytInp.value)) {
                    saveBtn.textContent = 'Detecting video length...';
                    if (probePromise) await probePromise;
                    if (!durInp.value.trim()) await runAutoDetect(true);
                }
                await NIS.api(apiUrl, 'save_lecture', {
                    method: 'POST',
                    body: {
                        id: lec?.id || 0,
                        section_id: sectionId,
                        title: modal.querySelector('#lec-f-title').value.trim(),
                        youtube_url: ytInp.value.trim(),
                        duration_label: durInp.value.trim(),
                        description: modal.querySelector('#lec-f-desc').value.trim(),
                        notes_text: modal.querySelector('#lec-f-notes').value,
                        sort_order: Number(modal.querySelector('#lec-f-order').value) || 1,
                        free_access: modal.querySelector('#lec-f-free').value === '1',
                        comments_mode: modal.querySelector('#lec-f-cmode').value,
                        is_published: 1,
                    },
                });
                NIS.closeModal();
                NIS.toast('تم حفظ المحاضرة بنجاح.', 'ok');
                onDone();
            } catch (err) {
                NIS.toast(err.message, 'err');
            } finally {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save Lecture';
            }
        });
    }

    function openUploadModal(apiUrl, lectureId, onDone) {
        const modal = NIS.openModal('Upload Lecture Photo / TXT / PDF', `
            <form id="att-up-form">
                <div class="form-group">
                    <label>Display Title (عنوان الملف أو الصورة)</label>
                    <input type="text" class="form-control bidi-auto" dir="auto" id="att-title" placeholder="مثال: ملخص المحاضرة أو رسم توضيحي...">
                </div>
                <div class="form-group">
                    <label>Choose File (JPG, PNG, WEBP, TXT, PDF — Max 6MB)</label>
                    <input type="file" class="form-control" id="att-file" accept=".jpg,.jpeg,.png,.webp,.gif,.txt,.pdf" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Upload File</button>
            </form>
        `);
        modal.querySelector('#att-up-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData();
            fd.append('lecture_id', String(lectureId));
            fd.append('title', modal.querySelector('#att-title').value.trim());
            fd.append('file', modal.querySelector('#att-file').files[0]);
            try {
                await NIS.api(apiUrl, 'upload_attachment', { formData: fd });
                NIS.closeModal();
                NIS.toast('تم رفع الملف بنجاح!', 'ok');
                onDone();
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    // ------------------------------------------------------------------------
    // 2) Quizzes & Questions Manager + Retake Unlocks
    // ------------------------------------------------------------------------
    async function renderQuizzesManager(container, { apiUrl, subjects, perms }) {
        container.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>Quizzes, Exams &amp; Retake Control</h2>
                    <p class="bidi-auto" dir="auto">إدارة الاختبارات والأسئلة (تعديل فوري مسجل بالـ Log) ومتابعة قفل المرة الواحدة وفتح الإعادة</p>
                </div>
                <div class="flex-gap">
                    ${perms.can_view_grades ? `<button type="button" class="btn btn-outline btn-sm" id="st-qz-grades-btn">📊 Grades &amp; Retake Unlocks</button>` : ''}
                    ${perms.can_edit_quizzes ? `<button type="button" class="btn btn-primary btn-sm" id="st-qz-add-btn">+ New Quiz / Exam</button>` : ''}
                </div>
            </div>
            <div id="st-qz-body"><div class="empty-state">Loading quizzes...</div></div>
        `;

        const loadList = async () => {
            const res = await NIS.api(apiUrl, 'quizzes');
            const list = res.quizzes || [];
            const body = container.querySelector('#st-qz-body');
            if (!list.length) {
                body.innerHTML = `<div class="empty-state">No quizzes created yet.</div>`;
                return;
            }
            body.innerHTML = `
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>Quiz Title</th><th>Subject / Placement</th><th>Questions</th><th>Pass % / Timer</th><th>Attempts</th><th>Actions</th></tr></thead>
                    <tbody>${list.map(q => `
                        <tr>
                            <td data-label="Quiz Title"><strong class="bidi-auto" dir="auto">${esc(q.title)}</strong></td>
                            <td data-label="Subject / Placement">
                                <span class="bidi-auto" dir="auto">${esc(q.subject_title)}</span>
                                ${q.lecture_title ? `<div class="form-hint"><span class="bidi-auto" dir="auto">Lecture: ${esc(q.lecture_title)}</span></div>` : '<div class="form-hint">Subject/Section Exam</div>'}
                            </td>
                            <td data-label="Questions" class="mono-num"><strong>${q.question_count}</strong></td>
                            <td data-label="Pass % / Timer" class="mono-num">${q.pass_percent}% • ${q.time_limit_min > 0 ? q.time_limit_min + 'm' : 'No timer'}</td>
                            <td data-label="Attempts" class="mono-num">${q.attempts_count}</td>
                            <td data-label="Actions">
                                <div class="flex-gap">
                                    ${perms.can_edit_quizzes ? `<button type="button" class="btn btn-primary btn-xs btn-open-qs" data-qid="${q.id}">Questions</button>` : ''}
                                    ${perms.can_view_grades ? `<button type="button" class="btn btn-ghost btn-xs btn-qz-gr" data-qid="${q.id}">Grades</button>` : ''}
                                    ${perms.can_edit_quizzes ? `<button type="button" class="btn btn-outline btn-xs btn-edit-qz" data-qid="${q.id}">Edit</button>` : ''}
                                    ${perms.can_edit_quizzes ? `<button type="button" class="btn btn-danger btn-xs btn-del-qz" data-qid="${q.id}">Delete</button>` : ''}
                                </div>
                            </td>
                        </tr>
                    `).join('')}</tbody>
                </table></div>
            `;

            body.querySelectorAll('.btn-open-qs').forEach(b => b.addEventListener('click', () => openQuizQuestionsModal(apiUrl, Number(b.dataset.qid), perms, loadList)));
            body.querySelectorAll('.btn-qz-gr').forEach(b => b.addEventListener('click', () => renderGradesView(body, apiUrl, perms, Number(b.dataset.qid), loadList)));
            body.querySelectorAll('.btn-edit-qz').forEach(b => b.addEventListener('click', () => {
                const q = list.find(x => x.id == b.dataset.qid);
                openQuizFormModal(apiUrl, subjects, q, loadList);
            }));
            body.querySelectorAll('.btn-del-qz').forEach(b => b.addEventListener('click', async () => {
                if (!confirm('حذف هذا الاختبار بالكامل؟')) return;
                await NIS.api(apiUrl, 'delete_quiz', { method: 'POST', body: { id: Number(b.dataset.qid) } });
                NIS.toast('تم حذف الاختبار.', 'ok');
                loadList();
            }));
        };

        container.querySelector('#st-qz-add-btn')?.addEventListener('click', () => openQuizFormModal(apiUrl, subjects, null, loadList));
        container.querySelector('#st-qz-grades-btn')?.addEventListener('click', () => renderGradesView(container.querySelector('#st-qz-body'), apiUrl, perms, 0, loadList));

        await loadList();
    }

    async function openQuizFormModal(apiUrl, subjects, quiz, onDone) {
        const subId = quiz?.subject_id || subjects[0]?.id || 0;
        const modal = NIS.openModal(quiz ? 'Edit Quiz / Exam' : 'Create New Quiz / Exam', `
            <form id="qz-form">
                <div class="form-group">
                    <label>Quiz Title</label>
                    <input type="text" class="form-control bidi-auto" dir="auto" id="qzf-title" value="${esc(quiz?.title || '')}" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Subject</label>
                        <select class="form-control bidi-auto" dir="auto" id="qzf-sub">
                            ${subjects.map(s => `<option value="${s.id}" ${s.id == subId ? 'selected' : ''}>${esc(s.title)}</option>`).join('')}
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Attach to Lecture (Optional)</label>
                        <select class="form-control bidi-auto" dir="auto" id="qzf-lec"><option value="">-- Full Subject Exam --</option></select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea class="form-control bidi-auto" dir="auto" id="qzf-desc">${esc(quiz?.description || '')}</textarea>
                </div>
                <div class="form-row-3">
                    <div class="form-group">
                        <label>Pass %</label>
                        <input type="number" class="form-control mono-num" id="qzf-pass" value="${quiz?.pass_percent ?? 50}" min="0" max="100">
                    </div>
                    <div class="form-group">
                        <label>Timer (min, 0=none)</label>
                        <input type="number" class="form-control mono-num" id="qzf-time" value="${quiz?.time_limit_min ?? 0}" min="0" max="300">
                    </div>
                    <div class="form-group">
                        <label>Show Answers After?</label>
                        <select class="form-control" id="qzf-show">
                            <option value="1" ${(!quiz || quiz.show_answers == 1) ? 'selected' : ''}>Yes</option>
                            <option value="0" ${(quiz && quiz.show_answers == 0) ? 'selected' : ''}>No</option>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Save Quiz</button>
            </form>
        `, true);

        const loadLectures = async (sid) => {
            const sel = modal.querySelector('#qzf-lec');
            try {
                const c = await NIS.api(apiUrl, 'curriculum', { params: { subject_id: sid } });
                let opts = '<option value="">-- Full Subject Exam --</option>';
                c.sections.forEach(sec => {
                    sec.lectures.forEach(l => {
                        opts += `<option value="${l.id}" ${quiz?.lecture_id == l.id ? 'selected' : ''}>${esc(sec.title)} → ${esc(l.title)}</option>`;
                    });
                });
                sel.innerHTML = opts;
            } catch {}
        };
        if (subId) loadLectures(subId);
        modal.querySelector('#qzf-sub').addEventListener('change', (e) => loadLectures(Number(e.target.value)));

        modal.querySelector('#qz-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                await NIS.api(apiUrl, 'save_quiz', {
                    method: 'POST',
                    body: {
                        id: quiz?.id || 0,
                        subject_id: Number(modal.querySelector('#qzf-sub').value),
                        lecture_id: modal.querySelector('#qzf-lec').value ? Number(modal.querySelector('#qzf-lec').value) : null,
                        title: modal.querySelector('#qzf-title').value.trim(),
                        description: modal.querySelector('#qzf-desc').value.trim(),
                        pass_percent: Number(modal.querySelector('#qzf-pass').value) || 50,
                        time_limit_min: Number(modal.querySelector('#qzf-time').value) || 0,
                        show_answers: modal.querySelector('#qzf-show').value === '1',
                        is_published: 1,
                    },
                });
                NIS.closeModal();
                NIS.toast('تم حفظ الاختبار بنجاح.', 'ok');
                onDone();
            } catch (err) { NIS.toast(err.message, 'err'); }
        });
    }

    async function openQuizQuestionsModal(apiUrl, quizId, perms, onCloseReload) {
        const d = await NIS.api(apiUrl, 'quiz_detail', { params: { quiz_id: quizId } });
        const body = NIS.openModal(`Questions — ${d.quiz.title}`, `
            <div id="qm-list"></div>
            ${perms.can_edit_quizzes ? `
                <hr style="border:0;border-top:1px solid var(--border);margin:16px 0;">
                <h4 style="margin:0 0 10px;" id="qm-form-heading">Add New Question</h4>
                <form id="qm-q-form">
                    <input type="hidden" id="qmq-id" value="0">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Type</label>
                            <select class="form-control" id="qmq-type">
                                <option value="mcq">Multiple Choice (4 Options)</option>
                                <option value="tf">True / False (صح / خطأ)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Question Image (Optional)</label>
                            <input type="file" class="form-control" id="qmq-img" accept=".jpg,.jpeg,.png,.webp,.gif">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Question Text</label>
                        <textarea class="form-control bidi-auto" dir="auto" id="qmq-text" required></textarea>
                    </div>
                    <div id="qmq-opts-wrap" class="form-row">
                        <div class="form-group"><label>Option 1 (Index 0)</label><input type="text" class="form-control bidi-auto" dir="auto" id="qmq-o0"></div>
                        <div class="form-group"><label>Option 2 (Index 1)</label><input type="text" class="form-control bidi-auto" dir="auto" id="qmq-o1"></div>
                        <div class="form-group"><label>Option 3 (Index 2)</label><input type="text" class="form-control bidi-auto" dir="auto" id="qmq-o2"></div>
                        <div class="form-group"><label>Option 4 (Index 3)</label><input type="text" class="form-control bidi-auto" dir="auto" id="qmq-o3"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Correct Option</label>
                            <select class="form-control" id="qmq-cor">
                                <option value="0">Option 1 (أو صح)</option>
                                <option value="1">Option 2 (أو خطأ)</option>
                                <option value="2">Option 3</option>
                                <option value="3">Option 4</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Explanation (الشرح بعد التسليم)</label>
                            <input type="text" class="form-control bidi-auto" dir="auto" id="qmq-exp">
                        </div>
                    </div>
                    <div class="flex-gap">
                        <button type="submit" class="btn btn-primary btn-sm">Save Question</button>
                        <button type="button" class="btn btn-ghost btn-sm" id="qmq-reset">Reset Form</button>
                    </div>
                </form>
            ` : ''}
        `, true);

        const listEl = body.querySelector('#qm-list');
        if (!d.questions.length) {
            listEl.innerHTML = '<div class="empty-state">No questions yet. Add your first question below!</div>';
        } else {
            listEl.innerHTML = d.questions.map((q, idx) => `
                <div class="quiz-question-card">
                    <div class="flex-between">
                        <strong class="bidi-auto" dir="auto">${idx + 1}. ${esc(q.question_text)}</strong>
                        ${perms.can_edit_quizzes ? `
                            <div class="flex-gap">
                                <button type="button" class="btn btn-outline btn-xs btn-ed-q" data-qid="${q.id}">Edit</button>
                                <button type="button" class="btn btn-danger btn-xs btn-dl-q" data-qid="${q.id}">Delete</button>
                            </div>
                        ` : ''}
                    </div>
                    ${q.question_image ? `<img src="download.php?qimg=${encodeURIComponent(q.question_image)}" style="max-height:140px;border-radius:8px;margin-top:8px;">` : ''}
                    <div class="flex-gap" style="margin-top:8px;">
                        ${q.options.map((o, oi) => `<span class="badge ${oi === Number(q.correct_index) ? 'badge-success' : 'badge-muted'} bidi-auto" dir="auto">${oi === Number(q.correct_index) ? '✓ ' : ''}${esc(o)}</span>`).join('')}
                    </div>
                </div>
            `).join('');
        }

        if (perms.can_edit_quizzes) {
            const typeSel = body.querySelector('#qmq-type');
            const optsWrap = body.querySelector('#qmq-opts-wrap');
            const toggleOpts = () => optsWrap.classList.toggle('hidden', typeSel.value === 'tf');
            typeSel.addEventListener('change', toggleOpts);

            body.querySelectorAll('.btn-ed-q').forEach(b => {
                b.addEventListener('click', () => {
                    const q = d.questions.find(x => x.id == b.dataset.qid);
                    if (!q) return;
                    body.querySelector('#qm-form-heading').textContent = 'Editing Question #' + q.id;
                    body.querySelector('#qmq-id').value = q.id;
                    typeSel.value = q.question_type;
                    toggleOpts();
                    body.querySelector('#qmq-text').value = q.question_text;
                    [0,1,2,3].forEach(i => { body.querySelector('#qmq-o' + i).value = q.options[i] || ''; });
                    body.querySelector('#qmq-cor').value = String(q.correct_index);
                    body.querySelector('#qmq-exp').value = q.explanation || '';
                });
            });

            body.querySelectorAll('.btn-dl-q').forEach(b => {
                b.addEventListener('click', async () => {
                    if (!confirm('حذف هذا السؤال؟')) return;
                    await NIS.api(apiUrl, 'delete_question', { method: 'POST', body: { id: Number(b.dataset.qid) } });
                    NIS.toast('تم حذف السؤال.', 'ok');
                    openQuizQuestionsModal(apiUrl, quizId, perms, onCloseReload);
                    onCloseReload();
                });
            });

            body.querySelector('#qmq-reset').addEventListener('click', () => {
                body.querySelector('#qm-form-heading').textContent = 'Add New Question';
                body.querySelector('#qmq-id').value = '0';
                body.querySelector('#qm-q-form').reset();
                toggleOpts();
            });

            body.querySelector('#qm-q-form').addEventListener('submit', async (e) => {
                e.preventDefault();
                const fd = new FormData();
                fd.append('id', body.querySelector('#qmq-id').value);
                fd.append('quiz_id', String(quizId));
                fd.append('question_type', typeSel.value);
                fd.append('question_text', body.querySelector('#qmq-text').value.trim());
                fd.append('correct_index', body.querySelector('#qmq-cor').value);
                fd.append('explanation', body.querySelector('#qmq-exp').value.trim());
                const opts = [0,1,2,3].map(i => body.querySelector('#qmq-o' + i).value.trim()).filter(Boolean);
                fd.append('options', JSON.stringify(opts));
                const imgF = body.querySelector('#qmq-img').files[0];
                if (imgF) fd.append('question_image_file', imgF);
                try {
                    await NIS.api(apiUrl, 'save_question', { formData: fd });
                    NIS.toast('تم حفظ السؤال ونشره بنجاح.', 'ok');
                    openQuizQuestionsModal(apiUrl, quizId, perms, onCloseReload);
                    onCloseReload();
                } catch (err) { NIS.toast(err.message, 'err'); }
            });
        }
    }

    async function renderGradesView(container, apiUrl, perms, quizId, onBack) {
        container.innerHTML = '<div class="empty-state">Loading student grades...</div>';
        const res = await NIS.api(apiUrl, 'quiz_grades', { params: quizId ? { quiz_id: quizId } : {} });
        const rows = res.grades || [];
        container.innerHTML = `
            <div class="flex-between" style="margin-bottom:12px;">
                <button type="button" class="btn btn-ghost btn-sm" id="btn-back-quizzes">← Back to Quizzes</button>
                <span class="badge badge-info mono-num">${rows.length} Attempts</span>
            </div>
            ${rows.length ? `
                <div class="table-wrap mobile-cards"><table class="nis-table stack-mobile">
                    <thead><tr><th>Student</th><th>Code / Group</th><th>Quiz</th><th>Score</th><th>Retake Status</th><th>Action</th></tr></thead>
                    <tbody>${rows.map(r => `
                        <tr>
                            <td data-label="Student"><strong class="bidi-auto" dir="auto">${esc(r.student_name)}</strong></td>
                            <td data-label="Code / Group" class="mono-num">${esc(r.student_code)} • ${esc(r.group_code || 'NG')}</td>
                            <td data-label="Quiz"><span class="bidi-auto" dir="auto">${esc(r.quiz_title)}</span><div class="form-hint"><span class="bidi-auto" dir="auto">${esc(r.subject_title)}</span></div></td>
                            <td data-label="Score" class="mono-num"><span class="badge ${r.passed == 1 ? 'badge-success' : 'badge-danger'}">${r.score}/${r.total_questions} (${r.percent}%)</span></td>
                            <td data-label="Retake Status">
                                ${r.retake_unlocked == 1
                                    ? '<span class="badge badge-success">Retake Open</span>'
                                    : '<span class="badge badge-danger">Completed (Locked)</span>'
                                }
                            </td>
                            <td data-label="Action">
                                ${perms.can_unlock_retakes ? `
                                    <button type="button" class="btn ${r.retake_unlocked == 1 ? 'btn-outline' : 'btn-primary'} btn-xs btn-retake-toggle"
                                        data-sid="${r.student_id}" data-qid="${r.quiz_id}" data-unlock="${r.retake_unlocked == 1 ? '0' : '1'}">
                                        ${r.retake_unlocked == 1 ? 'Re-Lock Exam' : '🔓 Open Retake'}
                                    </button>
                                ` : '<span class="form-hint">View Only</span>'}
                            </td>
                        </tr>
                    `).join('')}</tbody>
                </table></div>
            ` : '<div class="empty-state">No exam submissions yet.</div>'}
        `;

        container.querySelector('#btn-back-quizzes').addEventListener('click', onBack);
        container.querySelectorAll('.btn-retake-toggle').forEach(b => {
            b.addEventListener('click', async () => {
                try {
                    const unlock = b.dataset.unlock === '1';
                    await NIS.api(apiUrl, 'toggle_retake', {
                        method: 'POST',
                        body: { student_id: Number(b.dataset.sid), quiz_id: Number(b.dataset.qid), unlock },
                    });
                    NIS.toast(unlock ? 'تم فتح إعادة الامتحان للطالب!' : 'تم إعادة إغلاق الامتحان.', 'ok');
                    renderGradesView(container, apiUrl, perms, quizId, onBack);
                } catch (err) { NIS.toast(err.message, 'err'); }
            });
        });
    }

    // ------------------------------------------------------------------------
    // 3) Comments Q&A, Moderation, Edit Revisions & CEO Deletion Approval Queue
    // ------------------------------------------------------------------------
    async function renderCommentsManager(container, { apiUrl, perms, isCeo = false, filter = 'all' }) {
        container.innerHTML = `
            <div class="panel-header">
                <div>
                    <h2>Comments, Q&amp;A &amp; Moderation</h2>
                    <p class="bidi-auto" dir="auto">${isCeo ? 'الرد على أسئلة الطلاب، مراجعة سجل التعديلات، والموافقة أو الرفض لطلبات الحذف' : 'الرد على استفسارات الطلاب ومتابعة النقاشات الأكاديمية'}</p>
                </div>
                <div class="flex-gap">
                    ${['all', 'unanswered', 'pending', ...(isCeo ? ['delete_requests'] : []), 'hidden'].map(f => `
                        <button type="button" class="btn ${filter === f ? 'btn-primary' : 'btn-outline'} btn-xs btn-com-flt" data-f="${f}">
                            ${f.replace('_', ' ').toUpperCase()}
                        </button>
                    `).join('')}
                </div>
            </div>
            <div id="st-com-feed"><div class="empty-state">Loading comments...</div></div>
        `;

        container.querySelectorAll('.btn-com-flt').forEach(b => {
            b.addEventListener('click', () => renderCommentsManager(container, { apiUrl, perms, isCeo, filter: b.dataset.f }));
        });

        const res = await NIS.api(apiUrl, 'comments', { params: { filter } });
        const list = res.comments || [];
        const feed = container.querySelector('#st-com-feed');
        if (!list.length) {
            feed.innerHTML = '<div class="empty-state">No comments match this filter.</div>';
            return;
        }

        const reload = () => renderCommentsManager(container, { apiUrl, perms, isCeo, filter });

        feed.innerHTML = list.map(c => `
            <div class="comment-card ${c.is_pinned == 1 ? 'pinned' : ''}">
                <div class="comment-head">
                    <div class="flex-gap">
                        <strong class="bidi-auto" dir="auto">${esc(c.author_name)}</strong>
                        ${c.student_code ? `<span class="badge badge-muted mono-num">${esc(c.student_code)} (${esc(c.group_code || 'NG')})</span>` : ''}
                        <span class="badge badge-primary bidi-auto" dir="auto">${esc(c.subject_title)} → ${esc(c.lecture_title)}</span>
                        <span class="badge ${c.status === 'visible' ? 'badge-success' : (c.status === 'pending' ? 'badge-warning' : 'badge-danger')}">${esc(c.status)}</span>
                        ${c.is_edited == 1 ? `<span class="badge badge-info">Edited (${c.revision_count})</span>` : ''}
                        ${c.delete_requested == 1 ? `<span class="badge badge-danger">⚠ Delete Requested</span>` : ''}
                    </div>
                    <span class="form-hint mono-num">${esc(c.created_at)}</span>
                </div>
                <div class="comment-body bidi-auto" dir="auto">${esc(c.body)}</div>
                ${c.delete_requested == 1 ? `
                    <div style="margin-top:10px;padding:10px 12px;border-radius:10px;background:var(--danger-soft);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                        <span class="bidi-auto" dir="auto" style="font-size:0.84rem;font-weight:700;">سبب طلب الحذف: ${esc(c.delete_reason || 'بدون سبب')}</span>
                        ${isCeo ? `
                            <div class="flex-gap">
                                <button type="button" class="btn btn-danger btn-xs btn-res-del" data-cid="${c.id}" data-dec="approve">Approve Delete</button>
                                <button type="button" class="btn btn-outline btn-xs btn-res-del" data-cid="${c.id}" data-dec="reject">Reject Request</button>
                            </div>
                        ` : ''}
                    </div>
                ` : ''}

                <div class="flex-gap" style="margin-top:10px;">
                    ${perms.can_reply_comments ? `<button type="button" class="btn btn-primary btn-xs btn-rep-c" data-cid="${c.id}">Reply</button>` : ''}
                    ${perms.can_moderate_comments && c.status !== 'visible' ? `<button type="button" class="btn btn-success btn-xs btn-mod-c" data-cid="${c.id}" data-dec="approve">Approve / Restore</button>` : ''}
                    ${perms.can_moderate_comments && c.status === 'visible' ? `<button type="button" class="btn btn-outline btn-xs btn-mod-c" data-cid="${c.id}" data-dec="hide">Hide</button>` : ''}
                    ${perms.can_moderate_comments ? `<button type="button" class="btn btn-ghost btn-xs btn-mod-c" data-cid="${c.id}" data-dec="pin">${c.is_pinned == 1 ? 'Unpin' : 'Pin'}</button>` : ''}
                    ${isCeo && c.revision_count > 0 ? `<button type="button" class="btn btn-ghost btn-xs btn-rev-c" data-cid="${c.id}">View Edit History (${c.revision_count})</button>` : ''}
                </div>

                ${c.replies && c.replies.length ? `
                    <div class="comment-replies">
                        ${c.replies.map(r => `
                            <div class="reply-bubble">
                                <div class="flex-between">
                                    <strong class="bidi-auto" dir="auto">${esc(r.author_name)} <span class="badge badge-primary">${esc(r.author_role.toUpperCase())}</span></strong>
                                    <small class="mono-num">${esc(r.created_at)}</small>
                                </div>
                                <div class="comment-body bidi-auto" dir="auto" style="margin-top:4px;font-size:0.86rem;">${esc(r.body)}</div>
                            </div>
                        `).join('')}
                    </div>
                ` : ''}
            </div>
        `).join('');

        feed.querySelectorAll('.btn-rep-c').forEach(b => {
            b.addEventListener('click', () => {
                const cid = Number(b.dataset.cid);
                const modal = NIS.openModal('Reply to Student Question', `
                    <form id="rep-form">
                        <div class="form-group">
                            <label>Your Verified Reply</label>
                            <textarea class="form-control bidi-auto" dir="auto" id="rep-body" required></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-block">Post Reply</button>
                    </form>
                `);
                modal.querySelector('#rep-form').addEventListener('submit', async (e) => {
                    e.preventDefault();
                    try {
                        await NIS.api(apiUrl, 'reply_comment', { method: 'POST', body: { parent_id: cid, body: modal.querySelector('#rep-body').value.trim() } });
                        NIS.closeModal();
                        NIS.toast('تم نشر الرد بنجاح.', 'ok');
                        reload();
                    } catch (err) { NIS.toast(err.message, 'err'); }
                });
            });
        });

        feed.querySelectorAll('.btn-mod-c').forEach(b => {
            b.addEventListener('click', async () => {
                try {
                    await NIS.api(apiUrl, 'moderate_comment', { method: 'POST', body: { comment_id: Number(b.dataset.cid), decision: b.dataset.dec } });
                    NIS.toast('تم تحديث حالة التعليق.', 'ok');
                    reload();
                } catch (err) { NIS.toast(err.message, 'err'); }
            });
        });

        feed.querySelectorAll('.btn-res-del').forEach(b => {
            b.addEventListener('click', async () => {
                try {
                    await NIS.api(apiUrl, 'deletion_request_resolve', { method: 'POST', body: { comment_id: Number(b.dataset.cid), decision: b.dataset.dec } });
                    NIS.toast(b.dataset.dec === 'approve' ? 'تمت الموافقة على الحذف (مع حفظ الأرشيف).' : 'تم رفض طلب الحذف وبقي التعليق ظاهراً.', 'ok');
                    reload();
                } catch (err) { NIS.toast(err.message, 'err'); }
            });
        });

        feed.querySelectorAll('.btn-rev-c').forEach(b => {
            b.addEventListener('click', async () => {
                const rv = await NIS.api(apiUrl, 'comment_revisions', { params: { comment_id: Number(b.dataset.cid) } });
                NIS.openModal('Comment Edit History', (rv.revisions || []).map(x => `
                    <div class="card card-pad" style="margin-bottom:10px;background:var(--surface-2);">
                        <div class="form-hint mono-num" style="margin-bottom:6px;">Edited at: ${esc(x.edited_at)}</div>
                        <div style="font-size:0.82rem;color:var(--danger);margin-bottom:4px;"><strong>Before:</strong> <span class="bidi-auto" dir="auto">${esc(x.previous_body)}</span></div>
                        <div style="font-size:0.82rem;color:var(--success);"><strong>After:</strong> <span class="bidi-auto" dir="auto">${esc(x.new_body)}</span></div>
                    </div>
                `).join('') || '<div class="empty-state">No revisions.</div>', true);
            });
        });
    }

    return { renderCurriculumManager, renderQuizzesManager, renderCommentsManager };
})();
