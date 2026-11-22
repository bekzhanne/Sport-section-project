// Dynamic sport-section catalog (sections.php).
// Progressive enhancement: the GET form and pagination links work without JS; with JS, every
// filter change fetches api/sections.php and re-renders the results without a page reload.
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('catalog-form');
    const results = document.getElementById('catalog-results');
    const pagination = document.getElementById('catalog-pagination');
    const summary = document.getElementById('catalog-summary');
    if (!form || !results || !pagination || !summary || !window.fetch) return;

    const apiUrl = form.dataset.api;
    const pageUrl = form.getAttribute('action');
    const clearLink = form.querySelector('.catalog-clear');
    let currentPage = Number(new URLSearchParams(window.location.search).get('page')) || 1;
    let controller = null;
    let requestId = 0;
    let debounceTimer = null;

    // Form fields → query parameters, without empty values or defaults (keeps URLs short).
    function buildParams(page) {
        const params = new URLSearchParams();
        const data = new FormData(form);
        const q = String(data.get('q') || '').trim();
        if (q) params.set('q', q);
        for (const key of ['instructor_id', 'venue_id']) {
            const value = String(data.get(key) || '');
            if (value) params.set(key, value);
        }
        if (data.get('available')) params.set('available', '1');
        const sort = String(data.get('sort') || 'name_asc');
        if (sort !== 'name_asc') params.set('sort', sort);
        if (page > 1) params.set('page', String(page));
        return params;
    }

    function hasActiveFilters(params) {
        return ['q', 'instructor_id', 'venue_id', 'available'].some(key => params.has(key));
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text; // dynamic text always via textContent
        return node;
    }

    function metaRow(label, value) {
        const row = el('div');
        row.append(el('dt', '', label));
        const dd = el('dd');
        if (value instanceof Node) dd.append(value); else dd.textContent = value;
        row.append(dd);
        return row;
    }

    function renderCard(section) {
        const card = el('article', 'section-card');
        const body = el('div', 'section-card-body');
        body.append(el('p', 'section-card-label', 'KBTU Sports'));
        body.append(el('h2', '', section.name));
        body.append(el('p', '', section.description));

        let instructor = section.instructor;
        if (section.instructor_url) {
            instructor = el('a', 'text-link', section.instructor);
            instructor.href = section.instructor_url;
        }

        const meta = el('dl', 'section-card-meta');
        meta.append(
            metaRow('Instructor', instructor),
            metaRow('Location', section.location),
            metaRow('Places', `${section.available_places} available`),
        );
        body.append(meta);

        const link = el('a', 'btn btn-navy section-card-link', section.has_membership ? 'View schedule' : 'View details');
        link.href = section.url;
        card.append(body, link);
        return card;
    }

    function pageLink(label, page, params, options = {}) {
        if (options.disabled || options.current) {
            const span = el('span', `pagination-link ${options.current ? 'is-current' : 'is-disabled'}`, label);
            if (options.current) span.setAttribute('aria-current', 'page');
            else span.setAttribute('aria-hidden', 'true');
            return span;
        }
        const linkParams = new URLSearchParams(params);
        if (page > 1) linkParams.set('page', String(page)); else linkParams.delete('page');
        const link = el('a', 'pagination-link', label);
        link.href = pageUrl + (linkParams.toString() ? `?${linkParams}` : '');
        link.dataset.page = String(page);
        return link;
    }

    function renderPagination(page, totalPages, params) {
        pagination.replaceChildren();
        if (totalPages <= 1) return;

        const nav = el('nav', 'pagination');
        nav.setAttribute('aria-label', 'Pagination');
        nav.append(pageLink('← Prev', page - 1, params, { disabled: page <= 1 }));

        const numbers = new Set([1, totalPages]);
        for (let n = Math.max(1, page - 2); n <= Math.min(totalPages, page + 2); n++) numbers.add(n);
        let previous = 0;
        [...numbers].sort((a, b) => a - b).forEach(n => {
            if (n - previous > 1) {
                const gap = el('span', 'pagination-gap', '…');
                gap.setAttribute('aria-hidden', 'true');
                nav.append(gap);
            }
            nav.append(pageLink(String(n), n, params, { current: n === page }));
            previous = n;
        });

        nav.append(pageLink('Next →', page + 1, params, { disabled: page >= totalPages }));
        pagination.append(nav);
    }

    function renderResults(data, params) {
        const { items, pagination: info } = data;
        const filtered = hasActiveFilters(params) || info.page > 1;

        if (!items.length) {
            results.replaceChildren(el('div', 'empty-state', filtered ? 'No sections match your search.' : 'There are no active sport sections yet.'));
        } else {
            const grid = el('div', 'section-grid');
            items.forEach(section => grid.append(renderCard(section)));
            results.replaceChildren(grid);
        }

        const noun = info.total === 1 ? 'section' : 'sections';
        summary.textContent = `${info.total} ${noun} found` + (info.total_pages > 1 ? ` · page ${info.page} of ${info.total_pages}` : '');
        renderPagination(info.page, info.total_pages, params);
        if (clearLink) clearLink.hidden = !hasActiveFilters(params);
    }

    function renderError(message) {
        const box = el('div', 'empty-state catalog-error');
        box.setAttribute('role', 'alert');
        box.append(el('p', '', message));
        const retry = el('button', 'btn btn-outline-navy', 'Try again');
        retry.type = 'button';
        retry.addEventListener('click', () => load(currentPage));
        box.append(retry);
        results.replaceChildren(box);
        pagination.replaceChildren();
        summary.textContent = '';
    }

    async function load(page, { scroll = false } = {}) {
        const params = buildParams(page);
        const id = ++requestId;

        // Cancel the previous request; the id check below also ignores any late, older answer.
        controller?.abort();
        controller = new AbortController();

        results.setAttribute('aria-busy', 'true');
        results.classList.add('is-loading');
        history.replaceState(null, '', pageUrl + (params.toString() ? `?${params}` : ''));

        try {
            const response = await fetch(`${apiUrl}?${params}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            const payload = await response.json().catch(() => null);
            if (id !== requestId) return;

            if (!response.ok || !payload || !payload.ok) {
                throw new Error(payload?.error?.message || `Request failed (HTTP ${response.status}).`);
            }

            currentPage = payload.data.pagination.page;
            renderResults(payload.data, params);
            if (scroll) form.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (error) {
            if (error.name === 'AbortError' || id !== requestId) return;
            renderError(error instanceof TypeError
                ? 'Could not reach the server. Check your connection and try again.'
                : error.message);
        } finally {
            if (id === requestId) {
                results.setAttribute('aria-busy', 'false');
                results.classList.remove('is-loading');
            }
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        clearTimeout(debounceTimer);
        load(1);
    });

    // Typing waits 300 ms of quiet; selects and the checkbox apply immediately. Filters reset to page 1.
    form.addEventListener('input', event => {
        if (event.target.name !== 'q') return;
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => load(1), 300);
    });
    form.addEventListener('change', event => {
        if (event.target.name === 'q') return;
        clearTimeout(debounceTimer);
        load(1);
    });

    clearLink?.addEventListener('click', event => {
        event.preventDefault();
        form.reset();
        form.querySelectorAll('input[type="search"]').forEach(input => { input.value = ''; });
        form.querySelectorAll('select').forEach(select => { select.selectedIndex = 0; });
        form.querySelectorAll('input[type="checkbox"]').forEach(box => { box.checked = false; });
        load(1);
    });

    pagination.addEventListener('click', event => {
        const link = event.target.closest('a[data-page]');
        if (!link) return;
        event.preventDefault();
        load(Number(link.dataset.page), { scroll: true });
    });
});
