const nationalDigits = (value) => {
    const compact = value.replace(/[\s()-]+/g, "");
    return compact.match(/^(?:0|\+?63)?(9[0-9]{9})$/)?.[1] ?? value;
};

const mobileField = (input) => input instanceof HTMLInputElement && input.hasAttribute("data-ph-mobile");

function format(input) {
    const legacy = input.value === input.dataset.legacyPhone;
    const value = legacy ? input.value : nationalDigits(input.value);
    if (value !== input.value) input.value = value;
    if (legacy) input.removeAttribute("pattern");
    else input.pattern = input.dataset.phMobile;
}

function showError(input) {
    const feedback = document.getElementById(input.id + "-error");
    const message = input.validity.patternMismatch ? input.dataset.errorMessage : input.validationMessage;

    if (!feedback) return;
    if (message) {
        input.setAttribute("aria-invalid", "true");
        input.setAttribute("aria-errormessage", feedback.id);
    } else {
        input.removeAttribute("aria-invalid");
        input.removeAttribute("aria-errormessage");
    }
    feedback.textContent = message;
    feedback.classList.toggle("hidden", !message);
}

document.addEventListener("input", ({ target }) => {
    if (!mobileField(target)) return;
    format(target);
    if (target.hasAttribute("aria-invalid")) showError(target);
}, true);

document.addEventListener("change", ({ target }) => {
    if (!mobileField(target)) return;
    format(target);
    showError(target);
}, true);

document.addEventListener("invalid", ({ target }) => {
    if (mobileField(target)) showError(target);
}, true);

document.addEventListener("phone:load", ({ target, detail }) => {
    if (!mobileField(target)) return;
    const original = detail.original ?? "";
    const pattern = new RegExp("^" + target.dataset.phMobile + "$");
    if (original && !pattern.test(nationalDigits(original))) target.dataset.legacyPhone = original;
    else delete target.dataset.legacyPhone;
    if (!detail.keepOld) target.value = original;
    format(target);
    if (!detail.keepOld) showError(target);
});
