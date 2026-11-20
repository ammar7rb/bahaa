/* Select the product thumbnail + up to 5 additional images in one step (max 6). */
(function () {
    'use strict';
    var MAX_EXTRA = 5;

    function toast(msg) {
        if (window.toastMagic && toastMagic.error) toastMagic.error(msg); else alert(msg);
    }
    function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
    function setFile(input, file) {
        var dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
    }
    function fire(input) {
        input.dispatchEvent(new Event('change', { bubbles: true }));
        if (window.jQuery) { /* jQuery-only handlers (Spartan) */ }
    }
    function thumbnailIsEmpty(input) {
        if (input.files && input.files.length) return false;
        var wrap = input.closest('.upload-file');
        var img = wrap ? wrap.querySelector('.upload-file-img') : null;
        var src = img ? (img.getAttribute('src') || '') : '';
        return !src || /image-upload|placeholder|def\.png/i.test(src);
    }

    function init(section) {
        if (section.dataset.bulkSelectReady) return;
        section.dataset.bulkSelectReady = '1';
        var form = section.closest('form') || document;
        // Looked up when images are chosen: the thumbnail field may come later in the page.
        var findThumb = function () { return form.querySelector('input[type="file"][name="image"]'); };
        var picker = section.querySelector('.multi_image_picker');
        var slots = Array.prototype.slice.call(section.querySelectorAll('[data-vendor-extra-image]'));

        // The vendor add page renders its own picker tile in Blade (instant); other pages get the injected bar.
        var input = section.querySelector('[data-bulk-image-input]');
        var trigger = section.querySelector('[data-bulk-image-btn]');
        if (!input || !trigger) {
            var bar = document.createElement('div');
            bar.className = 'd-flex flex-wrap align-items-center gap-2 mb-3';
            bar.setAttribute('dir', 'rtl');
            bar.innerHTML = '<button type="button" class="btn btn-primary btn-sm" data-bulk-image-btn>' +
                '<i class="fi fi-rr-images"></i> اختيار كل الصور مرة واحدة</button>' +
                '<span class="fs-12 text-muted">حتى 6 صور: الأولى صورة رئيسية (لو مش موجودة) والباقي صور إضافية (حد أقصى 5).</span>';
            input = document.createElement('input');
            input.type = 'file';
            input.multiple = true;
            input.accept = 'image/jpeg,image/png,image/webp';
            input.hidden = true;
            bar.appendChild(input);
            section.parentNode.insertBefore(bar, section);
            trigger = bar.querySelector('[data-bulk-image-btn]');
        }
        trigger.addEventListener('click', function () { input.click(); });

        input.addEventListener('change', async function () {
            var files = Array.prototype.slice.call(input.files || []);
            input.value = '';
            if (!files.length) return;
            if (typeof DataTransfer === 'undefined') { toast('المتصفح لا يدعم اختيار عدة صور مرة واحدة.'); return; }
            if (files.length > 6) { toast('الحد الأقصى 6 صور في المرة الواحدة؛ تم أخذ أول 6 فقط.'); files = files.slice(0, 6); }

            var thumb = findThumb();
            if (thumb && thumbnailIsEmpty(thumb)) {
                setFile(thumb, files.shift());
                fire(thumb);
                if (window.jQuery) jQuery(thumb).trigger('change');
            }
            if (!files.length) return;

            var skipped = 0;
            if (slots.length) {
                var empty = slots.filter(function (s) { return !s.files || !s.files.length; });
                files.forEach(function (file, i) {
                    if (!empty[i]) { skipped++; return; }
                    setFile(empty[i], file);
                    fire(empty[i]);
                });
            } else if (picker && window.jQuery) {
                var $picker = jQuery(picker);
                var configured = Number($picker.data('max-count'));
                var limit = Number.isFinite(configured) && configured >= 0 ? Math.min(configured, MAX_EXTRA) : MAX_EXTRA;
                for (var i = 0; i < files.length; i++) {
                    var used = $picker.find('.spartan_image_input').filter(function () { return this.files && this.files.length; }).length;
                    if (used >= limit) { skipped += files.length - i; break; }
                    var target = null;
                    for (var t = 0; t < 20 && !target; t++) {
                        target = $picker.find('.spartan_image_input').filter(function () {
                            var idx = jQuery(this).data('spartanindexinput');
                            var shown = $picker.find('img[data-spartanindeximage="' + idx + '"]').is(':visible');
                            return (!this.files || !this.files.length) && !shown;
                        }).get(0) || null;
                        if (!target) await wait(50);
                    }
                    if (!target) { skipped += files.length - i; break; }
                    setFile(target, files[i]);
                    jQuery(target).trigger('change');
                    await wait(120);
                }
            }
            if (skipped) toast('تم تجاهل ' + skipped + ' صورة لأن الحد الأقصى 5 صور إضافية.');
        });
    }

    function boot() {
        document.querySelectorAll('#additional_Image_Section').forEach(init);
    }
    // The script tag sits right after the section, so attach at once (init is idempotent),
    // and again after load for pages that render the section later.
    boot();
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(boot, 0); });
})();
