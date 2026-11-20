/* Sigma shared support chat: live updates and sending without page reloads.
 * Markup contract: [data-sigma-chat data-feed data-me data-mine-label data-theirs-label]
 *   [data-chat-log] (server-rendered .sigma-msg[data-id]), [data-chat-form] with a textarea,
 *   optional [data-chat-jump], [data-chat-error], [data-chat-live], [data-chat-count].
 * Feed/send responses: {messages:[{id, author|sender_type, body, created_at, attachments?}], status?}. */
(function () {
    'use strict';
    document.querySelectorAll('[data-sigma-chat]').forEach(function (chat) {
        if (chat.dataset.ready) return;
        chat.dataset.ready = '1';
        var log = chat.querySelector('[data-chat-log]');
        var form = chat.querySelector('[data-chat-form]');
        var input = form ? form.querySelector('textarea') : null;
        var sendBtn = form ? form.querySelector('[type="submit"]') : null;
        var jump = chat.querySelector('[data-chat-jump]');
        var errorBox = chat.querySelector('[data-chat-error]');
        var live = chat.querySelector('[data-chat-live]');
        var counter = chat.querySelector('[data-chat-count]');
        var me = chat.dataset.me;
        var interval = parseInt(chat.dataset.poll || '4000', 10);
        var seen = new Set();
        var lastDay = null;
        var busy = false, sending = false, failures = 0;

        log.querySelectorAll('[data-id]').forEach(function (el) { seen.add(String(el.dataset.id)); });
        var days = log.querySelectorAll('[data-day]');
        if (days.length) lastDay = days[days.length - 1].dataset.day;

        function nearBottom() { return log.scrollHeight - log.scrollTop - log.clientHeight < 120; }
        function toBottom() { log.scrollTop = log.scrollHeight; if (jump) jump.hidden = true; }
        function showError(text) { if (!errorBox) return; errorBox.textContent = text || ''; errorBox.hidden = !text; }
        function setLive(ok) { if (live) { live.classList.toggle('is-offline', !ok); live.textContent = ok ? 'متصل الآن' : 'إعادة الاتصال…'; } }
        function author(m) { return m.author || m.sender_type || (m.mine ? me : ''); }
        function parseDate(value) {
            if (!value) return new Date();
            var d = new Date(String(value).replace(' ', 'T'));
            return isNaN(d.getTime()) ? new Date() : d;
        }
        function dayKey(d) { return d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate(); }
        function dayLabel(d) {
            var today = new Date(), y = new Date(); y.setDate(today.getDate() - 1);
            if (dayKey(d) === dayKey(today)) return 'اليوم';
            if (dayKey(d) === dayKey(y)) return 'أمس';
            return d.toLocaleDateString('ar-EG', { day: 'numeric', month: 'long', year: 'numeric' });
        }
        function timeLabel(d) { return d.toLocaleTimeString('ar-EG', { hour: '2-digit', minute: '2-digit' }); }

        function bubble(m, pending) {
            var d = parseDate(m.created_at);
            var key = dayKey(d);
            var nodes = [];
            if (key !== lastDay) {
                lastDay = key;
                var sep = document.createElement('div');
                sep.className = 'sigma-chat__day'; sep.dataset.day = key; sep.textContent = dayLabel(d);
                nodes.push(sep);
            }
            var mine = author(m) === me;
            var wrap = document.createElement('div');
            wrap.className = 'sigma-msg ' + (mine ? 'is-mine' : 'is-theirs') + (pending ? ' is-pending' : '');
            if (m.id !== undefined && m.id !== null) wrap.dataset.id = String(m.id);
            var who = document.createElement('span');
            who.className = 'sigma-msg__who';
            who.textContent = mine ? (chat.dataset.mineLabel || 'أنت') : (chat.dataset.theirsLabel || 'الطرف الآخر');
            var text = document.createElement('div');
            text.className = 'sigma-msg__bubble'; text.dir = 'auto';
            text.textContent = m.body || '';
            if (Array.isArray(m.attachments) && m.attachments.length) {
                var files = document.createElement('div'); files.className = 'sigma-msg__files';
                m.attachments.forEach(function (file) {
                    var href = file.url || file.path; if (!href) return;
                    var url; try { url = new URL(href, location.origin); } catch (e) { return; }
                    if (['http:', 'https:'].indexOf(url.protocol) < 0) return;
                    var a = document.createElement('a'); a.href = url.href; a.target = '_blank'; a.rel = 'noopener';
                    if (/\.(jpe?g|png|gif|webp)$/i.test(url.pathname)) { var img = document.createElement('img'); img.src = url.href; img.alt = 'مرفق'; img.loading = 'lazy'; a.append(img); }
                    else a.textContent = file.name || 'عرض المرفق';
                    files.append(a);
                });
                text.append(files);
            }
            var meta = document.createElement('span');
            meta.className = 'sigma-msg__meta';
            meta.textContent = pending ? 'جارٍ الإرسال…' : timeLabel(d);
            wrap.append(who, text, meta);
            nodes.push(wrap);
            return nodes;
        }

        function render(messages, force) {
            var stick = force || nearBottom();
            var added = 0;
            var empty = log.querySelector('.sigma-chat__empty');
            (messages || []).forEach(function (m) {
                var id = String(m.id);
                if (seen.has(id)) return;
                seen.add(id);
                if (empty) { empty.remove(); empty = null; }
                bubble(m, false).forEach(function (n) { log.append(n); });
                added++;
            });
            if (added) { if (stick) toBottom(); else if (jump) jump.hidden = false; }
            return added;
        }

        function extract(data) {
            if (!data) return { messages: [] };
            if (Array.isArray(data.messages)) return data;
            if (data.data && Array.isArray(data.data.messages)) return data.data;
            if (data.thread && Array.isArray(data.thread.messages)) return data.thread;
            return { messages: [] };
        }

        function applyStatus(status) {
            if (!status || !form) return;
            var closed = status === 'closed' || status === 'archived';
            form.hidden = closed;
            var note = chat.querySelector('[data-chat-closed]');
            if (note) note.hidden = !closed;
        }

        function poll() {
            if (busy || sending || document.hidden) return;
            busy = true;
            fetch(chat.dataset.feed, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(function (data) { var d = extract(data); render(d.messages); applyStatus(d.status); failures = 0; setLive(true); })
                .catch(function () { failures++; if (failures > 1) setLive(false); })
                .finally(function () { busy = false; });
        }

        function autosize() { if (!input) return; input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 160) + 'px'; if (counter && input.maxLength > 0) counter.textContent = input.value.length + ' / ' + input.maxLength; }

        if (form && input) {
            input.addEventListener('input', autosize);
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); }
            });
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var text = input.value.trim();
                var fileInput = form.querySelector('input[type="file"]');
                if (!text && !(fileInput && fileInput.files && fileInput.files.length)) { input.focus(); return; }
                if (sending) return;
                sending = true; showError('');
                if (sendBtn) sendBtn.disabled = true;
                var pendingNodes = bubble({ body: text, created_at: new Date().toISOString(), author: me }, true);
                pendingNodes.forEach(function (n) { log.append(n); });
                var pending = pendingNodes[pendingNodes.length - 1];
                toBottom();
                var body = new FormData(form);
                fetch(form.action, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (r) {
                        return r.json().catch(function () { return null; }).then(function (data) { return { ok: r.ok, data: data }; });
                    })
                    .then(function (res) {
                        if (!res.ok || !res.data) {
                            var msg = (res.data && (res.data.message || (res.data.errors && Object.values(res.data.errors)[0][0]))) || 'تعذر إرسال الرسالة. حاول مرة أخرى.';
                            throw new Error(msg);
                        }
                        pending.remove();
                        input.value = ''; autosize();
                        if (fileInput) { fileInput.value = ''; fileInput.dispatchEvent(new Event('change')); }
                        var d = extract(res.data);
                        if (!render(d.messages, true)) poll();
                    })
                    .catch(function (err) {
                        pending.classList.remove('is-pending'); pending.classList.add('is-failed');
                        pending.querySelector('.sigma-msg__meta').textContent = 'لم تُرسل';
                        showError(err.message);
                    })
                    .finally(function () { sending = false; if (sendBtn) sendBtn.disabled = false; input.focus(); });
            });
            autosize();
        }

        // Initial history is embedded as JSON so the page and live updates share one renderer.
        var initial = chat.querySelector('script[data-chat-initial]');
        if (initial) { try { var first = extract(JSON.parse(initial.textContent || '{}')); render(first.messages, true); applyStatus(first.status); } catch (e) {} }
        var filesInput = form ? form.querySelector('[data-chat-files]') : null;
        var filesCount = form ? form.querySelector('[data-chat-files-count]') : null;
        if (filesInput && filesCount) filesInput.addEventListener('change', function () {
            var n = filesInput.files ? filesInput.files.length : 0;
            filesCount.textContent = String(n); filesCount.hidden = !n;
        });
        if (form) form.addEventListener('submit', function () { setTimeout(function () { if (filesCount && filesInput && !filesInput.value) filesCount.hidden = true; }, 0); });
        if (jump) jump.addEventListener('click', toBottom);
        log.addEventListener('scroll', function () { if (jump && nearBottom()) jump.hidden = true; });
        toBottom();
        setLive(true);
        var timer = setInterval(poll, interval);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
        window.addEventListener('pagehide', function () { clearInterval(timer); }, { once: true });
    });
})();
