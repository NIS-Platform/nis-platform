/**
 * ============================================================================
 * منصة نظم المعلومات — Native Interactive SVG Chart & Analytics Engine (V8.0)
 * محرك رسوم بيانية تفاعلي (Zero-CDN, CSP 'self' Strict, 16-Theme Reactive)
 * Supports: radialGauge, donut, bar (vertical & horizontal), area, radar
 * ============================================================================
 */
window.NISCharts = (() => {
    const PALETTE = [
        'var(--primary)',
        'var(--success)',
        'var(--accent)',
        'var(--warning)',
        'var(--danger)',
        '#8b5cf6',
        '#06b6d4',
        '#ec4899',
    ];

    function esc(v) {
        return String(v ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function ensureTooltip() {
        if (typeof document === 'undefined' || !document.body) return null;
        let tip = document.getElementById('nis-chart-tooltip');
        if (!tip) {
            tip = document.createElement('div');
            tip.id = 'nis-chart-tooltip';
            tip.className = 'nis-chart-tooltip';
            document.body.appendChild(tip);
        }
        return tip;
    }

    function bindTooltips(container) {
        if (!container || typeof document === 'undefined') return;
        const tip = ensureTooltip();
        if (!tip) return;

        container.querySelectorAll('[data-tip]').forEach((node) => {
            node.addEventListener('pointerenter', (ev) => {
                tip.innerHTML = node.getAttribute('data-tip') || '';
                tip.classList.add('show');
                tip.style.left = Math.min(window.innerWidth - 190, (ev.clientX || 120) + 12) + 'px';
                tip.style.top = Math.max(12, (ev.clientY || 120) - 38) + 'px';
            });
            node.addEventListener('pointermove', (ev) => {
                tip.style.left = Math.min(window.innerWidth - 190, (ev.clientX || 120) + 12) + 'px';
                tip.style.top = Math.max(12, (ev.clientY || 120) - 38) + 'px';
            });
            node.addEventListener('pointerleave', () => tip.classList.remove('show'));
        });
    }

    function resolveEl(target) {
        if (!target) return null;
        return (typeof target === 'string') ? document.getElementById(target) : target;
    }

    /**
     * 1) Circular Progress Radial Gauge
     */
    function radialGauge(target, opts = {}) {
        const el = resolveEl(target);
        if (!el) return;
        const max = Math.max(1, Number(opts.max ?? 100));
        const val = Math.max(0, Math.min(max, Number(opts.value ?? 0)));
        const pct = Math.round((val / max) * 100);
        const color = opts.color || 'var(--primary)';
        const label = opts.label || (pct + '%');
        const sublabel = opts.sublabel || '';

        const r = 46;
        const c = 2 * Math.PI * r;
        const dashOffset = c * (1 - pct / 100);

        el.innerHTML = `
            <div class="nis-gauge-wrap">
                <svg viewBox="0 0 120 120" class="nis-svg-gauge" role="img" aria-label="${esc(sublabel || label)}">
                    <circle cx="60" cy="60" r="${r}" fill="none" stroke="var(--surface-2)" stroke-width="11" />
                    <circle cx="60" cy="60" r="${r}" fill="none" stroke="${esc(color)}" stroke-width="11"
                            stroke-linecap="round"
                            stroke-dasharray="${c.toFixed(2)}"
                            stroke-dashoffset="${dashOffset.toFixed(2)}"
                            transform="rotate(-90 60 60)" />
                    <text x="60" y="57" text-anchor="middle" fill="var(--text)" font-size="22" font-weight="800" class="mono-num">${esc(label)}</text>
                    ${sublabel ? `<text x="60" y="75" text-anchor="middle" fill="var(--text-muted)" font-size="9.5" font-weight="700">${esc(sublabel)}</text>` : ''}
                </svg>
            </div>
        `;
    }

    /**
     * 2) Multi-Segment Donut Ring Chart + Legend
     */
    function donut(target, opts = {}) {
        const el = resolveEl(target);
        if (!el) return;
        const rawSegs = Array.isArray(opts.segments) ? opts.segments : [];
        const total = rawSegs.reduce((s, x) => s + Math.max(0, Number(x.value || 0)), 0);
        const r = 42;
        const circ = 2 * Math.PI * r;

        let segSvg = '';
        let acc = 0;
        if (total > 0) {
            rawSegs.forEach((seg, i) => {
                const v = Math.max(0, Number(seg.value || 0));
                if (v <= 0) return;
                const col = seg.color || PALETTE[i % PALETTE.length];
                const len = (v / total) * circ;
                const offset = -acc;
                acc += len;
                const pct = Math.round((v / total) * 100);
                segSvg += `<circle cx="56" cy="56" r="${r}" fill="none" stroke="${esc(col)}" stroke-width="14"
                    stroke-dasharray="${len.toFixed(2)} ${(circ - len).toFixed(2)}"
                    stroke-dashoffset="${offset.toFixed(2)}"
                    transform="rotate(-90 56 56)"
                    style="cursor:pointer"
                    data-tip="<strong>${esc(seg.label)}</strong>: ${v} (${pct}%)" />`;
            });
        } else {
            segSvg = `<circle cx="56" cy="56" r="${r}" fill="none" stroke="var(--border)" stroke-width="14" stroke-dasharray="4 4" />`;
        }

        const cVal = opts.centerValue !== undefined ? opts.centerValue : total;
        const cLbl = opts.centerLabel || 'Total';

        const legendHtml = rawSegs.map((seg, i) => {
            const col = seg.color || PALETTE[i % PALETTE.length];
            const v = Math.max(0, Number(seg.value || 0));
            return `
                <div class="chart-legend-item">
                    <span class="chart-dot" style="background:${esc(col)}"></span>
                    <span class="chart-leg-lbl">${esc(seg.label)}</span>
                    <strong class="mono-num">${v}</strong>
                </div>
            `;
        }).join('');

        el.innerHTML = `
            <div class="nis-donut-layout">
                <svg viewBox="0 0 112 112" class="nis-svg-donut" role="img" aria-label="${esc(cLbl)}">
                    <circle cx="56" cy="56" r="${r}" fill="none" stroke="var(--surface-2)" stroke-width="14" />
                    ${segSvg}
                    <text x="56" y="54" text-anchor="middle" fill="var(--text)" font-size="18" font-weight="800" class="mono-num">${esc(cVal)}</text>
                    <text x="56" y="70" text-anchor="middle" fill="var(--text-muted)" font-size="8.5" font-weight="700">${esc(cLbl)}</text>
                </svg>
                <div class="chart-legend">${legendHtml || '<span class="form-hint">No data recorded yet.</span>'}</div>
            </div>
        `;
        bindTooltips(el);
    }

    /**
     * 3) Interactive Bar Chart (Vertical or Horizontal)
     */
    function bar(target, opts = {}) {
        const el = resolveEl(target);
        if (!el) return;
        const items = Array.isArray(opts.items) ? opts.items : [];
        if (!items.length) {
            el.innerHTML = `<div class="empty-state" style="padding:20px;">No chart metrics yet.</div>`;
            return;
        }

        const horizontal = Boolean(opts.horizontal);
        const unit = opts.unit || '';
        const maxVal = Math.max(1, Number(opts.max || 0), ...items.map(x => Number(x.value || 0)));

        if (horizontal) {
            el.innerHTML = `
                <div class="nis-hbar-list">
                    ${items.map((it, i) => {
                        const v = Math.max(0, Number(it.value || 0));
                        const pct = Math.min(100, Math.round((v / maxVal) * 100));
                        const col = it.color || PALETTE[i % PALETTE.length];
                        const tip = `<strong>${esc(it.title || it.label)}</strong>: ${v}${esc(unit)}${it.hint ? ' • ' + esc(it.hint) : ''}`;
                        return `
                            <div class="nis-hbar-row" data-tip="${tip}">
                                <div class="flex-between" style="font-size:0.78rem;margin-bottom:4px;">
                                    <span class="bidi-auto" dir="auto" style="font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:75%;">${esc(it.label)}</span>
                                    <strong class="mono-num">${v}${esc(unit)}</strong>
                                </div>
                                <div class="nis-hbar-track">
                                    <div class="nis-hbar-fill" style="width:${pct}%;background:${esc(col)};"></div>
                                </div>
                            </div>
                        `;
                    }).join('')}
                </div>
            `;
            bindTooltips(el);
            return;
        }

        const w = Math.max(320, items.length * 52);
        const h = 168;
        const topPad = 18;
        const botPad = 32;
        const plotH = h - topPad - botPad;
        const slot = w / items.length;
        const barW = Math.min(34, Math.max(16, slot * 0.52));

        let gridSvg = '';
        for (let g = 0; g <= 3; g++) {
            const gy = topPad + (plotH / 3) * g;
            gridSvg += `<line x1="8" y1="${gy.toFixed(1)}" x2="${w - 8}" y2="${gy.toFixed(1)}" stroke="var(--border)" stroke-dasharray="3 3" opacity="0.65" />`;
        }

        const barsSvg = items.map((it, i) => {
            const v = Math.max(0, Number(it.value || 0));
            const bh = Math.max(4, (v / maxVal) * plotH);
            const x = i * slot + (slot - barW) / 2;
            const y = topPad + (plotH - bh);
            const col = it.color || PALETTE[i % PALETTE.length];
            const tip = `<strong>${esc(it.title || it.label)}</strong>: ${v}${esc(unit)}`;
            return `
                <g data-tip="${tip}" style="cursor:pointer">
                    <rect x="${x.toFixed(1)}" y="${topPad.toFixed(1)}" width="${barW.toFixed(1)}" height="${plotH.toFixed(1)}" rx="7" fill="var(--surface-2)" opacity="0.65" />
                    <rect x="${x.toFixed(1)}" y="${y.toFixed(1)}" width="${barW.toFixed(1)}" height="${bh.toFixed(1)}" rx="7" fill="${esc(col)}" />
                    <text x="${(x + barW / 2).toFixed(1)}" y="${Math.max(11, y - 5).toFixed(1)}" text-anchor="middle" fill="var(--text)" font-size="10" font-weight="800" class="mono-num">${v}${esc(unit)}</text>
                    <text x="${(x + barW / 2).toFixed(1)}" y="${h - 10}" text-anchor="middle" fill="var(--text-muted)" font-size="9.5" font-weight="700">${esc(String(it.label).slice(0, 10))}</text>
                </g>
            `;
        }).join('');

        el.innerHTML = `<svg viewBox="0 0 ${w} ${h}" class="nis-svg-chart" role="img" aria-label="Bar chart">${gridSvg}${barsSvg}</svg>`;
        bindTooltips(el);
    }

    /**
     * 4) Smooth Gradient SVG Area Trend Chart
     */
    function area(target, opts = {}) {
        const el = resolveEl(target);
        if (!el) return;
        const points = Array.isArray(opts.points) ? opts.points : [];
        if (!points.length) {
            el.innerHTML = `<div class="empty-state" style="padding:20px;">Complete at least one quiz to unlock your score curve.</div>`;
            return;
        }

        const w = 360;
        const h = 156;
        const padX = 24;
        const padTop = 18;
        const padBot = 28;
        const plotW = w - padX * 2;
        const plotH = h - padTop - padBot;
        const maxVal = Math.max(100, Number(opts.max || 100));
        const color = opts.color || 'var(--primary)';
        const unit = opts.unit !== undefined ? opts.unit : '%';
        const gradId = 'nis-grad-' + Math.random().toString(36).slice(2, 8);

        const coords = points.map((p, i) => {
            const x = points.length === 1 ? (w / 2) : (padX + (i / (points.length - 1)) * plotW);
            const v = Math.max(0, Math.min(maxVal, Number(p.value || 0)));
            const y = padTop + plotH - (v / maxVal) * plotH;
            return { x, y, v, label: p.label || ('#' + (i + 1)), passed: p.passed };
        });

        const polyPts = coords.map(c => `${c.x.toFixed(1)},${c.y.toFixed(1)}`).join(' ');
        const baseBottom = padTop + plotH;
        const areaPath = coords.length > 1
            ? `M ${coords[0].x.toFixed(1)},${baseBottom} ` + coords.map(c => `L ${c.x.toFixed(1)},${c.y.toFixed(1)}`).join(' ') + ` L ${coords[coords.length - 1].x.toFixed(1)},${baseBottom} Z`
            : '';

        let grid = '';
        [0, 50, 100].forEach(lvl => {
            const gy = padTop + plotH - (lvl / maxVal) * plotH;
            grid += `<line x1="${padX}" y1="${gy.toFixed(1)}" x2="${w - padX}" y2="${gy.toFixed(1)}" stroke="var(--border)" stroke-dasharray="3 3" opacity="0.65" />`;
        });

        const dots = coords.map((c) => `
            <g data-tip="<strong>${esc(c.label)}</strong>: ${c.v}${esc(unit)}" style="cursor:pointer">
                <circle cx="${c.x.toFixed(1)}" cy="${c.y.toFixed(1)}" r="5" fill="var(--surface)" stroke="${esc(c.passed === false ? 'var(--danger)' : color)}" stroke-width="2.5" />
                <text x="${c.x.toFixed(1)}" y="${h - 8}" text-anchor="middle" fill="var(--text-muted)" font-size="8.5" font-weight="700">${esc(String(c.label).slice(0, 8))}</text>
            </g>
        `).join('');

        el.innerHTML = `
            <svg viewBox="0 0 ${w} ${h}" class="nis-svg-chart" role="img" aria-label="Score trend chart">
                <defs>
                    <linearGradient id="${gradId}" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="${esc(color)}" stop-opacity="0.32" />
                        <stop offset="100%" stop-color="${esc(color)}" stop-opacity="0.02" />
                    </linearGradient>
                </defs>
                ${grid}
                ${areaPath ? `<path d="${areaPath}" fill="url(#${gradId})" />` : ''}
                ${coords.length > 1 ? `<polyline fill="none" stroke="${esc(color)}" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" points="${polyPts}" />` : ''}
                ${dots}
            </svg>
        `;
        bindTooltips(el);
    }

    /**
     * 5) Multi-Axis Polygon Radar Chart (Automatically falls back to Horizontal Bars when < 3 axes)
     */
    function radar(target, opts = {}) {
        const el = resolveEl(target);
        if (!el) return;
        const axes = Array.isArray(opts.axes) ? opts.axes : [];
        if (axes.length < 3) {
            return bar(el, { items: axes, horizontal: true, max: opts.max || 100, unit: '%', color: opts.color });
        }

        const n = axes.length;
        const cx = 130;
        const cy = 112;
        const maxR = 72;
        const maxVal = Math.max(1, Number(opts.max || 100));
        const color = opts.color || 'var(--primary)';

        let rings = '';
        [0.33, 0.66, 1].forEach((scale) => {
            const pts = [];
            for (let i = 0; i < n; i++) {
                const a = -Math.PI / 2 + (i * 2 * Math.PI) / n;
                pts.push(`${(cx + Math.cos(a) * maxR * scale).toFixed(1)},${(cy + Math.sin(a) * maxR * scale).toFixed(1)}`);
            }
            rings += `<polygon points="${pts.join(' ')}" fill="none" stroke="var(--border)" stroke-width="1" />`;
        });

        let spokes = '';
        const dataPts = [];
        const nodes = [];
        for (let i = 0; i < n; i++) {
            const a = -Math.PI / 2 + (i * 2 * Math.PI) / n;
            const ox = cx + Math.cos(a) * maxR;
            const oy = cy + Math.sin(a) * maxR;
            spokes += `<line x1="${cx}" y1="${cy}" x2="${ox.toFixed(1)}" y2="${oy.toFixed(1)}" stroke="var(--border)" stroke-width="1" />`;

            const v = Math.max(0, Math.min(maxVal, Number(axes[i].value || 0)));
            const ratio = Math.max(0.08, v / maxVal);
            const dx = cx + Math.cos(a) * maxR * ratio;
            const dy = cy + Math.sin(a) * maxR * ratio;
            dataPts.push(`${dx.toFixed(1)},${dy.toFixed(1)}`);

            const lx = cx + Math.cos(a) * (maxR + 18);
            const ly = cy + Math.sin(a) * (maxR + 14);
            nodes.push(`
                <circle cx="${dx.toFixed(1)}" cy="${dy.toFixed(1)}" r="4" fill="${esc(color)}" data-tip="<strong>${esc(axes[i].title || axes[i].label)}</strong>: ${v}%" style="cursor:pointer" />
                <text x="${lx.toFixed(1)}" y="${ly.toFixed(1)}" text-anchor="middle" fill="var(--text-muted)" font-size="9" font-weight="700">${esc(String(axes[i].label).slice(0, 10))}</text>
            `);
        }

        el.innerHTML = `
            <svg viewBox="0 0 260 224" class="nis-svg-chart" role="img" aria-label="Mastery radar chart">
                ${rings}
                ${spokes}
                <polygon points="${dataPts.join(' ')}" fill="${esc(color)}" fill-opacity="0.22" stroke="${esc(color)}" stroke-width="2.2" />
                ${nodes.join('')}
            </svg>
        `;
        bindTooltips(el);
    }

    return { radialGauge, donut, bar, area, radar };
})();
