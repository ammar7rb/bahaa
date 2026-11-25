// «أخرى» in category and brand: the brand asks for its name, the category says the administration picks it.
(function () {
    const sync = (select) => {
        if (!select) return;
        const other = select.value === 'other';
        document.querySelectorAll('[data-other-field="' + select.id + '"]').forEach((field) => {
            field.hidden = !other; field.required = other;
            if (!other) field.value = '';
        });
        document.querySelectorAll('[data-other-hint="' + select.id + '"]').forEach((hint) => { hint.hidden = !other; });
    };
    const ids = ['brand_id', 'category_id'];
    const boot = () => ids.forEach((id) => sync(document.getElementById(id)));
    document.addEventListener('change', (event) => { if (ids.includes(event.target.id)) sync(event.target); });
    // Select2 announces changes through jQuery only.
    if (window.jQuery) window.jQuery(document).on('change select2:select', '#brand_id, #category_id', function () { sync(this); });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
