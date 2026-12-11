const questionWords = new Set([
    'a', 'an', 'and', 'are', 'but', 'can', 'cannot', 'cant', 'could', 'did', 'do', 'does', 'dont',
    'for', 'how', 'i', 'in', 'is', 'it', 'me', 'my', 'of', 'on', 'please', 'should',
    'still', 'the', 'to', 'what', 'when', 'where', 'which', 'who', 'why', 'will', 'with', 'wont',
    'would', 'you', 'your',
]);

function normalizeSearch(text) {
    return text.toLowerCase()
        .replace(/['’]/g, '')
        .replace(/[^\p{L}\p{N}]+/gu, ' ')
        .replace(/\b(?:apply|application|applications|requests)\b/g, 'request')
        .trim();
}

function initializeHelpSearch() {
    const search = document.getElementById('help-search');
    if (!search) return;
    const input = search.querySelector('input');
    const categories = document.getElementById('help-categories');
    const popular = document.getElementById('help-popular');
    const results = document.getElementById('help-results');
    const heading = results.querySelector('h2');
    const articles = Array.from(results.querySelectorAll('[data-category] details'), card => ({
        card,
        text: normalizeSearch(card.closest('[data-category]').dataset.category + ' ' + card.textContent),
    }));

    function filterArticles() {
        const query = input.value.trim();
        categories.hidden = popular.hidden = Boolean(query);
        results.hidden = !query;
        if (!query) return;

        const words = normalizeSearch(query).split(/\s+/).filter(word => word && !questionWords.has(word));
        let count = 0;
        for (const { card, text } of articles) {
            card.hidden = words.length === 0 || !words.every(word => text.includes(word));
            card.open = false;
            if (!card.hidden) count++;
        }

        heading.textContent = count
            ? `Search results (${count})`
            : 'No matching articles. Try another search or open a ticket below.';
    }

    input.addEventListener('input', filterArticles);
    for (const link of document.querySelectorAll('[data-help-topic]')) {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            input.value = link.dataset.helpTopic;
            input.focus();
            filterArticles();
        });
    }

    filterArticles();
}

initializeHelpSearch();
document.addEventListener('citizen:content-swapped', initializeHelpSearch);
