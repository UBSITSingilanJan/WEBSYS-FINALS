/*
 * Barangay portal UI helpers (shared by resident, worker and admin pages).
 *
 *  - Adds an icon and a colour tone to buttons based on what they do
 *    (red = delete / reject / deactivate, green = approve / verify / accept).
 *  - Adds icons to the sidebar links.
 *  - Highlights the searched words inside tables and lists, and lets the
 *    user filter long tables instantly while typing.
 *  - Asks for confirmation before destructive actions.
 *  - Lets the user dismiss status messages.
 *
 * The script only decorates existing markup: pages keep working without it.
 */
(function () {
    'use strict';

    var ICONS = {
        home: '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/>',
        user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
        users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8"/><path d="M18 14.3c2.1.7 3.5 2.8 3.5 5.7"/>',
        clipboard: '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1"/><path d="M9 11h6M9 15h4"/>',
        list: '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="3.5" cy="6" r="1"/><circle cx="3.5" cy="12" r="1"/><circle cx="3.5" cy="18" r="1"/>',
        gift: '<rect x="3" y="8" width="18" height="5"/><path d="M5 13v8h14v-8M12 8v13"/><path d="M12 8S10.5 3 8 3.5 7 8 12 8zm0 0s1.5-5 4-4.5S17 8 12 8z"/>',
        award: '<circle cx="12" cy="9" r="6"/><path d="m8.5 14-1.5 7 5-3 5 3-1.5-7"/>',
        house: '<path d="M3 11 12 4l9 7"/><path d="M6 10v10h12V10"/><rect x="10" y="14" width="4" height="6"/>',
        truck: '<rect x="2" y="6" width="12" height="10"/><path d="M14 9h4l4 4v3h-8"/><circle cx="6.5" cy="18" r="2"/><circle cx="17.5" cy="18" r="2"/>',
        megaphone: '<path d="M3 10v4h3l7 5V5L6 10H3z"/><path d="M17 8.5a5 5 0 0 1 0 7"/><path d="M19.5 6a8.5 8.5 0 0 1 0 12"/>',
        scale: '<path d="M12 3v18M5 21h14M7 6h10"/><path d="m7 6-3 7a3 3 0 0 0 6 0L7 6zm10 0-3 7a3 3 0 0 0 6 0l-3-7z"/>',
        file: '<path d="M14 3H6v18h12V7z"/><path d="M14 3v4h4M9 13h6M9 17h6"/>',
        certificate: '<rect x="3" y="4" width="18" height="13" rx="1.5"/><path d="M7 9h10M7 12.5h6"/><path d="m15 17 1 4 1.5-1.2L19 21l1-4"/>',
        chart: '<path d="M3 21h18"/><rect x="5" y="11" width="3" height="7"/><rect x="10.5" y="6" width="3" height="12"/><rect x="16" y="13" width="3" height="5"/>',
        logout: '<path d="M15 4h4v16h-4"/><path d="M10 8l-4 4 4 4M6 12h11"/>',
        lock: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        x: '<path d="M6 6l12 12M18 6 6 18"/>',
        plus: '<path d="M12 5v14M5 12h14"/>',
        edit: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
        trash: '<path d="M4 7h16"/><path d="M10 11v6M14 11v6"/><path d="M6 7l1 14h10l1-14"/><path d="M9 7V4h6v3"/>',
        check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
        checkCircle: '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 3 3 5-6"/>',
        ban: '<circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/>',
        eye: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        printer: '<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="1.5"/><path d="M6 14h12v7H6z"/>',
        save: '<path d="M5 3h11l3 3v15H5z"/><path d="M8 3v5h7V3M8 21v-7h8v7"/>',
        upload: '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v4h16v-4"/>',
        download: '<path d="M12 4v12M7 11l5 5 5-5"/><path d="M4 16v4h16v-4"/>',
        link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        send: '<path d="M21 3 10 14"/><path d="m21 3-7 18-4-7-7-4z"/>',
        arrowLeft: '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        arrowRight: '<path d="M5 12h14M13 6l6 6-6 6"/>',
        refresh: '<path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/>',
        shield: '<path d="M12 3 4 6v6c0 5 3.4 8 8 9 4.6-1 8-4 8-9V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/>',
        filter: '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>',
        history: '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5M12 7v5l3 2"/>',
        money: '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M6 10v4M18 10v4"/>',
        alert: '<path d="M12 3 2 21h20z"/><path d="M12 10v5M12 18h.01"/>',
        info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>',
        bell: '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
        wallet: '<path d="M3 7h15a3 3 0 0 1 3 3v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M3 7l12-4v4"/><circle cx="16.5" cy="14" r="1.3"/>',
        image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
        key: '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M16 7l3 3"/>'
    };

    function svg(name, extraClass) {
        var body = ICONS[name];
        if (!body) {
            return null;
        }
        var wrapper = document.createElement('span');
        wrapper.innerHTML = '<svg class="ui-icon' + (extraClass ? ' ' + extraClass : '') +
            '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" ' +
            'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + body + '</svg>';
        return wrapper.firstChild;
    }

    window.BarangayUI = { icon: svg };

    /* ---------------------------------------------------------------
     * 1. Explicit icons: <i data-icon="name"></i>
     * ------------------------------------------------------------- */
    function fillExplicitIcons(root) {
        root.querySelectorAll('[data-icon]').forEach(function (holder) {
            if (holder.querySelector('svg')) {
                return;
            }
            var icon = svg(holder.getAttribute('data-icon'));
            if (icon) {
                holder.appendChild(icon);
                holder.classList.add('ui-icon-holder');
            }
        });
    }

    /* ---------------------------------------------------------------
     * 2. Sidebar icons, chosen from the link target.
     * ------------------------------------------------------------- */
    var SIDEBAR_RULES = [
        [/logout/, 'logout'],
        [/notification/, 'bell'],
        [/budget/, 'wallet'],
        [/announcement/, 'megaphone'],
        [/change_password/, 'lock'],
        [/application\/index|apply/, 'send'],
        [/(^|\/)index\.php$/, 'home'],
        [/profile/, 'user'],
        [/programs/, 'gift'],
        [/kp_complaint|barangay_complaint|complaints\.php/, 'scale'],
        [/report_complaint|reports\.php/, 'megaphone'],
        [/print_report/, 'printer'],
        [/certificate/, 'certificate'],
        [/resident_management|resident_record/, 'users'],
        [/applications/, 'clipboard'],
        [/beneficiar/, 'award'],
        [/household/, 'house'],
        [/distribution/, 'truck'],
        [/add_worker/, 'plus']
    ];

    function decorateSidebar() {
        document.querySelectorAll('.sidebar a').forEach(function (link) {
            if (link.querySelector('svg')) {
                return;
            }
            var href = (link.getAttribute('href') || '').split('?')[0];
            for (var i = 0; i < SIDEBAR_RULES.length; i++) {
                if (SIDEBAR_RULES[i][0].test(href)) {
                    var icon = svg(SIDEBAR_RULES[i][1], 'ui-nav-icon');
                    link.insertBefore(icon, link.firstChild);
                    break;
                }
            }
        });
    }

    /* ---------------------------------------------------------------
     * 3. Action buttons: icon + colour tone from the label.
     *    Order matters: the first matching rule wins.
     * ------------------------------------------------------------- */
    var ACTION_RULES = [
        [/^(log ?out|sign out)/i, 'logout', null],
        [/print/i, 'printer', null],
        [/\b(delete|remove)\b/i, 'trash', 'danger'],
        [/\bdeactivate\b/i, 'ban', 'danger'],
        [/\b(reject|decline|mark invalid|not verified|deny)\b/i, 'x', 'danger'],
        [/\breactivate\b/i, 'refresh', 'success'],
        [/\bassess/i, 'clipboard', null],
        [/\b(approve|accept|verify|valid|confirm|acknowledg)/i, 'checkCircle', 'success'],
        [/^\s*release\b/i, 'money', null],
        [/\bsearch\b/i, 'search', null],
        [/\b(clear|reset)\b/i, 'x', 'neutral'],
        [/^\s*(cancel|close)\b/i, 'x', 'neutral'],
        [/\bback\b/i, 'arrowLeft', 'neutral'],
        [/\b(interview|schedule)\b/i, 'calendar', null],
        [/\blink\b/i, 'link', null],
        [/\b(upload|attach)\b/i, 'upload', null],
        [/\b(export|download|csv)\b/i, 'download', null],
        [/\b(edit|update|change)\b/i, 'edit', null],
        [/\b(add|new|create|register|record walk|file a)\b/i, 'plus', null],
        [/\b(submit|send|apply)\b/i, 'send', null],
        [/\b(save|record)\b/i, 'save', null],
        [/\b(view|open|details|history|manage|review)\b/i, 'eye', null],
        [/\b(sign in|log ?in)\b/i, 'key', null]
    ];

    var ACTION_SELECTOR = [
        'button', 'input[type="submit"]', 'summary.release-toggle', 'summary.distribution-panel-toggle',
        'a.btn', 'a.btn-primary', 'a.btn-secondary', 'a.search-clear', 'a.small-action-btn',
        'a.open-record-btn', 'a.resident-link', 'a.form-btn', 'a.form-btn-secondary',
        '.resident-actions a', '.topbar a', 'a.complaint-overview-link', 'a.ui-btn'
    ].join(',');

    var SKIP_SELECTOR = [
        '.sidebar', '.hamburger', '[data-no-icon]', '.remove-requirement', '.add-requirement',
        '[role="tab"]', '.complaint-report-filter', '.resident-complaint-filter', '.ui-alert-close',
        '.ui-table-filter', '.sign-in-button'
    ].join(',');

    var EXPLICIT_TONE = /btn-danger|deactivate-account|complaint-invalid-action|complaint-valid-action|reactivate-account|ui-tone-/;

    function isTransparent(color) {
        return !color || color === 'transparent' || /rgba\(\s*0,\s*0,\s*0,\s*0\s*\)/.test(color);
    }

    function decorateActions(root) {
        root.querySelectorAll(ACTION_SELECTOR).forEach(function (el) {
            if (el.dataset.uiDecorated || el.closest(SKIP_SELECTOR) || el.matches(SKIP_SELECTOR)) {
                return;
            }
            el.dataset.uiDecorated = '1';
            var label = (el.tagName === 'INPUT' ? el.value : el.textContent || '').replace(/\s+/g, ' ').trim();
            if (!label || label.length > 48) {
                return;
            }
            var rule = null;
            for (var i = 0; i < ACTION_RULES.length; i++) {
                if (ACTION_RULES[i][0].test(label)) {
                    rule = ACTION_RULES[i];
                    break;
                }
            }
            if (!rule) {
                return;
            }

            if (el.tagName !== 'INPUT' && !el.querySelector('svg')) {
                // Remove leading text symbols such as "+ Add Worker" now that there is an icon.
                var first = el.firstChild;
                while (first && first.nodeType === 3 && !first.nodeValue.trim()) {
                    first = first.nextSibling;
                }
                if (first && first.nodeType === 3) {
                    first.nodeValue = first.nodeValue.replace(/^\s*[+✓✔×]\s*/, '');
                }
                el.insertBefore(svg(rule[1]), el.firstChild);
                el.classList.add('ui-has-icon');
            }

            var tone = rule[2];
            if (tone && !EXPLICIT_TONE.test(el.className)) {
                el.classList.add('ui-tone-' + tone);
                if (el.classList.contains('ui-btn-outline') || isTransparent(getComputedStyle(el).backgroundColor)) {
                    el.classList.add('ui-outline');
                }
            }

            // Ask before destructive submits that have no confirmation yet.
            if (
                tone === 'danger' &&
                (el.type === 'submit' || el.tagName === 'INPUT') &&
                !el.getAttribute('onclick') &&
                !(el.form && el.form.getAttribute('onsubmit')) &&
                !el.hasAttribute('data-no-confirm')
            ) {
                el.addEventListener('click', function (event) {
                    var message = el.getAttribute('data-confirm') ||
                        ('Are you sure you want to ' + label.toLowerCase() + '? This cannot be undone.');
                    if (!window.confirm(message)) {
                        event.preventDefault();
                    }
                });
            }
        });
    }

    /* ---------------------------------------------------------------
     * 4. Search highlighting and instant table filtering.
     * ------------------------------------------------------------- */
    var HIGHLIGHT_SCOPE = [
        'table tbody', '.complaint-list', '.resident-complaint-list', '.program-card',
        '.certificate-review-item', '.recent-list', '.ui-searchable'
    ].join(',');

    function escapeRegExp(value) {
        return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function clearHighlights(scope) {
        scope.querySelectorAll('mark.ui-hl').forEach(function (mark) {
            var parent = mark.parentNode;
            parent.replaceChild(document.createTextNode(mark.textContent), mark);
            parent.normalize();
        });
    }

    function highlight(scope, query) {
        clearHighlights(scope);
        var terms = query.trim().split(/\s+/).filter(function (t) { return t.length > 0; });
        if (!terms.length) {
            return 0;
        }
        var pattern = new RegExp('(' + terms.map(escapeRegExp).join('|') + ')', 'gi');
        var walker = document.createTreeWalker(scope, NodeFilter.SHOW_TEXT, {
            acceptNode: function (node) {
                if (!node.nodeValue.trim()) {
                    return NodeFilter.FILTER_REJECT;
                }
                var parent = node.parentNode;
                if (!parent || parent.closest('script, style, select, option, textarea, button, input, mark, .ui-no-highlight, svg')) {
                    return NodeFilter.FILTER_REJECT;
                }
                pattern.lastIndex = 0;
                return pattern.test(node.nodeValue) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT;
            }
        });
        var nodes = [];
        while (walker.nextNode()) {
            nodes.push(walker.currentNode);
        }
        var count = 0;
        nodes.forEach(function (node) {
            var fragment = document.createDocumentFragment();
            var parts = node.nodeValue.split(pattern);
            parts.forEach(function (part, index) {
                if (!part) {
                    return;
                }
                if (index % 2 === 1) {
                    var mark = document.createElement('mark');
                    mark.className = 'ui-hl';
                    mark.textContent = part;
                    fragment.appendChild(mark);
                    count++;
                } else {
                    fragment.appendChild(document.createTextNode(part));
                }
            });
            node.parentNode.replaceChild(fragment, node);
        });
        return count;
    }

    function dataRows(table) {
        return Array.prototype.filter.call(table.tBodies.length ? table.tBodies[0].rows : [], function (row) {
            return !row.classList.contains('ui-filter-empty') && !row.querySelector('.empty-message, td[colspan]');
        });
    }

    function filterTable(table, query) {
        var terms = query.toLowerCase().trim().split(/\s+/).filter(Boolean);
        var rows = dataRows(table);
        var visible = 0;
        rows.forEach(function (row) {
            var text = row.textContent.toLowerCase();
            var match = terms.every(function (term) { return text.indexOf(term) !== -1; });
            row.hidden = !match;
            if (match) {
                visible++;
            }
        });
        var emptyRow = table.querySelector('tr.ui-filter-empty');
        if (!emptyRow && table.tBodies.length) {
            emptyRow = table.tBodies[0].insertRow(-1);
            emptyRow.className = 'ui-filter-empty';
            var cell = emptyRow.insertCell(0);
            cell.colSpan = table.rows[0] ? table.rows[0].cells.length : 1;
            cell.className = 'empty-message';
            cell.textContent = 'No records match your search.';
        }
        if (emptyRow) {
            emptyRow.hidden = visible > 0 || rows.length === 0;
        }
        return { visible: visible, total: rows.length };
    }

    function scopesFor(container) {
        var scopes = Array.prototype.slice.call(container.querySelectorAll(HIGHLIGHT_SCOPE));
        return scopes.filter(function (scope) {
            return !scopes.some(function (other) { return other !== scope && other.contains(scope); });
        });
    }

    function wireSearchForms() {
        var inputs = document.querySelectorAll(
            '.main-content .search-input, .main-content input[type="search"], .main-content input[name="q"]:not([type="hidden"]), .main-content input[name="search"]:not([type="hidden"])'
        );
        inputs.forEach(function (input) {
            if (input.dataset.uiSearch) {
                return;
            }
            input.dataset.uiSearch = '1';
            var container = input.closest('.panel') || input.closest('.main-content');
            if (!container) {
                return;
            }
            var initial = input.value.trim();
            var status = document.createElement('span');
            status.className = 'ui-search-status';
            status.setAttribute('aria-live', 'polite');
            var form = input.form;
            if (form) {
                form.appendChild(status);
            } else {
                input.insertAdjacentElement('afterend', status);
            }

            function apply(query, live) {
                var marks = 0;
                scopesFor(container).forEach(function (scope) {
                    marks += highlight(scope, query);
                });
                var result = null;
                if (live) {
                    container.querySelectorAll('table').forEach(function (table) {
                        if (table.tBodies.length) {
                            var r = filterTable(table, query);
                            result = result ? { visible: result.visible + r.visible, total: result.total + r.total } : r;
                        }
                    });
                }
                if (!query.trim()) {
                    status.textContent = '';
                } else if (result) {
                    status.textContent = result.visible + ' of ' + result.total + ' shown';
                } else {
                    status.textContent = marks ? marks + ' match' + (marks === 1 ? '' : 'es') + ' highlighted' : 'No matches on this page';
                }
            }

            if (initial) {
                apply(initial, false);
            }

            var timer = null;
            input.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(function () { apply(input.value, true); }, 120);
            });
        });

        // "/" jumps to the page search box.
        document.addEventListener('keydown', function (event) {
            if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }
            var target = event.target;
            if (target.closest && target.closest('input, textarea, select, [contenteditable="true"]')) {
                return;
            }
            var first = document.querySelector('.main-content .search-input, .main-content input[type="search"], .ui-table-filter input');
            if (first) {
                event.preventDefault();
                first.focus();
                first.select();
            }
        });
    }

    /* A quick filter box above long tables that have no search box of their own. */
    function addTableFilters() {
        document.querySelectorAll('.main-content .table-wrapper').forEach(function (wrapper) {
            var table = wrapper.querySelector('table');
            if (!table || wrapper.dataset.uiFilter || wrapper.closest('[data-no-filter]')) {
                return;
            }
            var container = wrapper.closest('.panel, details, section') || wrapper.parentNode;
            if (container.querySelector('.search-input, input[type="search"], input[name="q"]:not([type="hidden"])')) {
                return;
            }
            if (dataRows(table).length < 6) {
                return;
            }
            wrapper.dataset.uiFilter = '1';
            var box = document.createElement('label');
            box.className = 'ui-table-filter';
            box.appendChild(svg('filter'));
            var input = document.createElement('input');
            input.type = 'text';
            input.placeholder = 'Filter this table…';
            input.setAttribute('aria-label', 'Filter this table');
            box.appendChild(input);
            var count = document.createElement('span');
            count.className = 'ui-search-status';
            box.appendChild(count);
            wrapper.parentNode.insertBefore(box, wrapper);
            var timer = null;
            input.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(function () {
                    var result = filterTable(table, input.value);
                    highlight(table.tBodies[0], input.value);
                    count.textContent = input.value.trim() ? result.visible + ' of ' + result.total + ' shown' : '';
                }, 120);
            });
        });
    }

    /* ---------------------------------------------------------------
     * 5. Dismissible status messages.
     * ------------------------------------------------------------- */
    function dismissibleAlerts() {
        document.querySelectorAll('.main-content [role="status"], .main-content [role="alert"]').forEach(function (alert) {
            if (alert.querySelector('.ui-alert-close') || alert.classList.contains('ui-search-status') || alert.closest('.ui-search-status')) {
                return;
            }
            if (alert.matches('.panel, .alert-message, .resident-notice, .complaint-alert, .ui-alert')) {
                var close = document.createElement('button');
                close.type = 'button';
                close.className = 'ui-alert-close';
                close.setAttribute('aria-label', 'Dismiss message');
                close.appendChild(svg('x'));
                close.addEventListener('click', function () { alert.remove(); });
                alert.classList.add('ui-dismissible');
                alert.appendChild(close);
            }
        });
    }

    /* ---------------------------------------------------------------
     * 6. Phone layout: label every table cell with its column name so
     *    rows can be shown as stacked cards on small screens.
     * ------------------------------------------------------------- */
    function labelTableCells(root) {
        root.querySelectorAll('table.applicant-table').forEach(function (table) {
            var headers = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) {
                return th.textContent.replace(/\s+/g, ' ').trim();
            });
            if (!headers.length) {
                return;
            }
            table.classList.add('ui-stack-table');
            table.querySelectorAll('tbody tr').forEach(function (row) {
                var index = 0;
                Array.prototype.forEach.call(row.children, function (cell) {
                    if (!cell.hasAttribute('data-label') && headers[index] && !(cell.colSpan > 1)) {
                        cell.setAttribute('data-label', headers[index]);
                    }
                    index += cell.colSpan || 1;
                });
            });
        });
    }

    function init() {
        labelTableCells(document);
        fillExplicitIcons(document);
        decorateSidebar();
        decorateActions(document);
        wireSearchForms();
        addTableFilters();
        dismissibleAlerts();

        // Decorate buttons that pages reveal later (for example toggled review forms).
        if ('MutationObserver' in window) {
            var pending = false;
            new MutationObserver(function () {
                if (pending) {
                    return;
                }
                pending = true;
                requestAnimationFrame(function () {
                    pending = false;
                    labelTableCells(document);
                    fillExplicitIcons(document);
                    decorateActions(document);
                });
            }).observe(document.body, { childList: true, subtree: true });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
