/* تنبيه "طلب جديد": بطاقة صغيرة غير حاجبة.
 * - تظهر فورًا عند وصول طلب جديد (زيادة العدد).
 * - لو اتقفلت تلقائيًا من غير أي إجراء، تتكرر كل 10 دقائق طالما الطلبات لسه جديدة.
 * - لو المستخدم عمل أي إجراء (عرض / لاحقًا / إغلاق) متظهرش تاني لنفس الطلبات.
 * الحالة مشتركة بين كل التبويبات (localStorage) عشان البطاقة متتكررش في كل صفحة. */
(function () {
    'use strict';
    var KEY = 'sigma_new_order_alert_v2:' + (location.pathname.indexOf('/admin') === 0 ? 'admin' : 'vendor');
    var AUTO_HIDE_MS = 15000;
    var REMIND_MS = 10 * 60 * 1000;

    function readState() {
        try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; }
    }
    function writeState(state) {
        try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
    }

    function chime() {
        try {
            var Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) throw new Error('no audio');
            var ctx = new Ctx();
            var now = ctx.currentTime;
            [[880, 0], [1318.5, 0.16], [1760, 0.32]].forEach(function (n) {
                var osc = ctx.createOscillator();
                var gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.value = n[0];
                gain.gain.setValueAtTime(0.0001, now + n[1]);
                gain.gain.exponentialRampToValueAtTime(0.22, now + n[1] + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + n[1] + 0.55);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + n[1]);
                osc.stop(now + n[1] + 0.6);
            });
            setTimeout(function () { try { ctx.close(); } catch (e) {} }, 1500);
        } catch (e) {
            try { var a = document.getElementById('myAudio'); if (a) { a.currentTime = 0; a.play(); } } catch (e2) {}
        }
    }

    function styles() {
        if (document.getElementById('sigma-new-order-style')) return;
        var s = document.createElement('style');
        s.id = 'sigma-new-order-style';
        s.textContent = [
            '.sigma-noa{position:fixed;top:84px;inset-inline-start:20px;z-index:2050;width:min(360px,calc(100vw - 32px));',
            'display:flex;gap:14px;align-items:flex-start;padding:16px 16px 14px;border-radius:16px;background:#fff;color:#14233f;',
            'border:1px solid #dbe5f3;box-shadow:0 18px 44px rgba(16,42,90,.22);transform:translateY(-14px);opacity:0;',
            'transition:transform .28s ease,opacity .28s ease;direction:rtl;text-align:right;font-family:inherit}',
            '.sigma-noa.is-in{transform:none;opacity:1}',
            '.sigma-noa__icon{flex:0 0 46px;height:46px;border-radius:14px;display:grid;place-items:center;color:#fff;',
            'background:linear-gradient(135deg,#1b428a,#3b82f6)}',
            '.sigma-noa__icon svg{width:24px;height:24px}',
            '.sigma-noa.is-in .sigma-noa__icon{animation:sigma-noa-ring 1.2s ease .2s 2}',
            '@keyframes sigma-noa-ring{0%,100%{transform:rotate(0)}15%{transform:rotate(14deg)}30%{transform:rotate(-12deg)}45%{transform:rotate(8deg)}60%{transform:rotate(-6deg)}}',
            '.sigma-noa__body{flex:1;min-width:0}',
            '.sigma-noa__title{margin:0 0 2px;font-size:15px;font-weight:700}',
            '.sigma-noa__text{margin:0 0 12px;font-size:13px;color:#5b6b82;line-height:1.5}',
            '.sigma-noa__actions{display:flex;gap:8px}',
            '.sigma-noa__btn{border:0;border-radius:10px;padding:8px 14px;font-size:13px;font-weight:600;cursor:pointer}',
            '.sigma-noa__btn--primary{background:#1b428a;color:#fff}',
            '.sigma-noa__btn--ghost{background:#eef3fb;color:#1b428a}',
            '.sigma-noa__close{position:absolute;top:8px;inset-inline-end:10px;border:0;background:transparent;font-size:18px;line-height:1;color:#8a97ab;cursor:pointer}',
            ':root[data-ba-admin-theme="dark"] .sigma-noa{background:#1b2740;color:#edf3ff;border-color:#324564;box-shadow:0 18px 44px rgba(0,0,0,.5)}',
            ':root[data-ba-admin-theme="dark"] .sigma-noa__text{color:#a9bbd8}',
            ':root[data-ba-admin-theme="dark"] .sigma-noa__btn--ghost{background:#26385a;color:#cfe0ff}',
            '@media(max-width:575px){.sigma-noa{top:auto;bottom:16px;inset-inline-start:16px}}'
        ].join('');
        document.head.appendChild(s);
    }

    function ordersUrl() {
        var el = document.getElementById('get-orders-list-route');
        return el ? el.getAttribute('data-action') : null;
    }

    function dismiss(card, markSeen, count) {
        if (!card) return;
        card.classList.remove('is-in');
        setTimeout(function () { if (card.parentNode) card.parentNode.removeChild(card); }, 320);
        if (markSeen) {
            var state = readState();
            state.acknowledged = Math.max(parseInt(state.acknowledged, 10) || 0, count || 0);
            writeState(state);
            var url = ordersUrl();
            if (url) { try { fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }); } catch (e) {} }
        }
    }

    window.sigmaNewOrderAlert = function (count) {
        count = parseInt(count, 10) || 0;
        if (count <= 0) return;
        if (document.querySelector('.sigma-noa')) return;
        var state = readState();
        var acknowledged = parseInt(state.acknowledged, 10) || 0;
        var lastCount = parseInt(state.count, 10) || 0;
        var shownAt = parseInt(state.shownAt, 10) || 0;
        // Fewer new orders than before means some were handled; keep the acknowledgement in range.
        if (count < acknowledged) acknowledged = count;
        if (count <= acknowledged) { state.count = count; state.acknowledged = acknowledged; writeState(state); return; }
        if (count <= lastCount && Date.now() - shownAt < REMIND_MS) return;
        state.count = count; state.shownAt = Date.now(); state.acknowledged = acknowledged;
        writeState(state);
        styles();
        var card = document.createElement('div');
        card.className = 'sigma-noa';
        card.setAttribute('role', 'status');
        card.setAttribute('aria-live', 'polite');
        card.innerHTML =
            '<button type="button" class="sigma-noa__close" aria-label="إغلاق">&times;</button>' +
            '<div class="sigma-noa__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg></div>' +
            '<div class="sigma-noa__body"><h3 class="sigma-noa__title">' + (count > 1 ? 'لديك ' + count + ' طلبات جديدة' : 'لديك طلب جديد') + '</h3>' +
            '<p class="sigma-noa__text">راجع الطلبات الجديدة الآن لتبدأ التنفيذ.</p>' +
            '<div class="sigma-noa__actions"><button type="button" class="sigma-noa__btn sigma-noa__btn--primary" data-act="open">عرض الطلبات</button>' +
            '<button type="button" class="sigma-noa__btn sigma-noa__btn--ghost" data-act="later">لاحقًا</button></div></div>';
        document.body.appendChild(card);
        requestAnimationFrame(function () { card.classList.add('is-in'); });
        chime();
        var timer = setTimeout(function () { dismiss(card, false); }, AUTO_HIDE_MS);
        card.addEventListener('click', function (e) {
            var t = e.target.closest('button');
            if (!t) return;
            clearTimeout(timer);
            if (t.getAttribute('data-act') === 'open') {
                var st = readState(); st.acknowledged = count; writeState(st);
                var u = ordersUrl(); if (u) location.href = u; return;
            }
            // "Later" and the close button are both an explicit action: do not remind again.
            dismiss(card, true, count);
        });
    };
})();
