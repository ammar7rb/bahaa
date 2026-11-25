(() => {
    'use strict';
    const header = document.querySelector('[data-customer-communication]');
    if (!header) return;
    const copyButton = header.querySelector('[data-copy-account]');
    copyButton?.addEventListener('click', async () => {
        const value = header.querySelector('#customer-account-reference')?.textContent.trim();
        if (!value) return;
        const feedback = header.querySelector('[data-copy-feedback]');
        try {
            await navigator.clipboard.writeText(value);
            feedback.textContent = document.documentElement.lang.startsWith('ar') ? 'تم نسخ رقم الحساب' : 'Account number copied';
            copyButton.classList.add('is-copied');
            setTimeout(() => copyButton.classList.remove('is-copied'), 2000);
        } catch (_) {
            feedback.textContent = document.documentElement.lang.startsWith('ar') ? 'تعذر النسخ، يمكنك تحديد الرقم ونسخه' : 'Copy failed; select the number to copy it';
        }
    });
    const ar = document.documentElement.lang.startsWith('ar') || document.documentElement.dir === 'rtl';
    const words = ar ? {empty:'لا توجد عناصر حالياً.',error:'تعذر تحميل التحديثات. أعد المحاولة.',retry:'إعادة المحاولة'}
        : {empty:'No items yet.',error:'Could not load updates. Please retry.',retry:'Retry'};
    let busy = false;
    let stopped = false;
    const row = (item, full) => {
        // A notice with its own action buttons is not itself a link (no nested links).
        const hasActions = full && Array.isArray(item.actions) && item.actions.length > 0;
        const element = document.createElement((item.open_url || item.url) && !hasActions ? 'a' : 'article');
        element.className = full ? 'customer-communication-item' : 'customer-preview-row';
        if (item.current === false) element.classList.add('is-previous');
        if (item.current === true) element.classList.add('is-current');
        // All navigation comes from the authenticated, ownership-scoped server feed.
        // A notification opens its own full page (which also marks it read).
        const link = item.open_url || item.url;
        if (link) {
            const url = new URL(link, location.origin);
            if (url.origin === location.origin) element.href = url.href;
        }
        const body = document.createElement('div');
        const title = document.createElement(full ? 'h2' : 'strong');
        title.textContent = item.title;
        const description = document.createElement(full ? 'p' : 'span');
        description.textContent = item.description;
        body.append(title, description);
        if (full && Array.isArray(item.actions) && item.actions.length) {
            const actions = document.createElement('p');
            actions.className = 'customer-notice-actions';
            item.actions.forEach(action => {
                const url = new URL(action.url, location.origin);
                if (url.origin !== location.origin) return;
                const link = document.createElement('a');
                link.className = 'customer-notice-action is-' + (action.style || 'outline');
                link.href = url.href; link.textContent = action.label;
                link.addEventListener('click', event => event.stopPropagation());
                actions.append(link);
            });
            body.append(actions);
        }
        if (item.created_at) {
            const time = document.createElement('time');
            time.dateTime = item.created_at;
            time.textContent = new Date(item.created_at).toLocaleString(ar ? 'ar-EG' : 'en-GB');
            body.append(time);
        }
        element.append(body);
        return element;
    };
    // Unread badge per button and a toast when something new arrives while browsing.
    const toast = header.querySelector('[data-communication-toast]');
    let toastTimer = null;
    const store = {
        get: key => { try { return sessionStorage.getItem(key); } catch (_) { return null; } },
        set: (key, value) => { try { sessionStorage.setItem(key, value); } catch (_) {} },
    };
    const showToast = (type, item, link) => {
        if (!toast) return;
        toast.querySelector('[data-toast-title]').textContent = type === 'messages' ? (ar ? 'رسالة جديدة من الإدارة' : 'New message') : (ar ? 'إشعار جديد' : 'New notification');
        toast.querySelector('[data-toast-body]').textContent = item ? (item.title || item.description || '') : '';
        const open = toast.querySelector('[data-toast-link]');
        const target = item && item.url ? new URL(item.url, location.origin) : (link ? new URL(link, location.origin) : null);
        if (target && target.origin === location.origin) open.href = target.href;
        toast.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { toast.hidden = true; }, 9000);
    };
    toast?.querySelector('[data-toast-close]')?.addEventListener('click', () => { toast.hidden = true; });
    const announce = (preview, feed) => {
        const type = preview.dataset.communicationType;
        const unread = Number(feed.unread || 0);
        const badge = preview.querySelector('[data-communication-unread]');
        if (badge) { badge.hidden = unread === 0; badge.textContent = unread > 99 ? '99+' : String(unread); }
        const text = preview.querySelector('[data-communication-unread-text]');
        if (text) text.textContent = unread ? (ar ? unread + ' غير مقروء' : unread + ' unread') : (ar ? 'لا يوجد جديد' : 'All caught up');
        const newest = feed.items && feed.items[0] ? String(feed.items[0].id ?? '') + '|' + (feed.items[0].created_at || '') + '|' + (feed.items[0].title || '') : '';
        const key = 'sigma-inbox-' + type;
        const previous = store.get(key);
        if (previous !== null && newest && previous !== newest && unread > 0) {
            showToast(type, feed.items[0], preview.querySelector('.customer-view-all')?.getAttribute('href'));
            badge?.classList.remove('is-new'); void badge?.offsetWidth; badge?.classList.add('is-new');
        }
        store.set(key, newest);
    };
    const rendered = new WeakMap();
    const render = (container, items, full = false) => {
        const signature = JSON.stringify(items);
        if (rendered.get(container) === signature) return;
        rendered.set(container, signature);
        if (!items.length) {
            const empty = document.createElement(full ? 'div' : 'p');
            if (full) {
                empty.className = 'customer-communication-empty';
                const heading = document.createElement('h2');
                heading.textContent = container.dataset.communicationList === 'messages' ? (ar ? 'لا توجد محادثات بعد' : 'No conversations yet') : (ar ? 'لا توجد إشعارات حاليًا' : 'No notifications yet');
                const detail = document.createElement('p');
                detail.textContent = container.dataset.communicationList === 'messages' ? (ar ? 'ابدأ بالتواصل مع الدعم، وستجد الرسائل والردود هنا.' : 'Your support conversations will appear here.') : (ar ? 'ستظهر هنا إشعارات حسابك وطلباتك.' : 'Your account updates will appear here.');
                empty.append(heading, detail);
            } else empty.textContent = words.empty;
            container.replaceChildren(empty);
        } else container.replaceChildren(...items.map(item => row(item, full)));
    };
    const get = async (url) => {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);
        try {
            const response = await fetch(url, {headers:{Accept:'application/json'}, credentials:'same-origin', cache:'no-store', signal:controller.signal});
            if (response.status === 401 || response.status === 403) stopped = true;
            if (!response.ok) throw new Error('communication_failed');
            return await response.json();
        } finally { clearTimeout(timeout); }
    };
    const refresh = async () => {
        if (busy || stopped || document.hidden) return;
        busy = true;
        try {
            const data = await get(header.dataset.feedUrl);
            header.querySelectorAll('[data-communication-type]').forEach(preview => {
                const total = data[preview.dataset.communicationType].total;
                const count = preview.querySelector('[data-communication-total]');
                count.hidden = total === 0;
                count.textContent = total > 99 ? '99+' : String(total);
                render(preview.querySelector('[data-preview-items]'), data[preview.dataset.communicationType].items);
                announce(preview, data[preview.dataset.communicationType]);
            });
            const list = document.querySelector('[data-communication-list]');
            if (list) {
                const url = new URL(header.dataset.feedUrl, location.origin);
                url.searchParams.set('type', list.dataset.communicationList);
                const page = Math.max(1, Number(new URL(location.href).searchParams.get('page')) || 1);
                url.searchParams.set('page', String(page));
                const result = await get(url);
                render(list, result.items, true);
                const pagination = document.querySelector('[data-communication-pagination]');
                if (pagination) {
                    pagination.replaceChildren();
                    for (const [label, target] of [[ar?'السابق':'Previous',page-1],[ar?'التالي':'Next',page+1]]) {
                        if (target < 1 || target > result.last_page) continue;
                        const link = document.createElement('a');
                        const targetUrl = new URL(location.href); targetUrl.searchParams.set('page',String(target));
                        link.href = targetUrl.href; link.textContent = label; link.className = 'btn btn-outline-primary m-1';
                        pagination.append(link);
                    }
                }
            }
            header.querySelectorAll('[data-communication-error]').forEach(node => node.remove());
        } catch (_) {
            header.querySelectorAll('[data-preview-items]').forEach(container => {
                if (container.querySelector('[data-communication-error]')) return;
                const error = document.createElement('div'); error.dataset.communicationError = '';
                const text = document.createElement('p'); text.textContent = words.error;
                const retry = document.createElement('button'); retry.type = 'button'; retry.className = 'btn btn-link';
                retry.textContent = words.retry; retry.addEventListener('click', refresh);
                error.append(text,retry); container.prepend(error);
            });
        } finally { busy = false; }
    };
    header.querySelectorAll('details').forEach(current => current.addEventListener('toggle', () => {
        if (current.open) { header.querySelectorAll('details').forEach(other => {if(other !== current) other.open = false;}); refresh(); }
    }));
    document.addEventListener('click', event => {if(!header.contains(event.target)) header.querySelectorAll('details').forEach(item=>item.open=false);});
    document.addEventListener('keydown', event => {if(event.key === 'Escape') header.querySelectorAll('details').forEach(item=>item.open=false);});
    document.addEventListener('visibilitychange', () => {if(!document.hidden) refresh();});
    const timer = setInterval(refresh, 5000);
    window.addEventListener('pagehide', () => clearInterval(timer), {once:true});
    refresh();
})();
