(() => {
    function addResponsiveTableLabels() {
        document.querySelectorAll('.table-wrapper > table').forEach((table) => {
            if (!table.tHead || table.tHead.rows.length === 0) return;

            const headerCells = Array.from(table.tHead.rows[table.tHead.rows.length - 1].cells);
            const labels = headerCells.map((cell) => cell.textContent.trim());
            table.querySelectorAll('tbody tr').forEach((row) => {
                Array.from(row.cells).forEach((cell, index) => {
                    if (
                        cell.tagName === 'TD'
                        && !cell.hasAttribute('data-label')
                        && !cell.hasAttribute('colspan')
                        && labels[index]
                    ) {
                        cell.dataset.label = labels[index];
                    }
                });
            });
        });
    }

    function highlightSearchResults() {
        const queryFromUrl = new URLSearchParams(window.location.search).get('q');
        const searchInput = document.querySelector('input[name="q"]');
        const query = (queryFromUrl || (searchInput ? searchInput.value : '')).trim();
        if (!query) return;

        const terms = query.toLocaleLowerCase().split(/\s+/).filter(Boolean);
        const matcher = new RegExp(
            terms.map((term) => term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|'),
            'gi'
        );
        const textNodes = [];

        document.querySelectorAll('.table-wrapper tbody').forEach((tableBody) => {
            const walker = document.createTreeWalker(tableBody, NodeFilter.SHOW_TEXT, {
                acceptNode(node) {
                    const parent = node.parentElement;
                    if (!parent || parent.closest('th,button,a,script,style,textarea,input,select,mark,.empty-message')) {
                        return NodeFilter.FILTER_REJECT;
                    }
                    const text = node.nodeValue.toLocaleLowerCase();
                    return terms.some((term) => text.includes(term))
                        ? NodeFilter.FILTER_ACCEPT
                        : NodeFilter.FILTER_REJECT;
                }
            });

            while (walker.nextNode()) textNodes.push(walker.currentNode);
        });

        textNodes.forEach((textNode) => {
            const text = textNode.nodeValue;
            const fragment = document.createDocumentFragment();
            let cursor = 0;
            let match;
            matcher.lastIndex = 0;

            while ((match = matcher.exec(text)) !== null) {
                fragment.append(document.createTextNode(text.slice(cursor, match.index)));
                const mark = document.createElement('mark');
                mark.className = 'search-highlight';
                mark.textContent = match[0];
                fragment.append(mark);
                cursor = match.index + match[0].length;
            }

            fragment.append(document.createTextNode(text.slice(cursor)));
            textNode.replaceWith(fragment);
        });
    }

    function initializePortalTables() {
        addResponsiveTableLabels();
        highlightSearchResults();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializePortalTables, { once: true });
    } else {
        initializePortalTables();
    }
})();
