const sections = new Set();
let pageGeneration = 0;

function abortSection(section) {
    section._lazyGeneration = (section._lazyGeneration ?? 0) + 1;
    section.dataset.lazyLoaded = "false";
    section._lazyController?.abort();
    delete section._lazyController;
    delete section.dataset.lazyLoading;
}

function showError(section) {
    const target = section.querySelector("[data-lazy-skeleton]")
        ?? section;

    target.innerHTML = `
        <div class="flex min-h-28 flex-col items-center justify-center gap-3 rounded-xl border border-slate-200 bg-white p-5 text-center dark:border-slate-700 dark:bg-slate-900" role="alert">
            <p class="text-sm text-slate-600 dark:text-slate-300">This section could not be loaded.</p>
            <button type="button" data-lazy-retry class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                Try again
            </button>
        </div>
    `;
    section.setAttribute("aria-busy", "false");
    section.querySelector("[data-lazy-status]")?.replaceChildren("Loading failed.");
    target.querySelector("[data-lazy-retry]")
        ?.addEventListener("click", () => refreshSection(section), { once: true });
}

function restoreSkeleton(section) {
    const skeleton = section.querySelector("[data-lazy-skeleton]");
    if (skeleton) {
        if (section.dataset.lazyOriginalHtml) {
            const template = document.createElement("template");
            template.innerHTML = section.dataset.lazyOriginalHtml;
            skeleton.replaceWith(template.content.firstElementChild);
        }
    } else if (section.dataset.lazyOriginalHtml) {
        const template = document.createElement("template");
        template.innerHTML = section.dataset.lazyOriginalHtml;
        section.prepend(template.content.firstElementChild);
    }
}

function sectionUrl(section) {
    const url = new URL(section.dataset.lazyBaseUrl || section.dataset.lazyUrl, window.location.href);
    const formSelector = section.dataset.lazyFilterForm;

    if (formSelector) {
        const form = document.querySelector(formSelector);
        if (form instanceof HTMLFormElement) {
            url.search = new URLSearchParams(new FormData(form)).toString();
        }
    }

    return url.toString();
}

function executeInlineScripts(container) {
    container.querySelectorAll("script:not([src])").forEach((original) => {
        const script = document.createElement("script");
        for (const attribute of original.attributes) {
            script.setAttribute(attribute.name, attribute.value);
        }
        script.textContent = original.textContent;
        original.replaceWith(script);
    });
}

async function loadSection(section, force = false) {
    if (!force && section.dataset.lazyLoaded === "true") return;
    if (section.dataset.lazyLoading === "true") return;

    section.dataset.lazyLoading = "true";
    section.dataset.lazyLoaded = "false";
    section.setAttribute("aria-busy", "true");
    const status = section.querySelector("[data-lazy-status]");
    if (status) status.textContent = "Loading…";

    const generation = section._lazyGeneration ?? 0;
    const controller = new AbortController();
    section._lazyController = controller;

    try {
        const response = await fetch(sectionUrl(section), {
            credentials: "same-origin",
            headers: {
                Accept: "text/html",
                "X-Requested-With": "XMLHttpRequest",
            },
            signal: controller.signal,
        });

        if (!response.ok) throw new Error(`Lazy section request failed (${response.status}).`);
        if (generation !== section._lazyGeneration) return;
        if (pageGeneration !== section._lazyPageGeneration) return;

        const html = await response.text();
        if (generation !== section._lazyGeneration) return;

        const skeleton = section.querySelector("[data-lazy-skeleton]");
        if (skeleton) {
            skeleton.innerHTML = `<div data-lazy-target aria-live="polite">${html}</div>`;
        } else {
            section.insertAdjacentHTML("beforeend", `<div data-lazy-target aria-live="polite">${html}</div>`);
        }

        section.dataset.lazyLoaded = "true";
        section.setAttribute("aria-busy", "false");
        if (status) status.textContent = "Loaded.";

        const target = section.querySelector("[data-lazy-target]");
        executeInlineScripts(target);
        document.dispatchEvent(new CustomEvent("lazy:loaded", {
            detail: { container: target, section },
        }));
    } catch (error) {
        if (error.name !== "AbortError"
            && generation === section._lazyGeneration
            && pageGeneration === section._lazyPageGeneration) {
            showError(section);
        }
    } finally {
        if (section._lazyController === controller) delete section._lazyController;
        delete section.dataset.lazyLoading;
    }
}

function refreshSection(section) {
    abortSection(section);
    section.querySelector("[data-lazy-target]")?.remove();
    restoreSkeleton(section);
    loadSection(section, true);
}

function matchesScope(section, scope) {
    return !scope || section.dataset.lazyScope === scope;
}

function initializeLazySections(root = document) {
    root.querySelectorAll("[data-lazy-section]").forEach((section) => {
        if (sections.has(section)) return;
        sections.add(section);
        section._lazyGeneration = 0;
        section._lazyPageGeneration = pageGeneration;
        section.dataset.lazyBaseUrl = section.dataset.lazyUrl;

        const initialSkeleton = section.querySelector("[data-lazy-skeleton]");
        if (initialSkeleton) {
            section.dataset.lazyOriginalHtml = initialSkeleton.outerHTML;
        }

        const formSelector = section.dataset.lazyFilterForm;
        if (formSelector) {
            const form = document.querySelector(formSelector);
            if (form instanceof HTMLFormElement) {
                let inputTimer;
                form.addEventListener("input", () => {
                    window.clearTimeout(inputTimer);
                    inputTimer = window.setTimeout(() => refreshSection(section), 300);
                });
                form.addEventListener("change", () => refreshSection(section));
            }
        }

        const trigger = section.dataset.lazyTrigger;
        if (trigger === "visible" && "IntersectionObserver" in window) {
            const observer = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    loadSection(section);
                    observer.disconnect();
                }
            }, { rootMargin: "200px 0px" });
            observer.observe(section);
        } else if (trigger === "click") {
            section.addEventListener("click", (event) => {
                if (event.target.closest("[data-lazy-load]")) refreshSection(section);
            });
        } else {
            loadSection(section);
        }
    });
}

document.addEventListener("lazy:invalidate", (event) => {
    const scope = event.detail?.scope;
    document.querySelectorAll("[data-lazy-section]").forEach((section) => {
        if (!matchesScope(section, scope)) return;
        refreshSection(section);
    });
});

document.addEventListener("lazy:refresh", (event) => {
    const scope = event.detail?.scope;
    document.querySelectorAll("[data-lazy-section]").forEach((section) => {
        if (!matchesScope(section, scope)) return;
        refreshSection(section);
    });
});

window.addEventListener("pagehide", () => {
    pageGeneration++;
    document.querySelectorAll("[data-lazy-section]").forEach(abortSection);
});

initializeLazySections();
