document.addEventListener('DOMContentLoaded', () => {
    const inputs = [...document.querySelectorAll('[data-vendor-extra-image]')];
    const count = document.querySelector('[data-vendor-image-count]');
    // The main image lives in the (hidden) thumbnail field; show it as the first place.
    const mainSlot = document.querySelector('[data-vendor-main-slot]');
    const mainInput = mainSlot ? (mainSlot.closest('form') || document).querySelector('input[type="file"][name="image"]') : null;
    const bulkInput = document.querySelector('[data-bulk-image-input]');
    const total = () => inputs.filter((field) => field.files.length).length + (mainInput && mainInput.files.length ? 1 : 0);
    const refreshCount = () => { if (count) count.textContent = total(); };
    if (mainSlot && mainInput) {
        let mainUrl;
        const mainRemove = mainSlot.querySelector('[data-vendor-main-remove]');
        const showMain = () => {
            if (mainUrl) URL.revokeObjectURL(mainUrl);
            mainUrl = mainInput.files.length ? URL.createObjectURL(mainInput.files[0]) : null;
            const image = mainSlot.querySelector('[data-vendor-image-preview]');
            image.hidden = !mainUrl;
            image.style.backgroundImage = mainUrl ? `url("${mainUrl}")` : '';
            mainSlot.querySelector('[data-vendor-image-placeholder]').hidden = !!mainUrl;
            mainSlot.classList.toggle('is-filled', !!mainUrl);
            mainRemove.hidden = !mainUrl;
            refreshCount();
        };
        mainInput.addEventListener('change', showMain);
        mainRemove.addEventListener('click', (event) => {
            event.preventDefault(); event.stopPropagation();
            mainInput.value = '';
            const wrap = mainInput.closest('.upload-file');
            const img = wrap && wrap.querySelector('.upload-file-img');
            if (img) img.setAttribute('src', '');
            // The next image becomes the main one.
            const next = inputs.find((field) => field.files.length);
            if (next) {
                const dt = new DataTransfer(); dt.items.add(next.files[0]); mainInput.files = dt.files;
                next.value = ''; next.dispatchEvent(new Event('change', { bubbles: true }));
            }
            mainInput.dispatchEvent(new Event('change', { bubbles: true }));
        });
        mainSlot.addEventListener('click', () => { if (!mainInput.files.length && bulkInput) bulkInput.click(); });
        showMain();
    }
    // Tapping an empty place opens the multi-image picker instead of a one-file picker.
    inputs.forEach((input) => input.addEventListener('click', (event) => {
        if (!input.files.length && bulkInput) { event.preventDefault(); bulkInput.click(); }
    }));
    inputs.forEach((input) => {
        let previewUrl;
        const remove = input.parentElement.querySelector('[data-vendor-image-remove]');
        const updatePreview = () => {
            const image = input.parentElement.querySelector('[data-vendor-image-preview]');
            const placeholder = input.parentElement.querySelector('[data-vendor-image-placeholder]');
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            previewUrl = input.files.length ? URL.createObjectURL(input.files[0]) : null;
            image.hidden = !previewUrl;
            placeholder.hidden = !!previewUrl;
            image.style.backgroundImage = previewUrl ? `url("${previewUrl}")` : '';
            // Empty slots stay hidden; the picker tile adds images. Filled slots show a remove button.
            input.parentElement.classList.toggle('is-filled', !!previewUrl);
            if (remove) remove.hidden = !previewUrl;
            refreshCount();
        };
        input.addEventListener('change', updatePreview);
        updatePreview();
        if (remove) remove.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            input.value = '';
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
    const form = document.getElementById('product_form');
    if (form) form.addEventListener('reset', () => {
        window.setTimeout(() => inputs.forEach((input) => input.dispatchEvent(new Event('change'))), 0);
    });
    const saleType = document.getElementById('sale_unit_type');
    const options = [...document.querySelectorAll('[data-vendor-sale-option]')];
    const syncSaleOptions = () => options.forEach((option) => option.setAttribute('aria-pressed', String(option.dataset.vendorSaleOption === saleType.value)));
    if (saleType && options.length) {
        saleType.hidden = true;
        options[0].parentElement.hidden = false;
        options.forEach((option) => option.addEventListener('click', () => {
            saleType.value = option.dataset.vendorSaleOption;
            saleType.dispatchEvent(new Event('change', { bubbles: true }));
        }));
        saleType.addEventListener('change', syncSaleOptions);
        if (form) form.addEventListener('reset', () => window.setTimeout(() => saleType.dispatchEvent(new Event('change', { bubbles: true })), 0));
        syncSaleOptions();
    }
});

