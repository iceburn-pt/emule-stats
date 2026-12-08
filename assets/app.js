(() => {
    const form = document.getElementById('filter-form');
    const content = document.getElementById('dashboard-content');
    const qInput = document.getElementById('q-input');
    const clearQBtn = document.getElementById('clear-q-btn');
    const exportCsvLink = document.getElementById('export-csv-link');
    const exportJsonLink = document.getElementById('export-json-link');

    if (!form || !content) return;

    let activeTab = new URLSearchParams(window.location.search).get('tab') || 'files';
    let debounceTimer = null;
    let currentController = null;

    function updateClearButton() {
        if (!clearQBtn || !qInput) return;
        clearQBtn.classList.toggle('visible', qInput.value.trim().length > 0);
    }

    function getParams(overrides = {}) {
        const fd = new FormData(form);
        const params = new URLSearchParams();
        for (const [key, val] of fd.entries()) {
            if (typeof val === 'string' && val.trim() !== '') {
                params.set(key, val.trim());
            }
        }
        // Checkboxes
        if (!form.querySelector('input[name="regex"]')?.checked) {
            params.delete('regex');
        }
        if (activeTab && activeTab !== 'files') {
            params.set('tab', activeTab);
        } else {
            params.delete('tab');
        }
        for (const [k, v] of Object.entries(overrides)) {
            if (v === null || v === '' || v === undefined) {
                params.delete(k);
            } else {
                params.set(k, String(v));
            }
        }
        return params;
    }

    function syncExportLinks(params) {
        const csvParams = new URLSearchParams(params);
        csvParams.delete('page');
        csvParams.delete('tab');
        csvParams.set('export', 'csv');
        if (exportCsvLink) exportCsvLink.href = '?' + csvParams.toString();

        const jsonParams = new URLSearchParams(params);
        jsonParams.delete('page');
        jsonParams.delete('tab');
        jsonParams.set('export', 'json');
        if (exportJsonLink) exportJsonLink.href = '?' + jsonParams.toString();

        document.querySelectorAll('.lang-btn[data-lang-switch]').forEach((link) => {
            const lp = new URLSearchParams(params);
            lp.set('lang', link.dataset.langSwitch);
            link.href = '?' + lp.toString();
        });
    }

    function syncActivityChips() {
        const actInput = form.querySelector('input[name="activity"]');
        const current = actInput ? actInput.value : 'all';
        document.querySelectorAll('.chip[data-activity]').forEach((chip) => {
            chip.classList.toggle('active', chip.dataset.activity === current);
        });
    }

    function activateTab(tabName) {
        activeTab = tabName;
        content.querySelectorAll('.tab-btn').forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.tab === tabName);
        });
        content.querySelectorAll('.tab-panel').forEach((panel) => {
            panel.classList.toggle('active', panel.dataset.tabPanel === tabName);
        });
        const params = getParams();
        const url = params.toString() ? '?' + params.toString() : window.location.pathname;
        window.history.replaceState(null, '', url);
    }

    async function refresh(overrides = {}) {
        if (currentController) {
            currentController.abort();
        }
        currentController = new AbortController();

        const params = getParams(overrides);
        syncExportLinks(params);
        syncActivityChips();

        const url = params.toString() ? '?' + params.toString() : window.location.pathname;
        window.history.replaceState(null, '', url);

        const fetchParams = new URLSearchParams(params);
        fetchParams.set('partial', '1');

        content.classList.add('loading');
        try {
            const res = await fetch('?' + fetchParams.toString(), {
                signal: currentController.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const html = await res.text();
            content.innerHTML = html;
            activateTab(activeTab);
        } catch (err) {
            if (err.name !== 'AbortError') {
                console.error('Failed to refresh statistics:', err);
            }
        } finally {
            content.classList.remove('loading');
        }
    }

    // Search input live debounce
    if (qInput) {
        updateClearButton();
        qInput.addEventListener('input', () => {
            updateClearButton();
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                form.querySelector('input[name="page"]').value = '1';
                refresh({ page: '1' });
            }, 140);
        });
    }

    if (clearQBtn && qInput) {
        clearQBtn.addEventListener('click', () => {
            qInput.value = '';
            updateClearButton();
            qInput.focus();
            form.querySelector('input[name="page"]').value = '1';
            refresh({ page: '1' });
        });
    }

    // Form submit & filter changes
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        form.querySelector('input[name="page"]').value = '1';
        refresh({ page: '1' });
    });

    form.querySelectorAll('select, input[type="checkbox"], input[type="number"]').forEach((el) => {
        el.addEventListener('change', () => {
            form.querySelector('input[name="page"]').value = '1';
            refresh({ page: '1' });
        });
    });

    // Activity chips
    document.querySelectorAll('.chip[data-activity]').forEach((chip) => {
        chip.addEventListener('click', () => {
            const actInput = form.querySelector('input[name="activity"]');
            if (actInput) actInput.value = chip.dataset.activity || 'all';
            form.querySelector('input[name="page"]').value = '1';
            refresh({ page: '1' });
        });
    });

    // Reset all filters
    const resetBtn = document.getElementById('reset-filters-btn');
    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            if (qInput) qInput.value = '';
            updateClearButton();
            form.querySelectorAll('select').forEach((s) => {
                if (s.name === 'per_page') return;
                s.value = '';
            });
            form.querySelectorAll('input[type="number"]').forEach((i) => (i.value = ''));
            const rx = form.querySelector('input[name="regex"]');
            if (rx) rx.checked = false;
            const act = form.querySelector('input[name="activity"]');
            if (act) act.value = 'all';
            form.querySelector('input[name="page"]').value = '1';
            refresh({ page: '1' });
        });
    }

    // Event delegation inside #dashboard-content
    content.addEventListener('click', (e) => {
        const target = e.target;

        // Tab switch
        const tabBtn = target.closest('.tab-btn');
        if (tabBtn) {
            activateTab(tabBtn.dataset.tab);
            return;
        }

        // Copy button inside detail panel
        const copyBtn = target.closest('[data-copy]');
        if (copyBtn) {
            e.stopPropagation();
            const text = copyBtn.dataset.copy || '';
            const copiedLabel = document.documentElement.dataset.copiedText || 'Copied!';
            navigator.clipboard?.writeText(text).then(() => {
                const orig = copyBtn.textContent;
                copyBtn.textContent = copiedLabel;
                setTimeout(() => (copyBtn.textContent = orig), 1400);
            });
            return;
        }

        // Facet click inside breakdown tables (filter by category/ext/year/priority)
        const facetEl = target.closest('[data-set-filter]');
        if (facetEl) {
            const field = facetEl.dataset.setFilter;
            const val = facetEl.dataset.filterValue || '';
            const el = form.querySelector(`[name="${field}"]`);
            if (el) {
                el.value = val;
                form.querySelector('input[name="page"]').value = '1';
                activeTab = 'files';
                refresh({ page: '1' });
            }
            return;
        }

        // Clear filters button inside banner or empty state
        if (target.closest('[data-reset-all]')) {
            resetBtn?.click();
            return;
        }

        // Sortable column header
        const th = target.closest('th.sortable');
        if (th) {
            const col = th.dataset.sort;
            const sortInput = form.querySelector('input[name="sort"]');
            const dirInput = form.querySelector('input[name="dir"]');
            if (sortInput && dirInput) {
                if (sortInput.value === col) {
                    dirInput.value = dirInput.value === 'desc' ? 'asc' : 'desc';
                } else {
                    sortInput.value = col;
                    dirInput.value = col === 'name' ? 'asc' : 'desc';
                }
                form.querySelector('input[name="page"]').value = '1';
                refresh({ page: '1' });
            }
            return;
        }

        // Pagination button
        const pageBtn = target.closest('[data-page]');
        if (pageBtn) {
            const p = pageBtn.dataset.page;
            form.querySelector('input[name="page"]').value = p;
            refresh({ page: p });
            window.scrollTo({ top: 0, behavior: 'smooth' });
            return;
        }

        // Expandable file row
        const fileRow = target.closest('tr.file-row');
        if (fileRow && !target.closest('a, button, input')) {
            const detailId = fileRow.dataset.detailId;
            if (detailId) {
                const detailRow = document.getElementById(detailId);
                if (detailRow) detailRow.classList.toggle('open');
            }
        }
    });

    // Per-page selector inside pagination bar
    content.addEventListener('change', (e) => {
        const perPageSel = e.target.closest('select[data-per-page]');
        if (perPageSel) {
            const hiddenPerPage = form.querySelector('input[name="per_page"]');
            if (hiddenPerPage) hiddenPerPage.value = perPageSel.value;
            form.querySelector('input[name="page"]').value = '1';
            refresh({ page: '1', per_page: perPageSel.value });
        }
    });

    // Keyboard shortcut: "/" focuses search input
    document.addEventListener('keydown', (e) => {
        if (e.key === '/' && document.activeElement?.tagName !== 'INPUT' && document.activeElement?.tagName !== 'SELECT') {
            e.preventDefault();
            qInput?.focus();
            qInput?.select();
        }
    });

    // Initial tab activation
    activateTab(activeTab);
    syncExportLinks(getParams());
})();
