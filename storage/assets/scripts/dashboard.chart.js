(() => {
    'use strict';

    const root = document.getElementById('dashboard-root');
    if (!root) return;

    const NS = 'http://www.w3.org/2000/svg';
    const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
    let uid = 0;

    const svg = (name, attrs = {}, parent = null) => {
        const node = document.createElementNS(NS, name);
        Object.entries(attrs).forEach(([key, value]) => node.setAttribute(key, String(value)));
        if (parent) parent.appendChild(node);
        return node;
    };

    const parse = (value, fallback) => {
        try {
            const data = JSON.parse(value || '');
            return data ?? fallback;
        } catch (error) {
            console.error('[dashboard] Invalid chart data', error);
            return fallback;
        }
    };

    // Courbe lissée (Catmull-Rom -> Bézier), bornée pour ne pas passer sous la ligne de base.
    const smoothPath = (points, floorY) => {
        if (points.length === 0) return '';
        if (points.length === 1) return `M${points[0].x},${points[0].y}`;
        let d = `M${points[0].x},${points[0].y}`;
        for (let i = 0; i < points.length - 1; i++) {
            const p0 = points[i - 1] || points[i];
            const p1 = points[i];
            const p2 = points[i + 1];
            const p3 = points[i + 2] || p2;
            const t = 0.18;
            const c1y = Math.min(floorY, p1.y + (p2.y - p0.y) * t);
            const c2y = Math.min(floorY, p2.y - (p3.y - p1.y) * t);
            d += ` C${p1.x + (p2.x - p0.x) * t},${c1y} ${p2.x - (p3.x - p1.x) * t},${c2y} ${p2.x},${p2.y}`;
        }
        return d;
    };

    const niceMax = (value) => {
        if (value <= 4) return 4;
        const pow = 10 ** Math.floor(Math.log10(value));
        const n = value / pow;
        return (n <= 2 ? 2 : n <= 5 ? 5 : 10) * pow;
    };

    const animateLine = (path) => {
        if (reduceMotion) return;
        const length = path.getTotalLength?.() ?? 0;
        if (!length) return;
        path.style.strokeDasharray = String(length);
        path.style.strokeDashoffset = String(length);
        path.getBoundingClientRect();
        path.style.transition = 'stroke-dashoffset 1.1s cubic-bezier(.4,0,.2,1)';
        path.style.strokeDashoffset = '0';
    };

    /* ---------- Sparkline ---------- */
    const drawSparkline = (host) => {
        const values = parse(host.dataset.values, []).map(Number);
        if (values.length < 2) return;
        const w = 200, h = 40, pad = 3;
        const max = Math.max(1, ...values);
        const points = values.map((v, i) => ({
            x: pad + (i * (w - pad * 2)) / (values.length - 1),
            y: h - pad - (v / max) * (h - pad * 2),
        }));
        const id = `spark-${++uid}`;
        const el = svg('svg', {viewBox: `0 0 ${w} ${h}`, preserveAspectRatio: 'none', class: 'h-full w-full', role: 'presentation'});
        const defs = svg('defs', {}, el);
        const grad = svg('linearGradient', {id, x1: 0, y1: 0, x2: 0, y2: 1}, defs);
        svg('stop', {offset: '0%', 'stop-color': 'currentColor', 'stop-opacity': 0.35}, grad);
        svg('stop', {offset: '100%', 'stop-color': 'currentColor', 'stop-opacity': 0}, grad);
        const line = smoothPath(points, h);
        svg('path', {d: `${line} L${points.at(-1).x},${h} L${points[0].x},${h} Z`, fill: `url(#${id})`}, el);
        const stroke = svg('path', {d: line, fill: 'none', stroke: 'currentColor', 'stroke-width': 2, 'stroke-linecap': 'round', 'vector-effect': 'non-scaling-stroke'}, el);
        host.replaceChildren(el);
        animateLine(stroke);
    };

    /* ---------- Courbe d'aires interactive ---------- */
    const drawArea = (host, days) => {
        const W = 700, H = 280, L = 34, R = 14, T = 16, B = 30;
        const innerW = W - L - R, innerH = H - T - B;
        const values = days.map((d) => Number(d.orders) || 0);
        const max = niceMax(Math.max(...values, 0));
        const x = (i) => L + (days.length === 1 ? innerW / 2 : (i * innerW) / (days.length - 1));
        const y = (v) => T + innerH - (v / max) * innerH;
        const points = values.map((v, i) => ({x: x(i), y: y(v)}));
        const id = `area-${++uid}`;

        const el = svg('svg', {viewBox: `0 0 ${W} ${H}`, class: 'block h-auto w-full overflow-visible', role: 'img', 'aria-label': 'Courbe des commandes quotidiennes'});
        const defs = svg('defs', {}, el);
        const grad = svg('linearGradient', {id, x1: 0, y1: 0, x2: 0, y2: 1}, defs);
        svg('stop', {offset: '0%', 'stop-color': '#0ea5e9', 'stop-opacity': 0.45}, grad);
        svg('stop', {offset: '100%', 'stop-color': '#0ea5e9', 'stop-opacity': 0}, grad);
        const stroke = svg('linearGradient', {id: `${id}-s`, x1: 0, y1: 0, x2: 1, y2: 0}, defs);
        svg('stop', {offset: '0%', 'stop-color': '#0ea5e9'}, stroke);
        svg('stop', {offset: '100%', 'stop-color': '#14b8a6'}, stroke);

        // Grille + axe Y
        for (let i = 0; i <= 4; i++) {
            const value = (max / 4) * i;
            const gy = y(value);
            svg('line', {x1: L, x2: W - R, y1: gy, y2: gy, stroke: 'currentColor', 'stroke-opacity': i === 0 ? 0.35 : 0.15, 'stroke-dasharray': i === 0 ? '' : '4 6'}, el);
            const label = svg('text', {x: L - 8, y: gy + 4, 'text-anchor': 'end', 'font-size': 11, fill: 'currentColor'}, el);
            label.textContent = Number.isInteger(value) ? String(value) : value.toFixed(1);
        }
        // Axe X
        days.forEach((day, i) => {
            const label = svg('text', {x: x(i), y: H - 8, 'text-anchor': 'middle', 'font-size': 11, fill: 'currentColor'}, el);
            label.textContent = day.label;
        });

        const line = smoothPath(points, T + innerH);
        svg('path', {d: `${line} L${points.at(-1).x},${T + innerH} L${points[0].x},${T + innerH} Z`, fill: `url(#${id})`}, el);
        const path = svg('path', {d: line, fill: 'none', stroke: `url(#${id}-s)`, 'stroke-width': 3.5, 'stroke-linecap': 'round', 'stroke-linejoin': 'round'}, el);

        // Points
        const peak = Math.max(...values);
        const peakIndex = values.indexOf(peak);
        const dots = points.map((p, i) => {
            const g = svg('g', {}, el);
            const isPeak = peak > 0 && i === peakIndex;
            if (isPeak) {
                svg('circle', {cx: p.x, cy: p.y, r: 11, fill: '#14b8a6', 'fill-opacity': 0.18}, g);
                const badge = svg('text', {x: p.x, y: p.y - 16, 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 700, fill: '#0d9488'}, g);
                badge.textContent = `Pic : ${peak}`;
            }
            svg('circle', {cx: p.x, cy: p.y, r: isPeak ? 6 : 4.5, fill: '#fff', stroke: isPeak ? '#14b8a6' : '#0ea5e9', 'stroke-width': 2.5}, g);
            return g;
        });

        // Interaction
        const guide = svg('line', {y1: T, y2: T + innerH, stroke: '#0ea5e9', 'stroke-opacity': 0.5, 'stroke-dasharray': '3 4', opacity: 0}, el);
        const halo = svg('circle', {r: 9, fill: '#0ea5e9', 'fill-opacity': 0.2, opacity: 0}, el);
        const hit = svg('rect', {x: L, y: T, width: innerW, height: innerH, fill: 'transparent', tabindex: 0}, el);

        const tip = document.createElement('div');
        tip.className = 'pointer-events-none absolute z-20 hidden min-w-[9rem] -translate-x-1/2 -translate-y-full rounded-xl bg-gray-900 px-3 py-2 text-xs text-white shadow-xl dark:bg-gray-700';
        host.replaceChildren(el, tip);

        const show = (i) => {
            const p = points[i];
            guide.setAttribute('x1', p.x); guide.setAttribute('x2', p.x); guide.setAttribute('opacity', 1);
            halo.setAttribute('cx', p.x); halo.setAttribute('cy', p.y); halo.setAttribute('opacity', 1);
            const day = days[i];
            const revenue = Array.isArray(day.revenue) && day.revenue.length ? day.revenue.join(' · ') : '';
            tip.replaceChildren();
            const title = document.createElement('p'); title.className = 'font-semibold'; title.textContent = `${day.label} — ${day.orders} commande(s)`;
            tip.appendChild(title);
            if (revenue) { const r = document.createElement('p'); r.className = 'mt-0.5 text-gray-300'; r.textContent = revenue; tip.appendChild(r); }
            tip.classList.remove('hidden');
            const box = el.getBoundingClientRect();
            tip.style.left = `${(p.x / W) * box.width}px`;
            tip.style.top = `${(p.y / H) * box.height - 12}px`;
        };
        const hide = () => { guide.setAttribute('opacity', 0); halo.setAttribute('opacity', 0); tip.classList.add('hidden'); };
        const nearest = (event) => {
            const box = el.getBoundingClientRect();
            const px = ((event.clientX - box.left) / box.width) * W;
            return points.reduce((best, p, i) => (Math.abs(p.x - px) < Math.abs(points[best].x - px) ? i : best), 0);
        };
        hit.addEventListener('pointermove', (e) => show(nearest(e)));
        hit.addEventListener('pointerleave', hide);
        let cursor = days.length - 1;
        hit.addEventListener('focus', () => show(cursor));
        hit.addEventListener('blur', hide);
        hit.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowRight') cursor = Math.min(days.length - 1, cursor + 1);
            else if (e.key === 'ArrowLeft') cursor = Math.max(0, cursor - 1);
            else return;
            e.preventDefault();
            show(cursor);
        });

        animateLine(path);
        if (!reduceMotion) dots.forEach((g, i) => { g.style.opacity = '0'; g.style.transition = `opacity .4s ease ${0.7 + i * 0.07}s`; requestAnimationFrame(() => (g.style.opacity = '1')); });
    };

    const fillStats = (section, days) => {
        const set = (key, value) => { const n = section.querySelector(`[data-stat="${key}"]`); if (n) n.textContent = value; };
        const values = days.map((d) => Number(d.orders) || 0);
        const total = values.reduce((a, b) => a + b, 0);
        const bestIndex = values.indexOf(Math.max(...values));
        set('total', total);
        set('avg', (total / Math.max(1, values.length)).toLocaleString('fr-FR', {maximumFractionDigits: 1}));
        set('best', total === 0 ? '–' : `${days[bestIndex].label} (${values[bestIndex]})`);
        set('today', values.at(-1) ?? 0);
        const trend = section.querySelector('[data-stat="trend"]');
        if (trend && values.length >= 2) {
            const diff = values.at(-1) - values.at(-2);
            trend.textContent = diff === 0 ? '=' : `${diff > 0 ? '▲ +' : '▼ '}${diff}`;
            trend.className = `text-xs font-semibold ${diff > 0 ? 'text-emerald-500' : diff < 0 ? 'text-red-500' : 'text-gray-400'}`;
        }
    };

    /* ---------- Donut ---------- */
    const drawDonut = (host) => {
        const items = parse(host.dataset.items, []).map((i) => ({...i, value: Math.max(0, Number(i.value) || 0)}));
        const total = items.reduce((sum, i) => sum + i.value, 0);
        const size = 160, r = 60, c = 2 * Math.PI * r;

        const wrap = document.createElement('div');
        wrap.className = 'relative h-40 w-40 shrink-0';
        const el = svg('svg', {viewBox: `0 0 ${size} ${size}`, class: 'h-full w-full -rotate-90', role: 'img', 'aria-label': 'Répartition du catalogue'}, wrap);
        svg('circle', {cx: size / 2, cy: size / 2, r, fill: 'none', stroke: 'currentColor', 'stroke-opacity': 0.1, 'stroke-width': 18}, el);

        let offset = 0;
        items.forEach((item, index) => {
            if (!total || !item.value) return;
            const len = (item.value / total) * c;
            const gap = items.filter((i) => i.value).length > 1 ? 4 : 0;
            const seg = svg('circle', {
                cx: size / 2, cy: size / 2, r, fill: 'none', stroke: item.color, 'stroke-width': 18, 'stroke-linecap': 'round',
                'stroke-dasharray': `${Math.max(0, len - gap)} ${c}`, 'stroke-dashoffset': -offset,
            }, el);
            if (!reduceMotion) {
                seg.style.opacity = '0';
                seg.style.transition = `opacity .5s ease ${index * 0.15}s`;
                requestAnimationFrame(() => (seg.style.opacity = '1'));
            }
            offset += len;
        });

        const center = document.createElement('div');
        center.className = 'absolute inset-0 flex flex-col items-center justify-center';
        center.innerHTML = '<span class="text-2xl font-extrabold text-gray-900 dark:text-white"></span><span class="text-[11px] text-gray-500 dark:text-gray-400">éléments</span>';
        center.firstChild.textContent = total.toLocaleString('fr-FR');
        wrap.appendChild(center);

        const legend = document.createElement('ul');
        legend.className = 'w-full space-y-2.5 text-sm';
        items.forEach((item) => {
            const li = document.createElement('li');
            li.className = 'flex items-center justify-between gap-3';
            const left = document.createElement('span');
            left.className = 'flex items-center gap-2 text-gray-600 dark:text-gray-300';
            const dot = document.createElement('span');
            dot.className = 'h-2.5 w-2.5 rounded-full';
            dot.style.background = item.color;
            const label = document.createElement('span');
            label.textContent = item.label;
            left.append(dot, label);
            const right = document.createElement('span');
            right.className = 'font-semibold text-gray-900 dark:text-white';
            right.textContent = `${item.value.toLocaleString('fr-FR')}${total ? ` · ${Math.round((item.value / total) * 100)}%` : ''}`;
            li.append(left, right);
            legend.appendChild(li);
        });

        host.replaceChildren(wrap, legend);
    };

    /* ---------- Histogramme interactif ---------- */
    const drawBars = (host, days) => {
        const W = 700, H = 280, L = 34, R = 14, T = 24, B = 30;
        const innerW = W - L - R, innerH = H - T - B;
        const values = days.map((d) => Number(d.orders) || 0);
        const max = niceMax(Math.max(...values, 0));
        const slot = innerW / days.length;
        const barW = Math.min(56, slot * 0.58);
        const id = `bars-${++uid}`;
        const peak = Math.max(...values);

        const el = svg('svg', {viewBox: `0 0 ${W} ${H}`, class: 'block h-auto w-full overflow-visible', role: 'img', 'aria-label': 'Histogramme des commandes quotidiennes'});
        const defs = svg('defs', {}, el);
        const grad = svg('linearGradient', {id, x1: 0, y1: 0, x2: 0, y2: 1}, defs);
        svg('stop', {offset: '0%', 'stop-color': '#14b8a6'}, grad);
        svg('stop', {offset: '100%', 'stop-color': '#0ea5e9'}, grad);

        for (let i = 0; i <= 4; i++) {
            const value = (max / 4) * i;
            const gy = T + innerH - (value / max) * innerH;
            svg('line', {x1: L, x2: W - R, y1: gy, y2: gy, stroke: 'currentColor', 'stroke-opacity': i === 0 ? 0.35 : 0.15, 'stroke-dasharray': i === 0 ? '' : '4 6'}, el);
            const label = svg('text', {x: L - 8, y: gy + 4, 'text-anchor': 'end', 'font-size': 11, fill: 'currentColor'}, el);
            label.textContent = Number.isInteger(value) ? String(value) : value.toFixed(1);
        }

        const tip = document.createElement('div');
        tip.className = 'pointer-events-none absolute z-20 hidden min-w-[9rem] -translate-x-1/2 -translate-y-full rounded-xl bg-slate-900 px-3 py-2 text-xs text-white shadow-xl dark:bg-slate-700';

        const bars = days.map((day, i) => {
            const cx = L + slot * i + slot / 2;
            const h = Math.max(values[i] > 0 ? 4 : 0, (values[i] / max) * innerH);
            const y = T + innerH - h;
            const g = svg('g', {tabindex: 0, role: 'img', 'aria-label': `${day.label} : ${values[i]} commande(s)`, class: 'outline-none'}, el);
            svg('rect', {x: cx - slot / 2, y: T, width: slot, height: innerH, fill: 'transparent'}, g);
            const bar = svg('rect', {x: cx - barW / 2, y, width: barW, height: h, rx: 8, fill: `url(#${id})`, opacity: peak > 0 && values[i] === peak ? 1 : 0.72}, g);
            bar.style.transition = 'opacity .2s ease';
            if (!reduceMotion) {
                bar.style.transformOrigin = `${cx}px ${T + innerH}px`;
                bar.style.transform = 'scaleY(0)';
                bar.style.transition = `transform .7s cubic-bezier(.2,.8,.2,1) ${i * 0.06}s, opacity .2s ease`;
                requestAnimationFrame(() => (bar.style.transform = 'scaleY(1)'));
            }
            const val = svg('text', {x: cx, y: y - 7, 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 700, fill: 'currentColor'}, g);
            val.textContent = String(values[i]);
            const lab = svg('text', {x: cx, y: H - 8, 'text-anchor': 'middle', 'font-size': 11, fill: 'currentColor'}, el);
            lab.textContent = day.label;

            const show = () => {
                bars.forEach((b) => b.setAttribute('opacity', 0.45));
                bar.setAttribute('opacity', 1);
                const revenue = Array.isArray(day.revenue) && day.revenue.length ? day.revenue.join(' · ') : '';
                tip.replaceChildren();
                const title = document.createElement('p'); title.className = 'font-semibold'; title.textContent = `${day.label} — ${values[i]} commande(s)`;
                tip.appendChild(title);
                if (revenue) { const r = document.createElement('p'); r.className = 'mt-0.5 text-slate-300'; r.textContent = revenue; tip.appendChild(r); }
                tip.classList.remove('hidden');
                const box = el.getBoundingClientRect();
                tip.style.left = `${(cx / W) * box.width}px`;
                tip.style.top = `${(y / H) * box.height - 22}px`;
            };
            const hide = () => {
                bars.forEach((b, k) => b.setAttribute('opacity', peak > 0 && values[k] === peak ? 1 : 0.72));
                tip.classList.add('hidden');
            };
            g.addEventListener('pointerenter', show);
            g.addEventListener('pointerleave', hide);
            g.addEventListener('focus', show);
            g.addEventListener('blur', hide);
            return bar;
        });

        host.replaceChildren(el, tip);
    };

    /* ---------- Compteurs animés ---------- */
    const countUp = (node) => {
        const target = Number(node.dataset.count);
        if (!Number.isFinite(target)) return;
        const format = (v) => Math.round(v).toLocaleString('fr-FR');
        if (reduceMotion || target === 0) { node.textContent = format(target); return; }
        const start = performance.now(), duration = 900;
        const tick = (now) => {
            const t = Math.min(1, (now - start) / duration);
            node.textContent = format(target * (1 - (1 - t) ** 3));
            if (t < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    };

    /* ---------- Montage ---------- */
    root.querySelectorAll('[data-count]').forEach(countUp);
    root.querySelectorAll('[data-chart="sparkline"]').forEach(drawSparkline);
    root.querySelectorAll('[data-chart="donut"]').forEach(drawDonut);

    const sales = root.querySelector('#dashboard-sales');
    if (sales) {
        const days = parse(sales.dataset.orders, []);
        if (Array.isArray(days) && days.length) {
            fillStats(sales, days);
            const host = sales.querySelector('[data-chart="area"]');
            const buttons = [...sales.querySelectorAll('[data-chart-mode]')];
            const activeCls = ['bg-white', 'text-slate-900', 'shadow', 'dark:bg-slate-700', 'dark:text-white'];
            const idleCls = ['text-slate-500', 'dark:text-slate-400'];
            const setMode = (mode) => {
                if (!host) return;
                (mode === 'bars' ? drawBars : drawArea)(host, days);
                buttons.forEach((b) => {
                    const on = b.dataset.chartMode === mode;
                    b.setAttribute('aria-pressed', String(on));
                    b.classList.remove(...(on ? idleCls : activeCls));
                    b.classList.add(...(on ? activeCls : idleCls));
                });
            };
            buttons.forEach((b) => b.addEventListener('click', () => setMode(b.dataset.chartMode)));
            setMode('area');
        }
    }
})();