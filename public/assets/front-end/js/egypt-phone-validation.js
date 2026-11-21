(() => {
    // Egyptian mobile numbers: exactly 11 digits (010/011/012/015). Typing more is impossible,
    // Arabic digits are converted, and +20 / 0020 / 20 prefixes become the local 0 form.
    const MESSAGE = 'أدخل رقم موبايل مصري من 11 رقمًا يبدأ بـ 010 أو 011 أو 012 أو 015';
    const toLatin = value => value.replace(/[٠-٩۰-۹]/g, digit => {
        const code = digit.charCodeAt(0);
        return String(code >= 0x06f0 ? code - 0x06f0 : code - 0x0660);
    });
    const normalize = (value, limit = true) => {
        let phone = toLatin(value.trim()).replace(/[\s()\-‎‏]/g, '');
        if (phone.startsWith('+20')) phone = '0' + phone.slice(3).replace(/^0/, '');
        else if (phone.startsWith('0020')) phone = '0' + phone.slice(4).replace(/^0/, '');
        else if (phone.startsWith('20') && phone.length > 11) phone = '0' + phone.slice(2).replace(/^0/, '');
        const digits = phone.replace(/\D/g, '');
        return limit ? digits.slice(0, 11) : digits;
    };
    const phoneSelector = 'input[type=tel], input[name=phone], input[name=phone_number], input[name=mobile_number], input[name=receiver_phone], input[name=contact_person_phone], input[data-egypt-phone]';
    const internationalSelector = '[data-international-phone]';
    // Fields that accept a phone OR an email: limited to 11 digits only while they hold a number.
    const identitySelector = 'input[name=user_identity], input[name=identity]:not([type=hidden]), input[data-email-or-phone], #signingVendorEmail';
    const looksLikePhone = value => value !== '' && /^[+\d٠-٩۰-۹\s()\-‎‏]+$/.test(value.trim());

    const prepare = input => {
        if (input.matches(internationalSelector) || input.dataset.egyptPhoneReady) return;
        input.dataset.egyptPhoneReady = '1';
        input.setAttribute('data-egypt-phone', '');
        input.setAttribute('maxlength', '11');
        input.setAttribute('inputmode', 'numeric');
        input.setAttribute('dir', 'ltr');
        if (!input.getAttribute('placeholder')) input.setAttribute('placeholder', '01xxxxxxxxx');
    };
    const validatePhone = input => {
        const phone = input.value;
        input.setCustomValidity(!phone || /^01[0125][0-9]{8}$/.test(phone) ? '' : MESSAGE);
    };
    const enforcePhone = input => {
        if (input.matches(internationalSelector)) {
            input.value = toLatin(input.value);
            return;
        }
        prepare(input);
        const clean = normalize(input.value);
        if (clean !== input.value) input.value = clean;
        validatePhone(input);
    };
    const enforceIdentity = input => {
        if (!looksLikePhone(input.value)) { input.setCustomValidity(''); return; }
        const strict = input.hasAttribute('data-strict-phone-identity');
        const clean = normalize(input.value, !strict);
        if (clean !== input.value) input.value = clean;
        input.setCustomValidity(/^01[0125][0-9]{8}$/.test(clean) ? '' : MESSAGE);
    };
    const handle = event => {
        const target = event.target;
        if (!(target instanceof HTMLInputElement)) return;
        if (target.matches(phoneSelector)) enforcePhone(target);
        else if (target.matches(identitySelector)) enforceIdentity(target);
    };
    document.addEventListener('input', handle, true);
    document.addEventListener('blur', handle, true);
    document.addEventListener('submit', event => {
        const inputs = [...event.target.querySelectorAll(phoneSelector + ', ' + identitySelector)];
        inputs.forEach(input => handle({target: input}));
        if (inputs.some(input => input.validity.customError)) {
            event.preventDefault();
            event.target.reportValidity();
        }
    }, true);
    const scan = () => document.querySelectorAll(phoneSelector).forEach(prepare);
    scan();
    // Forms opened later (modals, checkout steps) get the same limit.
    new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true });
})();
