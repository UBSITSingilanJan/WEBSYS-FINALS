(() => {
    const searchInput = document.getElementById('beneficiary-search');
    const clearButton = document.getElementById('beneficiary-search-clear');
    const resultCount = document.getElementById('beneficiary-result-count');
    const noResultsRow = document.getElementById('beneficiary-no-results');
    const rows = Array.from(document.querySelectorAll('.beneficiaries-table tbody tr[data-search]'));
    const searchableElements = rows.flatMap((row) =>
        Array.from(row.querySelectorAll('[data-searchable]'), (element) => ({
            element,
            row,
            text: element.textContent
        }))
    );

    function escapeRegExp(value) {
        return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function updateSearch() {
        const terms = searchInput.value.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean);
        const matcher = terms.length
            ? new RegExp(terms.map(escapeRegExp).join('|'), 'gi')
            : null;
        let visibleCount = 0;

        rows.forEach((row) => {
            const rowText = (row.dataset.search || '').toLocaleLowerCase();
            const matches = terms.every((term) => rowText.includes(term));
            row.hidden = !matches;
            if (matches) visibleCount += 1;
        });

        searchableElements.forEach(({ element, row, text }) => {
            element.replaceChildren();
            if (!matcher || row.hidden) {
                element.textContent = text;
                return;
            }

            let cursor = 0;
            let match;
            matcher.lastIndex = 0;
            while ((match = matcher.exec(text)) !== null) {
                element.append(document.createTextNode(text.slice(cursor, match.index)));
                const mark = document.createElement('mark');
                mark.textContent = match[0];
                element.append(mark);
                cursor = match.index + match[0].length;
            }
            element.append(document.createTextNode(text.slice(cursor)));
        });

        const query = searchInput.value.trim();
        clearButton.hidden = !query;
        noResultsRow.hidden = !query || visibleCount > 0;
        resultCount.textContent = query
            ? `Showing ${visibleCount} of ${rows.length} beneficiaries`
            : `${rows.length} beneficiaries`;
    }

    searchInput.addEventListener('input', updateSearch);
    clearButton.addEventListener('click', () => {
        searchInput.value = '';
        updateSearch();
        searchInput.focus();
    });
})();
