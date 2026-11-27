/**
 * ============================================================================
 * منصة نظم المعلومات — Core JS Utilities, 12-Theme Picker Modal, Extension Guard,
 * CSRF API Client & Modals (V3 Hardened)
 * ============================================================================
 */
window.NIS = (() => {
    const THEMES = [
        // 8 Light Themes
        { id: 'bright-classroom', name: 'Bright Classroom', mode: 'light', sw: ['#1D63ED', '#F5C417', '#FAF6EE'] },
        { id: 'focus-mode',       name: 'Focus Mode',       mode: 'light', sw: ['#0F6F63', '#F26A5B', '#F4F5F6'] },
        { id: 'campus',           name: 'Campus',           mode: 'light', sw: ['#12233F', '#D9941E', '#FFFFFF'] },
        { id: 'play-learn',       name: 'Play & Learn',     mode: 'light', sw: ['#DF5726', '#2CB522', '#FCF3EA'] },
        { id: 'nordic-sky',       name: 'Nordic Sky',       mode: 'light', sw: ['#0284C7', '#6366F1', '#F0F7FF'] },
        { id: 'royal-plum',       name: 'Royal Plum',       mode: 'light', sw: ['#7C3AED', '#EC4899', '#FAF5FF'] },
        { id: 'desert-sand',      name: 'Desert Sand',      mode: 'light', sw: ['#B45309', '#292524', '#FDFBF7'] },
        { id: 'rose-studio',      name: 'Rose Studio',      mode: 'light', sw: ['#BE123C', '#0EA5E9', '#FFF5F7'] },
        // 8 Dark Themes
        { id: 'bright-dark',      name: 'Bright Dark',      mode: 'dark',  sw: ['#3B82F6', '#FACC15', '#0B1120'] },
        { id: 'focus-dark',       name: 'Focus Dark',       mode: 'dark',  sw: ['#14B8A6', '#FB7185', '#071615'] },
        { id: 'campus-dark',      name: 'Campus Night',     mode: 'dark',  sw: ['#EAB308', '#38BDF8', '#09101E'] },
        { id: 'play-dark',        name: 'Play Dark',        mode: 'dark',  sw: ['#F97316', '#22C55E', '#111318'] },
        { id: 'midnight-indigo',  name: 'Midnight Indigo',  mode: 'dark',  sw: ['#818CF8', '#38BDF8', '#0B0F1E'] },
        { id: 'emerald-carbon',   name: 'Emerald Carbon',   mode: 'dark',  sw: ['#10B981', '#F59E0B', '#090E0C'] },
        { id: 'amethyst-dark',    name: 'Amethyst Dark',    mode: 'dark',  sw: ['#A855F7', '#F472B6', '#0F0A1A'] },
        { id: 'arctic-slate',     name: 'Arctic Slate',     mode: 'dark',  sw: ['#06B6D4', '#FBBF24', '#0D131A'] },
    ];

    const portalScope = document.body?.dataset?.portal || 'default';
    let csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let activeThemeId = 'bright-classroom';
    let extObserver = null;
    let extTrapObserver = null;
    let extSweepTimer = null;
    let extScanDebounce = null;
    let extGuardMode = 'strict';
    let extStrictHandler = null;
    let extBaitMounted = false;
    let extBaitDataFallback = false;
    let extDetectedReason = '';
    let lastKnownSyncRev = '';
    const SYNC_LS_KEY = 'nis_global_sync_rev';

    function noteSyncRev(rev, broadcast = false) {
        if (!rev) return;
        const s = String(rev);
        lastKnownSyncRev = s;
        if (broadcast) {
            try { localStorage.setItem(SYNC_LS_KEY, s); } catch {}
        }
    }

    function isModalOrTypingBusy() {
        const bd = document.getElementById('nis-modal-backdrop');
        if (bd && bd.classList.contains('open')) return true;
        const ae = document.activeElement;
        if (ae && (ae.tagName === 'INPUT' || ae.tagName === 'TEXTAREA' || ae.tagName === 'SELECT')) {
            return true;
        }
        return false;
    }

    function startLiveSync({ endpoint, intervalMs = 25000, onData, onMaintenance, onVpnBlocked }) {
        let timer = null;
        let inFlight = false;
        let lastCheckAt = 0;
        let lastActivityAt = Date.now();
        const activeMs = Math.max(20000, intervalMs);
        const idleMs = 60000;

        const touchActivity = () => { lastActivityAt = Date.now(); };
        if (typeof window !== 'undefined') {
            window.addEventListener('pointerdown', touchActivity, { passive: true });
            window.addEventListener('keydown', touchActivity, { passive: true });
        }

        async function runCheck(force = false) {
            if ((document.hidden && !force) || (typeof navigator !== 'undefined' && navigator.onLine === false)) return;
            const now = Date.now();
            if (inFlight || (!force && now - lastCheckAt < 2000)) return;
            inFlight = true;
            lastCheckAt = now;
            try {
                const data = await api(endpoint, 'sync_check');
                const newRev = String(data.rev || '');
                const changed = Boolean(newRev && lastKnownSyncRev && newRev !== lastKnownSyncRev);
                if (newRev) lastKnownSyncRev = newRev;
                if (typeof onData === 'function') {
                    await onData(data, changed);
                }
            } catch (err) {
                if (err?.status === 503 && err?.data?.maintenance && typeof onMaintenance === 'function') {
                    onMaintenance(err.data.error || err.message);
                } else if (err?.status === 403 && err?.data?.vpn_blocked && typeof onVpnBlocked === 'function') {
                    onVpnBlocked(err.data.error || err.message);
                }
            } finally {
                inFlight = false;
            }
        }

        function schedule() {
            clearInterval(timer);
            timer = setInterval(() => {
                if (document.hidden || (typeof navigator !== 'undefined' && navigator.onLine === false)) return;
                const isIdle = (Date.now() - lastActivityAt) > 120000;
                const minGap = isIdle ? idleMs : activeMs;
                if (Date.now() - lastCheckAt >= minGap - 500) {
                    runCheck(false);
                }
            }, activeMs);
        }

        // Instant sync when switching back to this tab
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) { touchActivity(); runCheck(false); }
        });
        window.addEventListener('focus', () => {
            if (!document.hidden) { touchActivity(); runCheck(false); }
        });

        // Instant cross-tab sync within the same browser (e.g. CEO Tab 1 -> Student Tab 2)
        window.addEventListener('storage', (ev) => {
            if (ev.key === SYNC_LS_KEY && ev.newValue && ev.newValue !== lastKnownSyncRev) {
                if (!document.hidden) runCheck(true);
            }
        });

        schedule();
        return { checkNow: () => runCheck(true), stop: () => clearInterval(timer) };
    }

    function csrfStorageKey() {
        return 'nis_csrf_' + (document.body?.dataset?.portal || portalScope);
    }

    function setCsrf(tok, broadcast = true) {
        if (!tok) return;
        csrfToken = tok;
        if (broadcast) {
            try { localStorage.setItem(csrfStorageKey(), tok); } catch {}
        }
    }

    // Auto-sync fresh CSRF tokens across multiple open tabs of the SAME portal!
    window.addEventListener('storage', (ev) => {
        if (ev.key === csrfStorageKey() && ev.newValue) {
            csrfToken = ev.newValue;
        }
    });

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function fmtTime(sec) {
        const s = Math.max(0, Math.floor(Number(sec) || 0));
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        const r = s % 60;
        const pad = n => String(n).padStart(2, '0');
        return h > 0 ? `${h}:${pad(m)}:${pad(r)}` : `${pad(m)}:${pad(r)}`;
    }

    function fmtBytes(bytes) {
        const b = Number(bytes) || 0;
        if (b < 1024) return b + ' B';
        if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
        return (b / 1048576).toFixed(2) + ' MB';
    }

    function getDeviceFp() {
        try {
            let id = localStorage.getItem('nis_device_fp');
            if (!id || id.length < 16) {
                const rand = (crypto?.randomUUID ? crypto.randomUUID() : (Date.now().toString(36) + Math.random().toString(36).slice(2)));
                id = ('dev_' + rand).replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 48);
                localStorage.setItem('nis_device_fp', id);
            }
            return id;
        } catch {
            return 'dev_fallback_' + Math.random().toString(36).slice(2, 14);
        }
    }

    function getHardwareSummary() {
        try {
            const cores = navigator.hardwareConcurrency ? (navigator.hardwareConcurrency + 'C') : '';
            const ram = navigator.deviceMemory ? (navigator.deviceMemory + 'GB') : '';
            const scr = (typeof screen !== 'undefined' && screen.width && screen.height) ? (screen.width + 'x' + screen.height) : '';
            return [cores, ram, scr].filter(Boolean).join(' • ');
        } catch {
            return '';
        }
    }

    function getHardwareId() {
        try {
            const cached = typeof sessionStorage !== 'undefined' ? sessionStorage.getItem('nis_hw_sig') : '';
            if (cached && cached.startsWith('HW:')) return cached;

            let gpu = '';
            try {
                const c = document.createElement('canvas');
                const gl = c.getContext?.('webgl') || c.getContext?.('experimental-webgl');
                if (gl) {
                    const ext = gl.getExtension('WEBGL_debug_renderer_info');
                    if (ext) gpu = String(gl.getParameter(ext.UNMASKED_RENDERER_WEBGL) || '');
                }
            } catch {}

            let tz = '';
            try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch {}
            const seed = [
                gpu,
                navigator.platform || '',
                navigator.hardwareConcurrency || '',
                navigator.deviceMemory || '',
                (typeof screen !== 'undefined' ? (screen.width + 'x' + screen.height + 'x' + screen.colorDepth) : ''),
                tz,
                navigator.language || '',
            ].join('|');

            // Compute a stable deterministic 48-bit HW:XX:XX:XX:XX:XX:XX identifier
            let h1 = 0x811c9dc5;
            let h2 = 0x9e3779b9;
            for (let i = 0; i < seed.length; i++) {
                const ch = seed.charCodeAt(i);
                h1 = Math.imul(h1 ^ ch, 0x01000193) >>> 0;
                h2 = Math.imul(h2 ^ (ch + i), 0x85ebca6b) >>> 0;
            }
            const hex12 = (h1.toString(16).padStart(8, '0') + h2.toString(16).padStart(8, '0')).slice(0, 12).toUpperCase();
            const hw = 'HW:' + (hex12.match(/.{2}/g) || ['00','00','00','00','00','00']).join(':');
            try { sessionStorage?.setItem('nis_hw_sig', hw); } catch {}
            return hw;
        } catch {
            return 'HW:00:00:00:00:00:00';
        }
    }

    const reportedSecKinds = new Set();
    async function reportSecurityAlert(endpoint, kind, reason = '') {
        const key = String(kind || 'alert');
        if (!endpoint || reportedSecKinds.has(key)) return;
        reportedSecKinds.add(key);
        try {
            await api(endpoint, 'security_alert', {
                method: 'POST',
                body: { kind: key, reason: String(reason || '').slice(0, 180), hw_id: getHardwareId() },
            });
        } catch {}
    }

    function renderThemeTrigger(btn) {
        if (!btn) return;
        const t = THEMES.find(x => x.id === activeThemeId) || THEMES[0];
        btn.innerHTML = `
            <span class="theme-swatch">
                <span style="background:${t.sw[0]}"></span>
                <span style="background:${t.sw[1]}"></span>
                <span style="background:${t.sw[2]}"></span>
            </span>
            <span>Themes</span>
        `;
    }

    function applyTheme(themeId) {
        const valid = THEMES.some(t => t.id === themeId) ? themeId : 'bright-classroom';
        activeThemeId = valid;
        document.documentElement.setAttribute('data-theme', valid);
        try { localStorage.setItem('nis_theme', valid); } catch {}
        document.querySelectorAll('.theme-trigger-btn').forEach(renderThemeTrigger);
        document.querySelectorAll('.theme-card-option').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.themeId === valid);
        });
    }

    function openThemeModal() {
        const light = THEMES.filter(t => t.mode === 'light');
        const dark  = THEMES.filter(t => t.mode === 'dark');
        const renderCards = (arr) => arr.map(t => `
            <button type="button" class="theme-card-option ${t.id === activeThemeId ? 'active' : ''}" data-theme-id="${t.id}">
                <span class="flex-gap" style="gap:9px;min-width:0;">
                    <span class="theme-swatch">
                        <span style="background:${t.sw[0]}"></span>
                        <span style="background:${t.sw[1]}"></span>
                        <span style="background:${t.sw[2]}"></span>
                    </span>
                    <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${esc(t.name)}</span>
                </span>
                ${t.id === activeThemeId ? '<span>✓</span>' : ''}
            </button>
        `).join('');

        const body = openModal('Choose Platform Theme (16 Palettes)', `
            <div class="theme-section-title">☀ Light Palettes (${light.length})</div>
            <div class="theme-modal-grid">${renderCards(light)}</div>
            <div class="theme-section-title">🌙 Dark Palettes (${dark.length})</div>
            <div class="theme-modal-grid">${renderCards(dark)}</div>
        `, true);

        body.querySelectorAll('.theme-card-option').forEach(btn => {
            btn.addEventListener('click', () => {
                applyTheme(btn.dataset.themeId);
                openThemeModal(); // Refresh active checkmark cleanly
            });
        });
    }

    function initThemeButton(btnId = 'btn-open-themes') {
        const defaultTheme = document.body.dataset.defaultTheme || 'bright-classroom';
        let saved = defaultTheme;
        try { saved = localStorage.getItem('nis_theme') || defaultTheme; } catch {}
        applyTheme(saved);

        const btn = document.getElementById(btnId);
        if (btn && !btn.dataset.themeBound) {
            btn.dataset.themeBound = '1';
            renderThemeTrigger(btn);
            btn.addEventListener('click', openThemeModal);
        }
    }

    // ------------------------------------------------------------------------
    // 7-Layer Active Browser Extension Hunter (V5.6 Hardened)
    // Detects & strips Video Speed Controllers (incl. Shadow DOM), IDM, CocoCut,
    // FetchV, Video DownloadHelper, Stream Recorders, Loom, Screencastify, etc.
    // Mode 'strip'  = silent neutralizer (removes overlays + locks playback rate)
    // Mode 'strict' = removes AND locks video curtain with exact detection reason
    // ------------------------------------------------------------------------
    const EXT_SELECTORS = [
        '.vsc-controller',
        '[class*="vsc-controller"]',
        '[class*="vsc-initialized"]',
        '[data-vscid]',
        'vsc-controller',
        '[id*="idm_download"]',
        '[class*="idm-download"]',
        '.idm-download-bar',
        'iframe[src*="idm"]',
        '[class*="cococut"]',
        '[id*="cococut"]',
        '[class*="fetchv"]',
        '[id*="fetchv"]',
        '[class*="vdh-"]',
        '[id*="vdh-"]',
        '[class*="stream-recorder"]',
        '[id*="stream-recorder"]',
        '[class*="video-downloader"]',
        '[id*="video-downloader"]',
        '[data-video-downloader]',
        '[id*="savefrom"]',
        '[class*="sf-dl"]',
        '[id*="loom-companion"]',
        '[class*="loom-companion"]',
        '[id*="screencastify"]',
        '[class*="screencastify"]',
        '[id*="awesome-screenshot"]',
        '[class*="awesome-screenshot"]',
        '[id*="nimbus"]',
        '[id*="fireshot"]',
        '[src^="chrome-extension://"]',
        '[src^="moz-extension://"]',
        '[src^="safari-web-extension://"]',
        '[href^="chrome-extension://"]',
        '[href^="moz-extension://"]',
        '[href^="safari-web-extension://"]',
    ];

    const EXT_RISK_RE = /(vsc|speed[-_]?control|idm|download|cococut|fetchv|vdh|stream[-_]?record|loom|screencast|screen[-_]?record|capture|screenshot|fireshot|nimbus|savefrom|video[-_]?grab|ytd|media[-_]?sniffer)/i;

    function killNode(el) {
        try { el.remove(); } catch {
            try { el.style.setProperty('display', 'none', 'important'); } catch {}
        }
    }

    function mountVideoHoneypot(forceRemount = false) {
        if (!document.body) return;
        // Only mount honeypot on the student portal where lectures play
        if (document.body.dataset.portal !== 'student') return;
        if (forceRemount) {
            try { extTrapObserver?.disconnect(); } catch {}
            extTrapObserver = null;
            const oldTrap = document.getElementById('nis-ext-trap');
            if (oldTrap) killNode(oldTrap);
            extBaitMounted = false;
            extBaitDataFallback = false;
        }
        if (extBaitMounted) return;
        extBaitMounted = true;

        const trap = document.createElement('div');
        trap.id = 'nis-ext-trap';
        trap.setAttribute('aria-hidden', 'true');
        trap.style.cssText = 'position:fixed;right:4px;bottom:4px;width:240px;height:135px;opacity:0.002;pointer-events:none;overflow:hidden;z-index:0;';

        const video = document.createElement('video');
        video.id = 'nis-ext-bait';
        video.muted = true;
        video.playsInline = true;
        video.loop = true;
        video.width = 240;
        video.height = 135;
        video.disablePictureInPicture = true;
        video.disableRemotePlayback = true;
        video.setAttribute('disablepictureinpicture', '');
        video.setAttribute('disableremoteplayback', '');
        video.setAttribute('controlslist', 'nodownload nofullscreen noremoteplayback');
        video.style.cssText = 'width:240px;height:135px;display:block;';
        video.addEventListener('ratechange', () => {
            if (Math.abs(video.playbackRate - 1) > 0.05) scanExtensions();
        });
        trap.appendChild(video);
        document.body.appendChild(trap);

        if (typeof MutationObserver !== 'undefined') {
            extTrapObserver = new MutationObserver(() => {
                if (extScanDebounce) return;
                extScanDebounce = setTimeout(() => {
                    extScanDebounce = null;
                    scanExtensions();
                }, 100);
            });
            extTrapObserver.observe(trap, {
                childList: true,
                subtree: true,
                attributes: true,
            });
        }

        // Feed a real silent canvas MediaStream so VSC, IDM, CocoCut, Global Speed & Downloaders
        // treat #nis-ext-bait as an active playing <video> on OUR own origin (where we can inspect them!)
        let streamAttached = false;
        try {
            const cvs = document.createElement('canvas');
            cvs.width = 16;
            cvs.height = 16;
            const ctx = cvs.getContext('2d');
            if (ctx) {
                ctx.fillStyle = '#000';
                ctx.fillRect(0, 0, 16, 16);
            }
            if (typeof cvs.captureStream === 'function') {
                video.srcObject = cvs.captureStream(1);
                video.play?.().catch(() => {});
                streamAttached = true;
            }
        } catch {}
        if (!streamAttached) {
            try {
                // CSP-safe minimal silent MP4 data URI fallback when canvas.captureStream is unavailable
                extBaitDataFallback = true;
                video.src = 'data:video/mp4;base64,AAAAIGZ0eXBpc29tAAACAGlzb21pc28yYXZjMW1wNDEAAAAIZnJlZQAAAu1tZGF0';
                video.play?.().catch(() => {});
            } catch {}
        }
    }

    function inspectVideoHoneypot() {
        const trap = document.getElementById('nis-ext-trap');
        const bait = document.getElementById('nis-ext-bait');
        if (!trap || !bait) return '';

        // 1) Any sibling node injected into #nis-ext-trap (e.g., <div class="vsc-controller">, IDM panel, CocoCut, etc.)
        for (const child of Array.from(trap.children)) {
            if (child.id !== 'nis-ext-bait') {
                const desc = (child.tagName || 'NODE').toLowerCase() + (child.className ? '.' + String(child.className).slice(0, 40) : '');
                killNode(child);
                return 'Video Extension Attached to Player (' + desc + ')';
            }
        }

        // 2) Any unexpected class or attribute added to #nis-ext-bait by VSC / Downloaders
        const allowedAttrs = new Set([
            'id', 'muted', 'playsinline', 'webkit-playsinline', 'loop', 'width', 'height', 'style',
            'disablepictureinpicture', 'disableremoteplayback', 'controlslist', 'preload', 'autoplay',
            'aria-hidden', 'tabindex', 'lang', 'dir', 'translate',
        ]);
        for (const attr of Array.from(bait.attributes)) {
            const an = attr.name.toLowerCase();
            if (an === 'src' && extBaitDataFallback && attr.value.startsWith('data:video/mp4;base64,')) {
                continue;
            }
            if (!allowedAttrs.has(an)) {
                const info = an + (attr.value ? '=' + attr.value.slice(0, 24) : '');
                if (an === 'class' && !attr.value.trim()) continue;
                try { bait.removeAttribute(attr.name); } catch {}
                return 'Video Extension Hook (' + info + ')';
            }
        }

        // 3) External speed controller altering default playbackRate on the honeypot video
        if (typeof bait.playbackRate === 'number' && Math.abs(bait.playbackRate - 1) > 0.05) {
            const r = bait.playbackRate;
            try { bait.playbackRate = 1; } catch {}
            return 'Speed Controller Extension (' + r + 'x)';
        }

        return '';
    }

    function scanExtensions() {
        let detected = false;
        let reason = '';

        // Layer 0: Inspect our same-origin <video> honeypot (catches VSC, IDM, Global Speed, CocoCut even when YouTube is cross-origin!)
        const baitHit = inspectVideoHoneypot();
        if (baitHit) {
            detected = true;
            reason = baitHit;
        }

        // Layer 1: Direct selector signatures
        EXT_SELECTORS.forEach(sel => {
            try {
                document.querySelectorAll(sel).forEach(el => {
                    detected = true;
                    if (!reason) reason = 'Video/Downloader Extension DOM (' + sel + ')';
                    killNode(el);
                });
            } catch {}
        });

        // Layer 2: Shadow DOM & Custom Element Hunter (our platform creates ZERO Shadow Roots / Web Components)
        try {
            const roots = [document.documentElement, document.body];
            roots.forEach(root => {
                if (!root) return;
                Array.from(root.children).forEach(child => {
                    const tag = (child.tagName || '').toLowerCase();
                    const sig = `${tag} ${child.id || ''} ${typeof child.className === 'string' ? child.className : ''}`;
                    const hasShadow = Boolean(child.shadowRoot);
                    const isCustom = tag.includes('-');
                    if ((hasShadow || isCustom) && EXT_RISK_RE.test(sig)) {
                        detected = true;
                        if (!reason) reason = 'Extension ShadowDOM / Widget (' + tag + ')';
                        killNode(child);
                    }
                });
            });
            // Also scan any element with shadowRoot inside the main document
            document.querySelectorAll('*').forEach(el => {
                if (!el.shadowRoot) return;
                const tag = (el.tagName || '').toLowerCase();
                const sig = `${tag} ${el.id || ''} ${typeof el.className === 'string' ? el.className : ''}`;
                if (EXT_RISK_RE.test(sig) || el.closest('.player-shell')) {
                    detected = true;
                    if (!reason) reason = 'Injected Shadow DOM Extension (' + tag + ')';
                    killNode(el);
                }
            });
        } catch {}

        // Layer 3: Strict Player Stage Whitelist (ANY foreign node inside .player-stage is 100% an extension!)
        const stage = document.querySelector('.player-stage');
        if (stage) {
            const allowedIds = new Set([
                'nis-yt-host', 'nis-player-shield', 'nis-big-play',
                'nis-player-osd', 'nis-mask-top', 'nis-mask-bottom', 'nis-watermark',
                'nis-privacy-curtain', 'nis-end-curtain', 'nis-ext-curtain',
            ]);
            Array.from(stage.children).forEach(child => {
                if (!allowedIds.has(child.id)) {
                    detected = true;
                    if (!reason) reason = 'Unauthorized Player Overlay (' + (child.tagName || 'NODE') + ')';
                    killNode(child);
                }
            });
        }

        // Layer 4: Extension-injected stylesheets & root attributes
        try {
            if (document.documentElement.hasAttribute('data-vscid') || document.body?.hasAttribute('data-vscid')) {
                detected = true;
                if (!reason) reason = 'Video Speed Controller (data-vscid)';
                document.documentElement.removeAttribute('data-vscid');
                document.body?.removeAttribute('data-vscid');
            }
            document.querySelectorAll('style').forEach(st => {
                const txt = (st.textContent || '').slice(0, 600);
                if (/\.vsc-controller|vsc-initialized|idm-download-bar|cococut/i.test(txt)) {
                    detected = true;
                    if (!reason) reason = 'Injected Extension Stylesheet';
                    killNode(st);
                }
            });
        } catch {}

        // Layer 5: Detect prototype monkey-patching of HTMLMediaElement.prototype.playbackRate
        try {
            if (typeof HTMLMediaElement !== 'undefined') {
                const desc = Object.getOwnPropertyDescriptor(HTMLMediaElement.prototype, 'playbackRate');
                if (desc && ((desc.set && !/\[native code\]/.test(Function.prototype.toString.call(desc.set))) || (desc.get && !/\[native code\]/.test(Function.prototype.toString.call(desc.get))))) {
                    detected = true;
                    if (!reason) reason = 'Media PlaybackRate Hook Extension';
                }
            }
        } catch {}

        // Layer 6: Resource timing scan for extension-injected scripts/assets in main frame
        try {
            if (typeof performance !== 'undefined' && typeof performance.getEntriesByType === 'function') {
                const entries = performance.getEntriesByType('resource') || [];
                for (const ent of entries) {
                    const u = String(ent.name || '');
                    if (/^(chrome-extension|moz-extension|safari-web-extension):\/\//i.test(u) && EXT_RISK_RE.test(u)) {
                        detected = true;
                        if (!reason) reason = 'Extension Resource Injection (' + u.slice(0, 42) + ')';
                        break;
                    }
                }
            }
        } catch {}

        if (detected) {
            extDetectedReason = reason || 'Browser Extension Detected';
            if (extGuardMode === 'strict' && typeof extStrictHandler === 'function') {
                extStrictHandler(extDetectedReason);
            }
        }
        return detected;
    }

    function getLastExtensionReason() {
        return extDetectedReason;
    }

    function clearExtensionReason() {
        extDetectedReason = '';
    }

    async function recheckExtensionsAsync() {
        extDetectedReason = '';
        mountVideoHoneypot(true);
        await new Promise(r => setTimeout(r, 550));
        return scanExtensions() || Boolean(extDetectedReason);
    }

    function getExtensionGuardMode() {
        return extGuardMode;
    }

    function triggerExtensionBlock(reason = '') {
        if (reason) extDetectedReason = reason;
        if (extGuardMode === 'strict' && typeof extStrictHandler === 'function') {
            extStrictHandler(extDetectedReason || reason);
        }
    }

    function startExtensionGuard(mode = 'strip', onStrict = null) {
        extGuardMode = (mode === 'strict') ? 'strict' : 'strip';
        if (onStrict) extStrictHandler = onStrict;
        mountVideoHoneypot();
        scanExtensions();
        // If an extension was ALREADY caught earlier (e.g. when mode just switched to strict or player just mounted), enforce immediately!
        if (extDetectedReason && extGuardMode === 'strict' && typeof extStrictHandler === 'function') {
            extStrictHandler(extDetectedReason);
        }

        if (!extObserver && typeof MutationObserver !== 'undefined') {
            extObserver = new MutationObserver(() => {
                if (extScanDebounce) return;
                extScanDebounce = setTimeout(() => {
                    extScanDebounce = null;
                    scanExtensions();
                }, 150);
            });
            extObserver.observe(document.documentElement, {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['class', 'id', 'data-vscid', 'src'],
            });
        }
        if (!extSweepTimer) {
            extSweepTimer = setInterval(() => {
                if (!document.hidden && (document.querySelector('.player-stage') || document.getElementById('nis-ext-trap'))) {
                    scanExtensions();
                }
            }, 1500);
        }
    }

    function toast(message, type = 'info') {
        let stack = document.getElementById('nis-toast-stack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'nis-toast-stack';
            stack.className = 'toast-stack';
            document.body.appendChild(stack);
        }
        const el = document.createElement('div');
        el.className = `toast ${type}`;
        el.setAttribute('dir', 'auto');
        el.textContent = message;
        stack.appendChild(el);
        setTimeout(() => {
            el.style.opacity = '0';
            setTimeout(() => el.remove(), 220);
        }, 4400);
    }

    const inflightGets = new Map();

    // ------------------------------------------------------------------------
    // Pure-JS HMAC-SHA256 Counter-Mode Wire Cipher (X-NIS-Cipher: v1)
    // Matches includes/crypto_vault.php byte-for-byte on both HTTP & HTTPS.
    // ------------------------------------------------------------------------
    const SHA256_K = new Uint32Array([
        0x428a2f98,0x71374491,0xb5c0fbcf,0xe9b5dba5,0x3956c25b,0x59f111f1,0x923f82a4,0xab1c5ed5,
        0xd807aa98,0x12835b01,0x243185be,0x550c7dc3,0x72be5d74,0x80deb1fe,0x9bdc06a7,0xc19bf174,
        0xe49b69c1,0xefbe4786,0x0fc19dc6,0x240ca1cc,0x2de92c6f,0x4a7484aa,0x5cb0a9dc,0x76f988da,
        0x983e5152,0xa831c66d,0xb00327c8,0xbf597fc7,0xc6e00bf3,0xd5a79147,0x06ca6351,0x14292967,
        0x27b70a85,0x2e1b2138,0x4d2c6dfc,0x53380d13,0x650a7354,0x766a0abb,0x81c2c92e,0x92722c85,
        0xa2bfe8a1,0xa81a664b,0xc24b8b70,0xc76c51a3,0xd192e819,0xd6990624,0xf40e3585,0x106aa070,
        0x19a4c116,0x1e376c08,0x2748774c,0x34b0bcb5,0x391c0cb3,0x4ed8aa4a,0x5b9cca4f,0x682e6ff3,
        0x748f82ee,0x78a5636f,0x84c87814,0x8cc70208,0x90befffa,0xa4506ceb,0xbef9a3f7,0xc67178f2,
    ]);

    function sha256Raw(msgBytes) {
        const l = msgBytes.length;
        const bitLenHi = Math.floor((l * 8) / 0x100000000);
        const bitLenLo = (l * 8) >>> 0;
        const padLen = ((l + 9 + 63) & ~63);
        const buf = new Uint8Array(padLen);
        buf.set(msgBytes);
        buf[l] = 0x80;
        const dv = new DataView(buf.buffer);
        dv.setUint32(padLen - 8, bitLenHi, false);
        dv.setUint32(padLen - 4, bitLenLo, false);

        const H = new Uint32Array([
            0x6a09e667,0xbb67ae85,0x3c6ef372,0xa54ff53a,
            0x510e527f,0x9b05688c,0x1f83d9ab,0x5be0cd19,
        ]);
        const W = new Uint32Array(64);
        const rotr = (v, n) => (v >>> n) | (v << (32 - n));

        for (let off = 0; off < padLen; off += 64) {
            for (let t = 0; t < 16; t++) W[t] = dv.getUint32(off + t * 4, false);
            for (let t = 16; t < 64; t++) {
                const s0 = rotr(W[t - 15], 7) ^ rotr(W[t - 15], 18) ^ (W[t - 15] >>> 3);
                const s1 = rotr(W[t - 2], 17) ^ rotr(W[t - 2], 19) ^ (W[t - 2] >>> 10);
                W[t] = (W[t - 16] + s0 + W[t - 7] + s1) >>> 0;
            }
            let [a, b, c, d, e, f, g, h] = H;
            for (let t = 0; t < 64; t++) {
                const S1 = rotr(e, 6) ^ rotr(e, 11) ^ rotr(e, 25);
                const ch = (e & f) ^ ((~e) & g);
                const tmp1 = (h + S1 + ch + SHA256_K[t] + W[t]) >>> 0;
                const S0 = rotr(a, 2) ^ rotr(a, 13) ^ rotr(a, 22);
                const maj = (a & b) ^ (a & c) ^ (b & c);
                const tmp2 = (S0 + maj) >>> 0;
                h = g; g = f; f = e; e = (d + tmp1) >>> 0;
                d = c; c = b; b = a; a = (tmp1 + tmp2) >>> 0;
            }
            H[0] = (H[0] + a) >>> 0; H[1] = (H[1] + b) >>> 0; H[2] = (H[2] + c) >>> 0; H[3] = (H[3] + d) >>> 0;
            H[4] = (H[4] + e) >>> 0; H[5] = (H[5] + f) >>> 0; H[6] = (H[6] + g) >>> 0; H[7] = (H[7] + h) >>> 0;
        }
        const out = new Uint8Array(32);
        const odv = new DataView(out.buffer);
        for (let i = 0; i < 8; i++) odv.setUint32(i * 4, H[i], false);
        return out;
    }

    function hmacSha256Raw(keyBytes, msgBytes) {
        let k = keyBytes.length > 64 ? sha256Raw(keyBytes) : keyBytes;
        const ipad = new Uint8Array(64 + msgBytes.length);
        const opad = new Uint8Array(64 + 32);
        for (let i = 0; i < 64; i++) {
            const kb = i < k.length ? k[i] : 0;
            ipad[i] = kb ^ 0x36;
            opad[i] = kb ^ 0x5c;
        }
        ipad.set(msgBytes, 64);
        opad.set(sha256Raw(ipad), 64);
        return sha256Raw(opad);
    }

    function hexToBytes(hex) {
        const clean = String(hex || '').trim();
        const out = new Uint8Array(clean.length / 2);
        for (let i = 0; i < out.length; i++) out[i] = parseInt(clean.slice(i * 2, i * 2 + 2), 16);
        return out;
    }
    function bytesToHex(u8) {
        let s = '';
        for (let i = 0; i < u8.length; i++) s += u8[i].toString(16).padStart(2, '0');
        return s;
    }
    function utf8Encode(str) {
        return typeof TextEncoder !== 'undefined' ? new TextEncoder().encode(String(str)) : new Uint8Array(unescape(encodeURIComponent(String(str))).split('').map(c => c.charCodeAt(0)));
    }
    function utf8Decode(u8) {
        if (typeof TextDecoder !== 'undefined') return new TextDecoder().decode(u8);
        let bin = '';
        for (let i = 0; i < u8.length; i++) bin += String.fromCharCode(u8[i]);
        return decodeURIComponent(escape(bin));
    }
    function bytesToB64(u8) {
        let bin = '';
        for (let i = 0; i < u8.length; i++) bin += String.fromCharCode(u8[i]);
        return btoa(bin);
    }
    function b64ToBytes(b64) {
        const bin = atob(b64);
        const u8 = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) u8[i] = bin.charCodeAt(i);
        return u8;
    }

    function wireCipherStream(bytes, keyBytes, ivHex) {
        const out = new Uint8Array(bytes.length);
        const blocks = Math.ceil(bytes.length / 32);
        for (let blk = 0; blk < blocks; blk++) {
            const pad = hmacSha256Raw(keyBytes, utf8Encode(ivHex + ':' + blk));
            const off = blk * 32;
            const take = Math.min(32, bytes.length - off);
            for (let j = 0; j < take; j++) out[off + j] = bytes[off + j] ^ pad[j];
        }
        return out;
    }

    function getWireKeyHex() {
        const k = document.querySelector('meta[name="nis-cipher-key"]')?.content?.trim() || '';
        return /^[0-9a-f]{64}$/i.test(k) ? k.toLowerCase() : '';
    }

    function wireEncrypt(payloadObj, keyHexOverride = '') {
        const keyHex = (keyHexOverride || getWireKeyHex()).toLowerCase();
        if (!/^[0-9a-f]{64}$/.test(keyHex)) return payloadObj;
        const keyBytes = hexToBytes(keyHex);
        const ivBytes = new Uint8Array(16);
        if (typeof crypto !== 'undefined' && crypto.getRandomValues) crypto.getRandomValues(ivBytes);
        else for (let i = 0; i < 16; i++) ivBytes[i] = Math.floor(Math.random() * 256);
        const ivHex = bytesToHex(ivBytes);
        const plainBytes = utf8Encode(JSON.stringify(payloadObj || {}));
        const cipherBytes = wireCipherStream(plainBytes, keyBytes, ivHex);
        const b64 = bytesToB64(cipherBytes);
        const mac = bytesToHex(hmacSha256Raw(keyBytes, utf8Encode('v1|' + ivHex + '|' + b64)));
        return { _nis_cipher: 'v1', iv: ivHex, data: b64, mac };
    }

    function wireDecrypt(env, keyHexOverride = '') {
        if (!env || env._nis_cipher !== 'v1') return env;
        const keyHex = (keyHexOverride || getWireKeyHex()).toLowerCase();
        if (!/^[0-9a-f]{64}$/.test(keyHex)) throw new Error('Missing portal cipher key.');
        const keyBytes = hexToBytes(keyHex);
        const ivHex = String(env.iv || '');
        const b64 = String(env.data || '');
        const mac = String(env.mac || '').toLowerCase();
        const expected = bytesToHex(hmacSha256Raw(keyBytes, utf8Encode('v1|' + ivHex + '|' + b64)));
        if (mac.length !== 64 || expected !== mac) throw new Error('Invalid response cipher MAC.');
        const cipherBytes = b64ToBytes(b64);
        const plainBytes = wireCipherStream(cipherBytes, keyBytes, ivHex);
        return JSON.parse(utf8Decode(plainBytes));
    }

    async function api(endpoint, action, { method = 'GET', params = {}, body = null, formData = null, timeoutMs = 15000 } = {}) {
        const qs = new URLSearchParams({ action, ...params }).toString();
        const url = `${endpoint}?${qs}`;
        const opts = { method, credentials: 'same-origin', headers: {} };
        const wireKey = getWireKeyHex();
        if (wireKey) {
            opts.headers['X-NIS-Cipher'] = 'v1';
        }

        if (formData instanceof FormData) {
            opts.method = 'POST';
            opts.headers['X-CSRF-Token'] = csrfToken;
            opts.body = formData;
        } else if (body !== null || method === 'POST') {
            opts.method = 'POST';
            opts.headers['Content-Type'] = 'application/json';
            opts.headers['X-CSRF-Token'] = csrfToken;
            const rawObj = body || {};
            opts.body = JSON.stringify(wireKey ? wireEncrypt(rawObj, wireKey) : rawObj);
        }

        const isGet = opts.method === 'GET';
        if (isGet && inflightGets.has(url)) {
            return inflightGets.get(url);
        }

        const execFetch = async () => {
            const ctrl = (typeof AbortController !== 'undefined') ? new AbortController() : null;
            const tHandle = ctrl ? setTimeout(() => ctrl.abort(), timeoutMs) : null;
            if (ctrl) opts.signal = ctrl.signal;
            try {
                const res = await fetch(url, opts);
                let data;
                try {
                    data = await res.json();
                } catch {
                    throw new Error('استجابة غير متوقعة من السيرفر (HTTP ' + res.status + ')');
                }
                if (data && data._nis_cipher === 'v1') {
                    data = wireDecrypt(data, wireKey);
                }
                if (data.csrf) setCsrf(data.csrf);
                if (data.sync_rev) noteSyncRev(data.sync_rev, opts.method === 'POST');
                if (!res.ok || data.ok === false) {
                    const err = new Error(data.error || ('Request failed (' + res.status + ')'));
                    err.data = data;
                    err.status = res.status;
                    throw err;
                }
                return data;
            } catch (e) {
                if (e && e.name === 'AbortError') {
                    throw new Error('انتهت مهلة الاتصال بالسيرفر، حاول مجدداً.');
                }
                throw e;
            } finally {
                if (tHandle) clearTimeout(tHandle);
            }
        };

        if (isGet) {
            const p = execFetch().finally(() => inflightGets.delete(url));
            inflightGets.set(url, p);
            return p;
        }
        return execFetch();
    }

    function ensureModal() {
        let bd = document.getElementById('nis-modal-backdrop');
        if (!bd) {
            bd = document.createElement('div');
            bd.id = 'nis-modal-backdrop';
            bd.className = 'modal-backdrop';
            bd.innerHTML = `
                <div class="modal-box" id="nis-modal-box">
                    <div class="modal-head">
                        <h3 id="nis-modal-title" class="bidi-auto" dir="auto"></h3>
                        <button type="button" class="btn btn-ghost btn-xs" id="nis-modal-close" aria-label="Close modal">✕</button>
                    </div>
                    <div id="nis-modal-body"></div>
                </div>
            `;
            document.body.appendChild(bd);
            bd.addEventListener('click', (e) => { if (e.target === bd) closeModal(); });
            bd.querySelector('#nis-modal-close').addEventListener('click', closeModal);
        }
        return bd;
    }

    function openModal(title, html, large = false) {
        const bd = ensureModal();
        const box = bd.querySelector('#nis-modal-box');
        box.classList.toggle('modal-lg', Boolean(large));
        bd.querySelector('#nis-modal-title').textContent = title;
        bd.querySelector('#nis-modal-body').innerHTML = html;
        bd.classList.add('open');
        return bd.querySelector('#nis-modal-body');
    }

    function closeModal() {
        const bd = document.getElementById('nis-modal-backdrop');
        if (bd) bd.classList.remove('open');
    }

    function openLightbox(src, caption = '') {
        openModal(caption || 'Photo Preview', `
            <div style="text-align:center">
                <img src="${esc(src)}" alt="${esc(caption)}" style="max-height:72vh;margin:0 auto;border-radius:10px;">
                <div style="margin-top:12px;display:flex;justify-content:center;gap:10px;">
                    <a class="btn btn-primary btn-sm" href="${esc(src)}" target="_blank" rel="noopener noreferrer">Open Full Size</a>
                </div>
            </div>
        `, true);
    }

    return {
        THEMES,
        setCsrf,
        noteSyncRev,
        isModalOrTypingBusy,
        startLiveSync,
        esc,
        fmtTime,
        fmtBytes,
        getDeviceFp,
        getHardwareId,
        getHardwareSummary,
        reportSecurityAlert,
        applyTheme,
        initThemeButton,
        initThemes: initThemeButton,
        openThemeModal,
        startExtensionGuard,
        scanExtensions,
        recheckExtensionsAsync,
        getExtensionGuardMode,
        getLastExtensionReason,
        clearExtensionReason,
        triggerExtensionBlock,
        toast,
        api,
        wireEncrypt,
        wireDecrypt,
        openModal,
        closeModal,
        openLightbox,
    };
})();
