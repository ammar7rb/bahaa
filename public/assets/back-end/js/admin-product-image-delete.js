/* Removing a saved product image: every "delete image" link in the admin becomes a CSRF-protected POST,
   done in place (no page reload, so unsaved edits are kept). */
(function () {
    'use strict';
    document.addEventListener('click', function (event) {
        var link = event.target.closest('a[href*="/products/delete-image"]');
        if (!link || link.dataset.busy) return;
        // The vendor panel has its own routes; this handles the admin ones only.
        if (link.href.indexOf('/admin/') === -1) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        link.dataset.busy = '1';

        var url = new URL(link.href, location.origin);
        var body = new URLSearchParams(url.searchParams);
        var token = document.querySelector('meta[name="csrf-token"]');
        var say = function (ok, text) {
            if (!text) return;
            if (window.toastMagic && window.toastMagic[ok ? 'success' : 'error']) window.toastMagic[ok ? 'success' : 'error'](text);
            else if (window.toastr) window.toastr[ok ? 'success' : 'error'](text);
        };
        fetch(url.origin + url.pathname, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token ? token.content : '',
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
            },
            body: body.toString()
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                return {ok: response.ok && data.success, data: data};
            });
        }).then(function (result) {
            if (!result.ok) {
                delete link.dataset.busy;
                say(false, (result.data && result.data.message) || 'تعذّر حذف الصورة.');
                return;
            }
            var tile = link.closest('.upload-file, [data-image-tile]');
            say(true, result.data.message);
            if (tile) tile.remove(); else location.reload();
        }).catch(function () {
            delete link.dataset.busy;
            say(false, 'تعذّر حذف الصورة. حاول مرة أخرى.');
        });
    }, true);
})();
