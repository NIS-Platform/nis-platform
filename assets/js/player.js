/**
 * ============================================================================
 * منصة نظم المعلومات — Custom Shielded YouTube Unlisted Player (V6 Clean + KB)
 * - Clean Edge-Cropped 16:9 Stage (permanently clips YouTube top bar, Copy Link
 *   🔗 button, More videos drawer, and watermark without covering video content)
 * - Full English + Arabic keyboard controls (Space/K, J/L, Arrows, M, F, 0-9, </> )
 * - Clean End Curtain blocking post-video suggestions + Subtle Corner Watermark
 * - Extension Guard + Playback Rate Integrity + Strict CSP Compliance
 * ============================================================================
 */
window.NISPlayer = (() => {
    let ytApiReady = false;
    let ytReadyWaiters = [];
    let activePlayer = null;
    let tickTimer = null;
    let wmTimer = null;
    let osdTimer = null;
    let playerKeyHandler = null;
    let saveTickCounter = 0;
    let currentOpts = null;
    let isSeeking = false;
    let selectedSpeed = 1;
    let antiCaptureBound = false;

    const WM_CORNERS = ['pos-tl', 'pos-tr', 'pos-br', 'pos-bl'];
    const SPEEDS = [0.5, 0.75, 1, 1.25, 1.5, 2];

    function isTextEntryTarget(el) {
        if (!el) return false;
        const tag = el.tagName;
        if (tag === 'TEXTAREA' || tag === 'SELECT' || el.isContentEditable) return true;
        if (tag === 'INPUT') {
            const type = (el.type || 'text').toLowerCase();
            return !['range', 'button', 'checkbox', 'radio'].includes(type);
        }
        return false;
    }

    function loadYouTubeApi() {
        return new Promise((resolve) => {
            if (ytApiReady || (window.YT && window.YT.Player)) {
                ytApiReady = true;
                resolve();
                return;
            }
            ytReadyWaiters.push(resolve);
            if (!document.getElementById('nis-yt-iframe-api')) {
                const prev = window.onYouTubeIframeAPIReady;
                window.onYouTubeIframeAPIReady = () => {
                    ytApiReady = true;
                    if (typeof prev === 'function') prev();
                    ytReadyWaiters.forEach(fn => fn());
                    ytReadyWaiters = [];
                };
                const tag = document.createElement('script');
                tag.id = 'nis-yt-iframe-api';
                tag.src = 'https://www.youtube.com/iframe_api';
                tag.async = true;
                document.head.appendChild(tag);
            }
        });
    }

    function bindAntiCapture() {
        if (antiCaptureBound) return;
        antiCaptureBound = true;

        const triggerBlur = () => {
            const shell = document.getElementById('nis-player-shell');
            if (!shell) return;
            if (activePlayer && typeof activePlayer.pauseVideo === 'function') {
                try { activePlayer.pauseVideo(); } catch {}
            }
            shell.classList.add('protected-blur');
        };

        document.addEventListener('keydown', (e) => {
            const shell = document.getElementById('nis-player-shell');
            if (!shell) return;
            const k = (e.key || '').toLowerCase();
            if (
                e.key === 'PrintScreen' ||
                e.key === 'F12' ||
                ((e.ctrlKey || e.metaKey) && e.shiftKey && ['i', 'j', 'c', 's'].includes(k)) ||
                ((e.ctrlKey || e.metaKey) && ['u', 's'].includes(k))
            ) {
                e.preventDefault();
                triggerBlur();
                return;
            }
            // Defeat extension speed-controller hotkeys (VSC / GlobalSpeed: d, s, r, z, x, g, v)
            if (!isTextEntryTarget(e.target) && !e.ctrlKey && !e.metaKey && !e.altKey && ['d', 's', 'r', 'z', 'x', 'g', 'v'].includes(k)) {
                e.stopImmediatePropagation();
            }
        }, true);

        document.addEventListener('visibilitychange', () => {
            if (document.hidden) triggerBlur();
        });

        // Block Picture-in-Picture & Screen-Capture API hooks when lecture player is mounted
        document.addEventListener('enterpictureinpicture', () => {
            try { document.exitPictureInPicture?.(); } catch {}
            triggerBlur();
        }, true);

        if (navigator.mediaDevices && typeof navigator.mediaDevices.getDisplayMedia === 'function' && !navigator.mediaDevices._nisWrapped) {
            const origDisplay = navigator.mediaDevices.getDisplayMedia.bind(navigator.mediaDevices);
            navigator.mediaDevices._nisWrapped = true;
            navigator.mediaDevices.getDisplayMedia = function (...args) {
                if (document.getElementById('nis-player-shell')) {
                    triggerBlur();
                    NIS.triggerExtensionBlock('Screen Capture / Recording Attempt Blocked');
                    return Promise.reject(new DOMException('Screen recording is disabled during lectures.', 'NotAllowedError'));
                }
                return origDisplay(...args);
            };
        }
    }

    function blockForExtension(reason = '') {
        const shell = document.getElementById('nis-player-shell');
        if (!shell) return;
        if (activePlayer && typeof activePlayer.pauseVideo === 'function') {
            try { activePlayer.pauseVideo(); } catch {}
        }
        const reasonEl = document.getElementById('nis-ext-reason');
        if (reasonEl && reason) {
            reasonEl.textContent = 'Detected: ' + reason;
            reasonEl.classList.remove('hidden');
        }
        shell.classList.add('ext-blocked');
    }

    function destroy() {
        if (tickTimer) { clearInterval(tickTimer); tickTimer = null; }
        if (wmTimer) { clearInterval(wmTimer); wmTimer = null; }
        if (osdTimer) { clearTimeout(osdTimer); osdTimer = null; }
        if (playerKeyHandler) {
            document.removeEventListener('keydown', playerKeyHandler);
            playerKeyHandler = null;
        }
        if (activePlayer && typeof activePlayer.destroy === 'function') {
            try { activePlayer.destroy(); } catch {}
        }
        activePlayer = null;
        currentOpts = null;
    }

    async function mount(containerEl, opts) {
        destroy();
        currentOpts = opts;
        selectedSpeed = 1;
        bindAntiCapture();

        const rawVideoId = String(opts.videoId || '').trim();
        const videoId = /^[A-Za-z0-9_-]{11}$/.test(rawVideoId) ? rawVideoId : '';
        const wmText  = opts.watermarkText || '';
        const lecTitle = opts.lectureTitle || 'NIS Protected Lecture';
        const startSec = Number(opts.startSec) || 0;

        containerEl.innerHTML = `
            <div class="player-shell" id="nis-player-shell">
                <div class="player-stage">
                    <div class="player-iframe-host" id="nis-yt-host"></div>
                    <div class="player-shield" id="nis-player-shield" title="Play / Pause (${NIS.esc(lecTitle)})"></div>
                    <div class="player-osd mono-num" id="nis-player-osd"></div>
                    <div class="player-big-play" id="nis-big-play">▶</div>
                    ${wmText ? `<div class="player-watermark pos-tr mono-num" id="nis-watermark">${NIS.esc(wmText)}</div>` : ''}
                    <div class="player-privacy-curtain" id="nis-privacy-curtain">
                        <strong style="font-size:1.05rem;">Lecture Protection Active</strong>
                        <p class="bidi-auto" dir="auto" style="margin:0;opacity:0.86;max-width:420px;font-size:0.86rem;">
                            تم إيقاف العرض مؤقتاً لحماية المحتوى التعليمي ومنع التصوير. اضغط للاستكمال.
                        </p>
                        <button type="button" class="btn btn-primary btn-sm" id="nis-resume-protected">Resume Lecture</button>
                    </div>
                    <div class="player-end-curtain" id="nis-end-curtain">
                        <strong style="font-size:1.1rem;">✓ Lecture Finished</strong>
                        <p class="bidi-auto" dir="auto" style="margin:0;opacity:0.85;font-size:0.86rem;">أحسنت! انتهت المحاضرة ويمكنك إعادتها أو الانتقال للمحاضرة أو الاختبار التالي.</p>
                        <button type="button" class="btn btn-primary btn-sm" id="nis-replay-btn">↻ Replay Lecture</button>
                    </div>
                    <div class="player-ext-curtain" id="nis-ext-curtain">
                        <strong style="font-size:1.05rem;color:#fb7185;">Browser Extension Detected</strong>
                        <p class="bidi-auto" dir="auto" style="margin:0;opacity:0.9;max-width:440px;font-size:0.86rem;">
                            تم اكتشاف إضافة متصفح (Extension) تتدخل في مشغل الفيديو. يرجى تعطيل إضافات التحميل/التسريع/التصوير أو فتح المنصة في نافذة متصفح نظيفة للاستمرار.
                        </p>
                        <small id="nis-ext-reason" class="badge badge-danger hidden" style="max-width:90%;overflow:hidden;text-overflow:ellipsis;"></small>
                        <button type="button" class="btn btn-outline btn-sm" id="nis-recheck-ext" style="color:#fff;border-color:rgba(255,255,255,0.4);">Re-check &amp; Continue</button>
                    </div>
                </div>
                <div class="player-controls">
                    <div class="player-seek-row">
                        <input type="range" class="player-seek" id="pctrl-seek" min="0" max="100" value="0" step="0.5" aria-label="Seek timeline">
                        <span class="player-time mono-num" id="pctrl-time">00:00 / 00:00</span>
                    </div>
                    <div class="player-btn-row">
                        <div class="flex-gap">
                            <button type="button" class="pctrl-btn" id="pctrl-play" title="Play / Pause (Space or K)">▶ Play</button>
                            <button type="button" class="pctrl-btn" id="pctrl-back" title="Rewind 10s (J / ←)">-10s</button>
                            <button type="button" class="pctrl-btn" id="pctrl-fwd" title="Forward 10s (L / →)">+10s</button>
                        </div>
                        <div class="flex-gap">
                            <select class="pctrl-select" id="pctrl-speed" aria-label="Playback Speed" title="Playback Speed (< / >)">
                                <option value="0.5">0.5x</option>
                                <option value="0.75">0.75x</option>
                                <option value="1" selected>1x</option>
                                <option value="1.25">1.25x</option>
                                <option value="1.5">1.5x</option>
                                <option value="2">2x</option>
                            </select>
                            <button type="button" class="pctrl-btn" id="pctrl-mute" aria-label="Toggle Mute" title="Mute (M)">🔊</button>
                            <input type="range" class="pctrl-vol" id="pctrl-vol" min="0" max="100" value="100" aria-label="Volume" title="Volume (↑ / ↓)">
                            <button type="button" class="pctrl-btn" id="pctrl-fs" title="Fullscreen (F)">⛶ Fullscreen</button>
                        </div>
                    </div>
                </div>
            </div>
        `;

        const shell = containerEl.querySelector('#nis-player-shell');
        const shield = containerEl.querySelector('#nis-player-shield');
        const osdEl = containerEl.querySelector('#nis-player-osd');
        const resumeBtn = containerEl.querySelector('#nis-resume-protected');
        const replayBtn = containerEl.querySelector('#nis-replay-btn');
        const recheckExtBtn = containerEl.querySelector('#nis-recheck-ext');
        const playBtn = containerEl.querySelector('#pctrl-play');
        const backBtn = containerEl.querySelector('#pctrl-back');
        const fwdBtn = containerEl.querySelector('#pctrl-fwd');
        const seekEl = containerEl.querySelector('#pctrl-seek');
        const timeEl = containerEl.querySelector('#pctrl-time');
        const speedEl = containerEl.querySelector('#pctrl-speed');
        const muteBtn = containerEl.querySelector('#pctrl-mute');
        const volEl = containerEl.querySelector('#pctrl-vol');
        const fsBtn = containerEl.querySelector('#pctrl-fs');
        const wmEl = containerEl.querySelector('#nis-watermark');

        // CSP-compliant contextmenu block (no inline attribute!)
        shell.addEventListener('contextmenu', (e) => e.preventDefault());
        // Immediate extension check (including anything already caught on honeypot before opening lecture!)
        if (NIS.scanExtensions() || (NIS.getExtensionGuardMode() === 'strict' && NIS.getLastExtensionReason())) {
            if (NIS.getExtensionGuardMode() === 'strict') {
                blockForExtension(NIS.getLastExtensionReason());
            }
        }

        if (wmEl) {
            let cornerIdx = 1;
            wmTimer = setInterval(() => {
                cornerIdx = (cornerIdx + 1) % WM_CORNERS.length;
                wmEl.className = 'player-watermark mono-num ' + WM_CORNERS[cornerIdx];
            }, 20000);
        }

        resumeBtn.addEventListener('click', () => shell.classList.remove('protected-blur'));
        recheckExtBtn.addEventListener('click', async () => {
            recheckExtBtn.disabled = true;
            recheckExtBtn.textContent = 'Checking browser...';
            const stillActive = await NIS.recheckExtensionsAsync();
            recheckExtBtn.disabled = false;
            recheckExtBtn.textContent = 'Re-check & Continue';
            if (!stillActive && !NIS.getLastExtensionReason()) {
                shell.classList.remove('ext-blocked');
            } else {
                blockForExtension(NIS.getLastExtensionReason() || 'Active Video Extension');
                NIS.toast('ما زالت إضافة المتصفح مفعّلة. عطّل الإضافة من المتصفح ثم أعد المحاولة.', 'err');
            }
        });

        if (!videoId) {
            containerEl.querySelector('#nis-yt-host').innerHTML = `
                <div style="height:100%;display:grid;place-items:center;color:#94a3b8;text-align:center;padding:24px;">
                    <div>
                        <strong style="font-size:1.05rem;color:#fff;">No YouTube Unlisted Video Linked Yet</strong>
                        <p class="bidi-auto" dir="auto" style="margin:6px 0 0;font-size:0.86rem;">يمكن للمشرف العام إضافة رابط فيديو يوتيوب Unlisted لهذه المحاضرة من لوحة التحكم.</p>
                    </div>
                </div>
            `;
            return;
        }

        let lastWallTs = 0;
        let lastVidCur = 0;
        let driftStrikes = 0;
        let lastUserSeekTs = 0;

        const markUserSeek = () => { lastUserSeekTs = Date.now(); driftStrikes = 0; lastWallTs = 0; };

        const showOsd = (text) => {
            if (!osdEl) return;
            osdEl.textContent = text;
            osdEl.classList.add('show');
            if (osdTimer) clearTimeout(osdTimer);
            osdTimer = setTimeout(() => osdEl.classList.remove('show'), 650);
        };

        const togglePlay = () => {
            if (!activePlayer || typeof activePlayer.getPlayerState !== 'function') return;
            shell.classList.remove('protected-blur', 'ended');
            const st = activePlayer.getPlayerState();
            if (st === 1) activePlayer.pauseVideo();
            else activePlayer.playVideo();
        };

        const seekToSec = (targetSec) => {
            if (!activePlayer || typeof activePlayer.seekTo !== 'function') return;
            const dur = Number(activePlayer.getDuration?.() || 0);
            const upper = dur > 0 ? dur : Math.max(0, Number(targetSec) || 0);
            const t = Math.max(0, Math.min(upper, Number(targetSec) || 0));
            markUserSeek();
            shell.classList.remove('ended');
            activePlayer.seekTo(t, true);
            timeEl.textContent = `${NIS.fmtTime(t)} / ${NIS.fmtTime(dur)}`;
            if (dur > 0) seekEl.value = String((t / dur) * 100);
        };

        const seekRelative = (deltaSec) => {
            if (!activePlayer || typeof activePlayer.getCurrentTime !== 'function') return;
            const cur = Number(activePlayer.getCurrentTime() || 0);
            seekToSec(cur + deltaSec);
        };

        const toggleMute = () => {
            if (!activePlayer) return false;
            if (activePlayer.isMuted?.()) {
                activePlayer.unMute?.();
                muteBtn.textContent = '🔊';
                return false;
            }
            activePlayer.mute?.();
            muteBtn.textContent = '🔇';
            return true;
        };

        shield.addEventListener('click', togglePlay);
        shield.addEventListener('dblclick', () => fsBtn.click());
        playBtn.addEventListener('click', togglePlay);
        replayBtn.addEventListener('click', () => {
            if (!activePlayer) return;
            markUserSeek();
            shell.classList.remove('ended');
            activePlayer.seekTo(0, true);
            activePlayer.playVideo();
        });

        backBtn.addEventListener('click', () => seekRelative(-10));
        fwdBtn.addEventListener('click', () => seekRelative(10));

        seekEl.addEventListener('input', () => { isSeeking = true; });
        seekEl.addEventListener('change', () => {
            isSeeking = false;
            if (!activePlayer) return;
            const dur = activePlayer.getDuration?.() || 0;
            if (dur > 0) seekToSec((Number(seekEl.value) / 100) * dur);
        });

        speedEl.addEventListener('change', () => {
            selectedSpeed = Number(speedEl.value) || 1;
            if (activePlayer && activePlayer.setPlaybackRate) {
                activePlayer.setPlaybackRate(selectedSpeed);
            }
        });

        muteBtn.addEventListener('click', toggleMute);

        volEl.addEventListener('input', () => {
            if (!activePlayer) return;
            const v = Number(volEl.value);
            if (v === 0) activePlayer.mute?.();
            else activePlayer.unMute?.();
            activePlayer.setVolume?.(v);
            muteBtn.textContent = v === 0 ? '🔇' : '🔊';
        });

        fsBtn.addEventListener('click', () => {
            if (document.fullscreenElement) document.exitFullscreen?.();
            else shell.requestFullscreen?.() || shell.webkitRequestFullscreen?.();
        });

        // Full viewer keyboard shortcuts (works on both English & Arabic layouts via e.code)
        playerKeyHandler = (e) => {
            if (!activePlayer || !document.getElementById('nis-player-shell')) return;
            if (shell.classList.contains('ext-blocked')) return;
            if (document.getElementById('nis-modal-backdrop')?.classList.contains('open')) return;
            if (isTextEntryTarget(e.target)) return;
            if (e.ctrlKey || e.metaKey || e.altKey) return;

            const code = e.code || '';
            const key = e.key || '';

            if (!e.shiftKey && (code === 'Space' || code === 'KeyK')) {
                e.preventDefault();
                if (shell.classList.contains('ended')) {
                    markUserSeek();
                    shell.classList.remove('ended');
                    activePlayer.seekTo?.(0, true);
                    activePlayer.playVideo?.();
                    showOsd('▶ Replay');
                } else {
                    const wasPlaying = activePlayer.getPlayerState?.() === 1;
                    togglePlay();
                    showOsd(wasPlaying ? '⏸ Pause' : '▶ Play');
                }
                return;
            }
            if (!e.shiftKey && code === 'ArrowLeft') {
                e.preventDefault();
                seekRelative(-5);
                showOsd('⏪ -5s');
                return;
            }
            if (!e.shiftKey && code === 'ArrowRight') {
                e.preventDefault();
                seekRelative(5);
                showOsd('⏩ +5s');
                return;
            }
            if (!e.shiftKey && code === 'KeyJ') {
                e.preventDefault();
                seekRelative(-10);
                showOsd('⏪ -10s');
                return;
            }
            if (!e.shiftKey && code === 'KeyL') {
                e.preventDefault();
                seekRelative(10);
                showOsd('⏩ +10s');
                return;
            }
            if (!e.shiftKey && code === 'ArrowUp') {
                e.preventDefault();
                const curVol = Number(activePlayer.getVolume?.() ?? volEl.value ?? 100);
                const newVol = Math.min(100, Math.max(0, Math.round(curVol + 5)));
                try { activePlayer.unMute?.(); activePlayer.setVolume?.(newVol); } catch {}
                volEl.value = String(newVol);
                muteBtn.textContent = newVol === 0 ? '🔇' : '🔊';
                showOsd('🔊 ' + newVol + '%');
                return;
            }
            if (!e.shiftKey && code === 'ArrowDown') {
                e.preventDefault();
                const curVol = Number(activePlayer.getVolume?.() ?? volEl.value ?? 100);
                const newVol = Math.min(100, Math.max(0, Math.round(curVol - 5)));
                try {
                    if (newVol === 0) activePlayer.mute?.();
                    else activePlayer.unMute?.();
                    activePlayer.setVolume?.(newVol);
                } catch {}
                volEl.value = String(newVol);
                muteBtn.textContent = newVol === 0 ? '🔇' : '🔊';
                showOsd((newVol === 0 ? '🔇 ' : '🔊 ') + newVol + '%');
                return;
            }
            if (!e.shiftKey && code === 'KeyM') {
                e.preventDefault();
                const muted = toggleMute();
                showOsd(muted ? '🔇 Muted' : '🔊 Unmuted');
                return;
            }
            if (!e.shiftKey && code === 'KeyF') {
                e.preventDefault();
                fsBtn.click();
                return;
            }
            if (e.shiftKey && (code === 'Period' || key === '>')) {
                e.preventDefault();
                let idx = SPEEDS.indexOf(selectedSpeed);
                if (idx < 0) idx = SPEEDS.indexOf(1);
                selectedSpeed = SPEEDS[Math.min(SPEEDS.length - 1, idx + 1)];
                speedEl.value = String(selectedSpeed);
                try { activePlayer.setPlaybackRate?.(selectedSpeed); } catch {}
                showOsd('⚡ ' + selectedSpeed + 'x');
                return;
            }
            if (e.shiftKey && (code === 'Comma' || key === '<')) {
                e.preventDefault();
                let idx = SPEEDS.indexOf(selectedSpeed);
                if (idx < 0) idx = SPEEDS.indexOf(1);
                selectedSpeed = SPEEDS[Math.max(0, idx - 1)];
                speedEl.value = String(selectedSpeed);
                try { activePlayer.setPlaybackRate?.(selectedSpeed); } catch {}
                showOsd('⚡ ' + selectedSpeed + 'x');
                return;
            }
            const mDigit = !e.shiftKey ? /^(?:Digit|Numpad)([0-9])$/.exec(code) : null;
            if (mDigit) {
                const digit = Number(mDigit[1]);
                const dur = Number(activePlayer.getDuration?.() || 0);
                e.preventDefault();
                if (dur > 0) {
                    seekToSec((digit / 10) * dur);
                }
                showOsd('⏱ ' + (digit * 10) + '%');
                return;
            }
            if (!e.shiftKey && code === 'Home') {
                e.preventDefault();
                seekToSec(0);
                showOsd('⏮ 00:00');
                return;
            }
            if (!e.shiftKey && code === 'End') {
                const dur = Number(activePlayer.getDuration?.() || 0);
                e.preventDefault();
                if (dur > 0) seekToSec(Math.max(0, dur - 2));
                showOsd('⏭ End');
            }
        };
        document.addEventListener('keydown', playerKeyHandler);

        await loadYouTubeApi();
        if (!document.getElementById('nis-yt-host')) return;

        activePlayer = new window.YT.Player('nis-yt-host', {
            host: 'https://www.youtube-nocookie.com',
            videoId,
            playerVars: {
                controls: 0,
                disablekb: 1,
                modestbranding: 1,
                rel: 0,
                iv_load_policy: 3,
                cc_load_policy: 0,
                fs: 0,
                playsinline: 1,
                start: startSec > 5 ? startSec : 0,
            },
            events: {
                onReady: () => {
                    NIS.scanExtensions();
                    updateUI();
                    tickTimer = setInterval(updateUI, 500);
                },
                onPlaybackRateChange: (ev) => {
                    const actualRate = Number(ev?.data || 0);
                    if (actualRate && Math.abs(actualRate - selectedSpeed) > 0.05) {
                        try { activePlayer.setPlaybackRate(selectedSpeed); } catch {}
                        if (NIS.getExtensionGuardMode() === 'strict') {
                            NIS.triggerExtensionBlock('External Playback Speed Controller (' + actualRate + 'x)');
                        } else {
                            NIS.toast('يرجى تغيير سرعة الفيديو من داخل مشغل المنصة فقط.', 'info');
                        }
                    }
                },
                onStateChange: (ev) => {
                    const playing = ev.data === 1;
                    const ended = ev.data === 0;
                    shell.classList.toggle('playing', playing);
                    shell.classList.toggle('ended', ended);

                    playBtn.textContent = playing ? '⏸ Pause' : '▶ Play';
                    if (ev.data === 2 || ended) {
                        reportProgress(ended);
                    }
                },
            },
        });

        function updateUI() {
            if (!activePlayer || typeof activePlayer.getCurrentTime !== 'function') return;
            const cur = activePlayer.getCurrentTime() || 0;
            const dur = activePlayer.getDuration() || 0;
            timeEl.textContent = `${NIS.fmtTime(cur)} / ${NIS.fmtTime(dur)}`;
            if (!isSeeking && dur > 0) {
                seekEl.value = String((cur / dur) * 100);
            }
            // Playback rate & wall-clock drift integrity check against speed extensions (even inside YouTube iframe!)
            if (typeof activePlayer.getPlaybackRate === 'function' && activePlayer.getPlayerState?.() === 1) {
                const actualRate = Number(activePlayer.getPlaybackRate());
                if (actualRate && Math.abs(actualRate - selectedSpeed) > 0.05) {
                    try { activePlayer.setPlaybackRate(selectedSpeed); } catch {}
                    if (NIS.getExtensionGuardMode() === 'strict') {
                        NIS.triggerExtensionBlock('External Playback Speed Controller (' + actualRate + 'x)');
                    }
                }
                const now = Date.now();
                if (!isSeeking && (now - lastUserSeekTs > 2500) && lastWallTs > 0) {
                    const wallSec = (now - lastWallTs) / 1000;
                    const vidDelta = cur - lastVidCur;
                    if (wallSec >= 0.4 && wallSec <= 2.5 && vidDelta > (wallSec * selectedSpeed * 1.45 + 0.35)) {
                        driftStrikes++;
                        if (driftStrikes >= 3) {
                            driftStrikes = 0;
                            try { activePlayer.setPlaybackRate(selectedSpeed); } catch {}
                            if (NIS.getExtensionGuardMode() === 'strict') {
                                NIS.triggerExtensionBlock('Unauthorized Video Speed Boost Detected');
                            } else {
                                NIS.toast('تم اكتشاف تسريع غير مصرح به للفيديو.', 'err');
                            }
                        }
                    } else {
                        driftStrikes = Math.max(0, driftStrikes - 1);
                    }
                }
                lastWallTs = now;
                lastVidCur = cur;

                if (document.pictureInPictureElement) {
                    try { document.exitPictureInPicture?.(); } catch {}
                }
                saveTickCounter++;
                if (saveTickCounter >= 90) {
                    saveTickCounter = 0;
                    reportProgress(dur > 0 && (cur / dur) >= 0.80);
                }
            } else {
                lastWallTs = 0;
            }
        }

        function reportProgress(markCompleted) {
            if (!currentOpts?.onProgress || !activePlayer || typeof activePlayer.getCurrentTime !== 'function') return;
            const cur = Math.floor(activePlayer.getCurrentTime() || 0);
            const dur = Math.floor(activePlayer.getDuration() || 0);
            const done = markCompleted || (dur > 0 && (cur / dur) >= 0.80);
            currentOpts.onProgress(cur, done, dur);
        }
    }

    function getCurrentTime() {
        if (!activePlayer || typeof activePlayer.getCurrentTime !== 'function') return 0;
        return Math.floor(activePlayer.getCurrentTime() || 0);
    }

    function seekTo(sec) {
        if (!activePlayer || typeof activePlayer.seekTo !== 'function') return;
        activePlayer.seekTo(Math.max(0, Number(sec) || 0), true);
        activePlayer.playVideo?.();
    }

    return { mount, destroy, getCurrentTime, seekTo, blockForExtension };
})();
