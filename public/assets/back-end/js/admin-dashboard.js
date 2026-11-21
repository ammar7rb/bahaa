/* Admin dashboard: animated SVG charts, count-up numbers and personal shortcuts.
   No dependencies. Runs on a full load and again after every v2 pjax swap. */
(function () {
    'use strict';
    var root = document.querySelector('.admin-dashboard');
    var dataEl = document.getElementById('admin-dashboard-data');
    if (!root || !dataEl || root.dataset.dashboardReady === '1') return;
    root.dataset.dashboardReady = '1';

    var data;
    try { data = JSON.parse(dataEl.textContent); } catch (e) { return; }
    var text = data.text || {};
    var NS = 'http://www.w3.org/2000/svg';
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var nf = new Intl.NumberFormat(data.locale === 'ar' ? 'ar-EG' : undefined);
    var shortDate = new Intl.DateTimeFormat(data.locale === 'ar' ? 'ar-EG' : undefined, {day: 'numeric', month: 'short'});
    var monthName = new Intl.DateTimeFormat(data.locale === 'ar' ? 'ar-EG' : undefined, {month: 'short'});
    var STATUS_COLORS = {pending: '#f59e0b', confirmed: '#3b82f6', processing: '#8b5cf6', out_for_delivery: '#06b6d4', delivered: '#10b981', canceled: '#94a3b8', returned: '#f97316', failed: '#ef4444'};
    var FALLBACK_COLORS = ['#2563eb', '#10b981', '#f59e0b', '#8b5cf6', '#06b6d4', '#ef4444', '#94a3b8'];

    function el(name, attrs, parent) {
        var node = document.createElementNS(NS, name);
        Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
        if (parent) parent.appendChild(node);
        return node;
    }
    function dateOf(value) { var p = String(value).split('-'); return new Date(+p[0], (+p[1] || 1) - 1, +p[2] || 1); }
    function niceMax(max) {
        if (max <= 4) return 4;
        var pow = Math.pow(10, Math.floor(Math.log10(max)));
        var n = max / pow;
        return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * pow;
    }
    function empty(body) {
        body.innerHTML = '';
        var p = document.createElement('p');
        p.className = 'admin-chart-empty';
        p.textContent = text.empty || '';
        body.appendChild(p);
    }
    function srTable(body, caption, headers, rows) {
        var table = document.createElement('table');
        table.className = 'visually-hidden';
        var cap = document.createElement('caption');
        cap.textContent = caption;
        table.appendChild(cap);
        var head = document.createElement('tr');
        headers.forEach(function (h) { var th = document.createElement('th'); th.scope = 'col'; th.textContent = h; head.appendChild(th); });
        table.appendChild(head);
        rows.forEach(function (r) {
            var tr = document.createElement('tr');
            r.forEach(function (c) { var td = document.createElement('td'); td.textContent = c; tr.appendChild(td); });
            table.appendChild(tr);
        });
        body.appendChild(table);
    }
    function tooltipFor(body) {
        var tip = document.createElement('div');
        tip.className = 'admin-chart-tip';
        tip.hidden = true;
        body.appendChild(tip);
        return {
            show: function (html, x, y) {
                tip.textContent = html;
                tip.hidden = false;
                var w = body.clientWidth;
                tip.style.left = Math.max(4, Math.min(w - tip.offsetWidth - 4, x - tip.offsetWidth / 2)) + 'px';
                tip.style.top = Math.max(0, y - tip.offsetHeight - 10) + 'px';
            },
            hide: function () { tip.hidden = true; }
        };
    }

    /* ---- line / area ---- */
    function drawLine(card, series, seriesLabel) {
        var body = card.querySelector('[data-chart-body]');
        var values = series.values || [];
        var labels = series.labels || [];
        if (!values.length || !values.some(function (v) { return v > 0; })) return empty(body);
        body.innerHTML = '';
        var wide = card.classList.contains('is-wide');
        var W = wide ? 600 : 320, H = wide ? 220 : 200, L = 38, R = 12, T = 14, B = 28;
        var max = niceMax(Math.max.apply(null, values));
        var svg = el('svg', {viewBox: '0 0 ' + W + ' ' + H, 'aria-hidden': 'true', class: 'admin-chart-svg'}, body);
        var id = 'adm-area-' + card.dataset.chartKey;
        var defs = el('defs', {}, svg);
        var grad = el('linearGradient', {id: id, x1: 0, y1: 0, x2: 0, y2: 1}, defs);
        el('stop', {offset: '0%', 'stop-color': 'var(--chart-a)', 'stop-opacity': '.35'}, grad);
        el('stop', {offset: '100%', 'stop-color': 'var(--chart-a)', 'stop-opacity': '0'}, grad);
        for (var g = 0; g <= 4; g++) {
            var y = T + (H - T - B) * g / 4;
            el('line', {x1: L, x2: W - R, y1: y, y2: y, class: 'admin-chart-grid'}, svg);
            var t = el('text', {x: L - 6, y: y + 4, class: 'admin-chart-axis', 'text-anchor': 'end'}, svg);
            t.textContent = nf.format(Math.round(max * (4 - g) / 4));
        }
        var step = (W - L - R) / Math.max(1, values.length - 1);
        var pts = values.map(function (v, i) { return [L + step * i, T + (H - T - B) * (1 - v / max)]; });
        var d = pts.map(function (p, i) {
            if (i === 0) return 'M' + p[0] + ' ' + p[1];
            var prev = pts[i - 1], cx = (prev[0] + p[0]) / 2;
            return 'C' + cx + ' ' + prev[1] + ' ' + cx + ' ' + p[1] + ' ' + p[0] + ' ' + p[1];
        }).join(' ');
        var area = el('path', {d: d + ' L' + pts[pts.length - 1][0] + ' ' + (H - B) + ' L' + L + ' ' + (H - B) + ' Z', fill: 'url(#' + id + ')', class: 'admin-chart-area'}, svg);
        var line = el('path', {d: d, class: 'admin-chart-line', pathLength: 1, fill: 'none'}, svg);
        var ticks = [0, Math.floor((values.length - 1) / 2), values.length - 1];
        ticks.forEach(function (i) {
            var tx = el('text', {x: pts[i][0], y: H - 8, class: 'admin-chart-axis', 'text-anchor': i === 0 ? 'start' : i === values.length - 1 ? 'end' : 'middle'}, svg);
            tx.textContent = shortDate.format(dateOf(labels[i]));
        });
        var tip = tooltipFor(body);
        var dot = el('circle', {r: 5, class: 'admin-chart-dot', visibility: 'hidden'}, svg);
        var hit = el('rect', {x: L, y: T, width: W - L - R, height: H - T - B, fill: 'transparent'}, svg);
        function move(evt) {
            var box = svg.getBoundingClientRect();
            var px = ((evt.clientX - box.left) / box.width) * W;
            var i = Math.max(0, Math.min(values.length - 1, Math.round((px - L) / step)));
            dot.setAttribute('cx', pts[i][0]);
            dot.setAttribute('cy', pts[i][1]);
            dot.setAttribute('visibility', 'visible');
            tip.show(shortDate.format(dateOf(labels[i])) + ' · ' + nf.format(values[i]) + ' ' + seriesLabel, (pts[i][0] / W) * box.width, (pts[i][1] / H) * box.height);
        }
        hit.addEventListener('pointermove', move);
        hit.addEventListener('pointerleave', function () { dot.setAttribute('visibility', 'hidden'); tip.hide(); });
        srTable(body, card.querySelector('h3').textContent, [seriesLabel], labels.map(function (l, i) { return [shortDate.format(dateOf(l)) + ': ' + nf.format(values[i])]; }));
        return function play() {
            if (reduce) return;
            line.style.strokeDasharray = '1';
            line.style.strokeDashoffset = '1';
            area.style.opacity = '0';
            line.getBoundingClientRect();
            line.style.transition = 'stroke-dashoffset 1.2s cubic-bezier(.22,.8,.3,1)';
            area.style.transition = 'opacity .9s ease .5s';
            line.style.strokeDashoffset = '0';
            area.style.opacity = '1';
        };
    }

    /* ---- donut ---- */
    function drawDonut(card, series) {
        var body = card.querySelector('[data-chart-body]');
        var keys = Object.keys(series || {}).filter(function (k) { return series[k] > 0; });
        var total = keys.reduce(function (s, k) { return s + series[k]; }, 0);
        if (!total) return empty(body);
        body.innerHTML = '';
        body.classList.add('is-donut');
        var size = 160, r = 60, c = 2 * Math.PI * r;
        var svg = el('svg', {viewBox: '0 0 ' + size + ' ' + size, 'aria-hidden': 'true', class: 'admin-chart-donut'}, body);
        el('circle', {cx: size / 2, cy: size / 2, r: r, fill: 'none', class: 'admin-chart-track', 'stroke-width': 22}, svg);
        var legend = document.createElement('ul');
        legend.className = 'admin-chart-legend';
        var offset = 0, arcs = [];
        keys.forEach(function (k, i) {
            var share = series[k] / total, len = share * c;
            var color = STATUS_COLORS[k] || FALLBACK_COLORS[i % FALLBACK_COLORS.length];
            var arc = el('circle', {cx: size / 2, cy: size / 2, r: r, fill: 'none', stroke: color, 'stroke-width': 22, transform: 'rotate(-90 ' + size / 2 + ' ' + size / 2 + ')', class: 'admin-chart-arc'}, svg);
            arc.dataset.len = Math.max(0, len - 1.5);
            arc.dataset.offset = offset;
            arc.dataset.c = c;
            arc.style.strokeDasharray = reduce ? (Math.max(0, len - 1.5) + ' ' + c) : ('0 ' + c);
            arc.style.strokeDashoffset = -offset;
            arcs.push(arc);
            offset += len;
            var li = document.createElement('li');
            var sw = document.createElement('i'); sw.style.background = color; li.appendChild(sw);
            var name = document.createElement('span'); name.textContent = (text.statuses && text.statuses[k]) || k; li.appendChild(name);
            var num = document.createElement('b'); num.textContent = nf.format(series[k]); li.appendChild(num);
            legend.appendChild(li);
        });
        var center = el('text', {x: size / 2, y: size / 2 + 6, 'text-anchor': 'middle', class: 'admin-chart-center'}, svg);
        center.textContent = nf.format(total);
        body.appendChild(legend);
        return function play() {
            if (reduce) return;
            arcs.forEach(function (arc, i) {
                arc.style.transition = 'stroke-dasharray .9s cubic-bezier(.22,.8,.3,1) ' + (i * 90) + 'ms';
                arc.getBoundingClientRect();
                arc.style.strokeDasharray = arc.dataset.len + ' ' + arc.dataset.c;
            });
        };
    }

    /* ---- grouped bars ---- */
    function drawBars(card, series) {
        var body = card.querySelector('[data-chart-body]');
        var labels = series.labels || [];
        var groups = [
            {key: 'customers', label: text.customers, cls: 'is-a'},
            {key: 'vendors', label: text.vendors, cls: 'is-b'}
        ];
        var all = [].concat(series.customers || [], series.vendors || []);
        if (!labels.length || !all.some(function (v) { return v > 0; })) return empty(body);
        body.innerHTML = '';
        var W = 600, H = 220, L = 38, R = 12, T = 14, B = 28;
        var max = niceMax(Math.max.apply(null, all));
        var svg = el('svg', {viewBox: '0 0 ' + W + ' ' + H, 'aria-hidden': 'true', class: 'admin-chart-svg'}, body);
        for (var g = 0; g <= 4; g++) {
            var y = T + (H - T - B) * g / 4;
            el('line', {x1: L, x2: W - R, y1: y, y2: y, class: 'admin-chart-grid'}, svg);
            var t = el('text', {x: L - 6, y: y + 4, class: 'admin-chart-axis', 'text-anchor': 'end'}, svg);
            t.textContent = nf.format(Math.round(max * (4 - g) / 4));
        }
        var slot = (W - L - R) / labels.length, bw = Math.min(26, slot / 3);
        var tip = tooltipFor(body);
        var bars = [];
        labels.forEach(function (lab, i) {
            var cx = L + slot * i + slot / 2;
            var tx = el('text', {x: cx, y: H - 8, class: 'admin-chart-axis', 'text-anchor': 'middle'}, svg);
            tx.textContent = monthName.format(dateOf(lab + '-01'));
            groups.forEach(function (grp, gi) {
                var v = (series[grp.key] || [])[i] || 0;
                var h = (H - T - B) * v / max;
                var x = cx + (gi === 0 ? -bw - 2 : 2);
                var bar = el('rect', {x: x, y: H - B - h, width: bw, height: Math.max(h, v ? 2 : 0), rx: 4, class: 'admin-chart-bar ' + grp.cls}, svg);
                bar.style.transformOrigin = x + bw / 2 + 'px ' + (H - B) + 'px';
                if (!reduce) bar.style.transform = 'scaleY(0)';
                bar.addEventListener('pointermove', function () {
                    var box = svg.getBoundingClientRect();
                    tip.show(grp.label + ' · ' + monthName.format(dateOf(lab + '-01')) + ': ' + nf.format(v), ((x + bw / 2) / W) * box.width, ((H - B - h) / H) * box.height);
                });
                bar.addEventListener('pointerleave', function () { tip.hide(); });
                bars.push(bar);
            });
        });
        var legend = document.createElement('ul');
        legend.className = 'admin-chart-legend is-inline';
        groups.forEach(function (grp) {
            var li = document.createElement('li');
            var sw = document.createElement('i'); sw.className = grp.cls; li.appendChild(sw);
            var name = document.createElement('span'); name.textContent = grp.label; li.appendChild(name);
            legend.appendChild(li);
        });
        body.appendChild(legend);
        srTable(body, card.querySelector('h3').textContent, [''].concat(groups.map(function (g) { return g.label; })), labels.map(function (l, i) { return [l, nf.format((series.customers || [])[i] || 0), nf.format((series.vendors || [])[i] || 0)]; }));
        return function play() {
            if (reduce) return;
            bars.forEach(function (bar, i) {
                bar.style.transition = 'transform .7s cubic-bezier(.22,.8,.3,1) ' + (i * 45) + 'ms';
                bar.getBoundingClientRect();
                bar.style.transform = 'scaleY(1)';
            });
        };
    }

    /* ---- mount charts, play when scrolled into view ---- */
    var charts = data.charts || {};
    root.querySelectorAll('[data-chart]').forEach(function (card) {
        var key = card.dataset.chartKey, kind = card.dataset.chart, play;
        if (kind === 'line') play = drawLine(card, charts[key] || {}, card.dataset.seriesLabel || '');
        else if (kind === 'donut') play = drawDonut(card, charts[key] || {});
        else if (kind === 'bars') play = drawBars(card, charts[key] || {});
        if (typeof play !== 'function') return;
        if ('IntersectionObserver' in window && !reduce) {
            var io = new IntersectionObserver(function (entries) {
                if (entries[0].isIntersecting) { io.disconnect(); play(); }
            }, {threshold: .25});
            io.observe(card);
        } else { play(); }
    });

    /* ---- count-up for the summary numbers ---- */
    if (!reduce) {
        root.querySelectorAll('.admin-summary-card strong[data-count]').forEach(function (node) {
            var target = parseInt(node.dataset.count, 10);
            if (!isFinite(target) || target < 1) return;
            var start = performance.now(), duration = Math.min(1100, 400 + Math.log10(target + 1) * 160);
            (function tick(now) {
                var p = Math.min(1, (now - start) / duration);
                node.textContent = nf.format(Math.round(target * (1 - Math.pow(1 - p, 3))));
                if (p < 1) requestAnimationFrame(tick); else node.textContent = nf.format(target);
            })(start);
        });
    }

    /* ---- live summary: refresh the tiles every 20s while the page is visible ---- */
    if (data.summaryUrl && window.fetch) {
        var POLL = 20000;
        var timer = null;
        var animateTo = function (node, from, to) {
            if (reduce || from === to) { node.textContent = nf.format(to); return; }
            var start = performance.now();
            (function step(now) {
                var p = Math.min(1, (now - start) / 600);
                node.textContent = nf.format(Math.round(from + (to - from) * (1 - Math.pow(1 - p, 3))));
                if (p < 1) requestAnimationFrame(step);
            })(start);
        };
        var refresh = function () {
            if (!document.body.contains(root)) { clearInterval(timer); return; }
            if (document.hidden) return;
            fetch(data.summaryUrl, {credentials: 'same-origin', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}})
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (payload) {
                    if (!payload || !payload.cards) return;
                    Object.keys(payload.cards).forEach(function (kind) {
                        var card = root.querySelector('.admin-summary-card[data-summary-kind="' + kind + '"]');
                        var node = card && card.querySelector('strong');
                        if (!node) return;
                        var value = payload.cards[kind];
                        if (typeof value === 'number') {
                            var old = parseInt(node.dataset.count, 10);
                            if (old === value) return;
                            node.dataset.count = String(value);
                            animateTo(node, isFinite(old) ? old : 0, value);
                            card.classList.remove('is-updated');
                            void card.offsetWidth;
                            card.classList.add('is-updated');
                        } else if (node.textContent !== value) {
                            node.textContent = value;
                        }
                    });
                })
                .catch(function () {});
        };
        timer = setInterval(refresh, POLL);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
    }

    /* ---- shortcuts (stored per admin, in this browser) ---- */
    var box = root.querySelector('[data-admin-shortcuts]');
    if (!box) return;
    var list = box.querySelector('[data-shortcuts-list]');
    var emptyNote = box.querySelector('[data-shortcuts-empty]');
    var dialog = box.querySelector('[data-shortcuts-dialog]');
    var options = box.querySelector('[data-shortcuts-options]');
    var search = box.querySelector('[data-shortcuts-search]');
    var KEY = 'sigma_admin_shortcuts:' + (data.adminId || 0);
    var LIMIT = 12;

    function safePath(href) {
        try {
            var u = new URL(href, window.location.origin);
            if (u.origin !== window.location.origin || !/^\/admin(\/|$)/.test(u.pathname)) return null;
            return u.pathname + u.search;
        } catch (e) { return null; }
    }
    function load() {
        try {
            var raw = JSON.parse(window.localStorage.getItem(KEY) || '[]');
            return (Array.isArray(raw) ? raw : []).map(function (s) {
                var p = s && safePath(s.href);
                return p ? {href: p, label: String(s.label || p).slice(0, 80)} : null;
            }).filter(Boolean).slice(0, LIMIT);
        } catch (e) { return []; }
    }
    function save(items) { try { window.localStorage.setItem(KEY, JSON.stringify(items)); } catch (e) {} }
    var items = load();

    function render() {
        list.innerHTML = '';
        items.forEach(function (item, index) {
            var li = document.createElement('li');
            var a = document.createElement('a');
            a.href = item.href;
            a.className = 'admin-shortcut-link';
            a.textContent = item.label;
            var rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'admin-shortcut-remove';
            rm.setAttribute('aria-label', item.label + ' ×');
            rm.innerHTML = '&times;';
            rm.addEventListener('click', function () { items.splice(index, 1); save(items); render(); });
            li.appendChild(a);
            li.appendChild(rm);
            list.appendChild(li);
        });
        emptyNote.hidden = items.length > 0;
    }

    function sidebarCandidates() {
        var seen = {}, out = [];
        document.querySelectorAll('#v2-ctxpanel .v2-ctx-section').forEach(function (section) {
            var group = (section.querySelector('.v2-ctx-title') || {}).textContent || '';
            section.querySelectorAll('a.v2-nav-item[href], a.v2-nav-child[href]').forEach(function (a) {
                if (a.closest('.v2-is-pinned') || a.closest('[data-v2-pinned]')) return;
                var path = safePath(a.getAttribute('href'));
                if (!path || seen[path]) return;
                var labelNode = a.querySelector('.v2-nav-label');
                var label = ((labelNode ? labelNode.textContent : a.textContent) || '').replace(/\s+/g, ' ').trim();
                if (!label) return;
                seen[path] = true;
                out.push({href: path, label: label, group: group.trim()});
            });
        });
        return out;
    }
    function renderOptions() {
        var q = search.value.trim().toLowerCase();
        options.innerHTML = '';
        var shown = 0, lastGroup = null;
        sidebarCandidates().forEach(function (c) {
            if (q && (c.label + ' ' + c.group).toLowerCase().indexOf(q) === -1) return;
            if (c.group !== lastGroup) {
                lastGroup = c.group;
                if (c.group) { var h = document.createElement('p'); h.className = 'admin-shortcuts-group'; h.textContent = c.group; options.appendChild(h); }
            }
            var added = items.some(function (s) { return s.href === c.href; });
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'admin-shortcuts-option' + (added ? ' is-added' : '');
            b.setAttribute('role', 'listitem');
            b.disabled = added;
            b.textContent = c.label;
            b.addEventListener('click', function () {
                if (items.length >= LIMIT) { announce(text.shortcut_limit); return; }
                items.push({href: c.href, label: c.label});
                save(items);
                render();
                renderOptions();
                announce(text.shortcut_added + ': ' + c.label);
            });
            options.appendChild(b);
            shown++;
        });
        if (!shown) { var p = document.createElement('p'); p.className = 'admin-shortcuts-none'; p.textContent = text.shortcut_none_found || ''; options.appendChild(p); }
    }
    var live = document.createElement('div');
    live.className = 'visually-hidden';
    live.setAttribute('aria-live', 'polite');
    box.appendChild(live);
    function announce(message) { live.textContent = ''; setTimeout(function () { live.textContent = message || ''; }, 30); }

    box.querySelector('[data-shortcuts-open]').addEventListener('click', function () {
        search.value = '';
        renderOptions();
        if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', '');
        search.focus();
    });
    search.addEventListener('input', renderOptions);
    dialog.addEventListener('click', function (evt) { if (evt.target === dialog) dialog.close(); });
    render();
})();
