(() => {
    let theme = 'system';
    try {
        const stored = localStorage.getItem('glance.theme');
        if (stored === 'light' || stored === 'dark') theme = stored;
    } catch {
        // The dashboard follows the system setting when storage is blocked.
    }
    document.documentElement.dataset.theme = theme;
})();

document.addEventListener('DOMContentLoaded', () => {
    const workspace = document.getElementById('glance-workspace');
    const stage = document.getElementById('glance-content');
    const languages = document.getElementById('glance-languages');
    const sidebar = document.getElementById('glance-nav');
    const toggle = sidebar.querySelector('summary');
    const panel = document.getElementById('glance-nav-panel');
    const links = [...panel.querySelectorAll('.panel-links a')];
    const theme = document.getElementById('glance-theme');
    const compact = window.matchMedia('(max-width: 767px)');
    const systemDark = window.matchMedia('(prefers-color-scheme: dark)');
    const filterStatus = panel.querySelector('[data-filter-status]');
    const filterForms = [...panel.querySelectorAll('form[data-filter-form]')].map((form) => ({
        form,
        fields: [...form.querySelectorAll('input:not([type="hidden"]), select')],
        countdown: form.querySelector('[data-filter-countdown]'),
        rangeError: form.querySelector('[data-filter-date-error]'),
    }));
    let filterTimeout;
    let filterTick;
    let activeCountdown;

    function darkMode() {
        const selected = document.documentElement.dataset.theme;
        return selected === 'dark' || (selected === 'system' && systemDark.matches);
    }

    function syncThemeButton() {
        theme.setAttribute('aria-pressed', String(darkMode()));
    }

    function syncSidebar() {
        stage.inert = compact.matches && sidebar.open;
    }

    function closeSidebar() {
        sidebar.open = false;
        syncSidebar();
        toggle.focus({ preventScroll: true });
    }

    function highlightMetric() {
        const pageLinks = links.filter((link) => link.pathname === location.pathname);
        const selected = pageLinks.find((link) => link.hash === location.hash) ?? pageLinks.find((link) => !link.hash);
        for (const link of links) {
            if (link === selected) link.setAttribute('aria-current', link.hash ? 'location' : 'page');
            else link.removeAttribute('aria-current');
        }
    }

    function restoreFilterPosition() {
        try {
            const position = sessionStorage.getItem('glance.sidebar-scroll');
            sessionStorage.removeItem('glance.sidebar-scroll');
            if (position !== null) panel.scrollTop = Number(position);
        } catch {
            // The sidebar starts at the top when storage is blocked.
        }
    }

    function rememberFilterPosition() {
        try {
            sessionStorage.setItem('glance.sidebar-scroll', String(panel.scrollTop));
        } catch {
            // Filters work without saving the sidebar scroll position.
        }
    }

    function changedFilters() {
        return filterForms.filter(({ fields }) => fields.some((field) => {
            const initial = field instanceof HTMLSelectElement
                ? [...field.options].find((option) => option.defaultSelected)?.value ?? field.options[0]?.value
                : field.defaultValue;
            return field.value !== initial || field.validity.badInput;
        }));
    }

    function validFilters(filters) {
        return filters.every(({ fields }) => fields.every((field) => field.validity.valid));
    }

    function clearFilterCountdown() {
        clearTimeout(filterTimeout);
        clearInterval(filterTick);
        if (activeCountdown) activeCountdown.hidden = true;
        filterStatus.textContent = '';
    }

    function applyFilters() {
        clearFilterCountdown();
        const [first, ...others] = changedFilters();
        if (!first || !validFilters([first, ...others])) return;

        const url = new URL(first.form.action);
        const query = new URLSearchParams(new FormData(first.form));
        for (const { form, fields } of others) {
            for (const field of [...fields, ...form.querySelectorAll('[data-filter-value]')]) {
                query.set(field.name, field.value);
            }
        }
        if (query.get('geo') === '') query.delete('geo');
        url.search = query.toString();
        rememberFilterPosition();
        window.location.assign(url);
    }

    for (const filter of filterForms) {
        filter.form.addEventListener('input', () => {
            if (filter.rangeError) {
                const [from, to] = filter.fields;
                to.setCustomValidity('');
                const reversed = from.validity.valid && to.validity.valid && from.value > to.value;
                filter.rangeError.hidden = !reversed;
                if (reversed) to.setCustomValidity(filter.rangeError.textContent);
            }

            clearFilterCountdown();
            const pending = changedFilters();
            if (pending.length === 0 || !validFilters(pending)) return;

            activeCountdown = (pending.includes(filter) ? filter : pending[0]).countdown;
            const seconds = activeCountdown.querySelector('span');
            const deadline = performance.now() + 3000;
            seconds.textContent = '3';
            activeCountdown.hidden = false;
            filterStatus.textContent = filterStatus.dataset.message;

            filterTick = setInterval(() => {
                seconds.textContent = String(Math.max(1, Math.ceil((deadline - performance.now()) / 1000)));
            }, 100);
            filterTimeout = setTimeout(applyFilters, 3000);
        });
        filter.form.addEventListener('submit', (event) => event.preventDefault());
    }
    window.addEventListener('pagehide', clearFilterCountdown);

    syncThemeButton();
    systemDark.addEventListener('change', syncThemeButton);
    theme.addEventListener('click', () => {
        const selected = darkMode() ? 'light' : 'dark';
        document.documentElement.dataset.theme = selected;
        syncThemeButton();
        try {
            localStorage.setItem('glance.theme', selected);
        } catch {
            // The chosen theme still applies when browser storage is blocked.
        }
    });

    panel.addEventListener('click', (event) => {
        const link = event.target.closest('a');
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        if (link.matches('[data-filter-link]')) rememberFilterPosition();
        if (compact.matches && link.closest('.panel-links') && link.hash) closeSidebar();
    });
    sidebar.addEventListener('toggle', syncSidebar);
    compact.addEventListener('change', syncSidebar);
    window.addEventListener('hashchange', highlightMetric);
    workspace.querySelector('.workspace-scrim').addEventListener('click', closeSidebar);

    document.addEventListener('click', (event) => {
        if (languages.open && !languages.contains(event.target)) languages.open = false;
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;

        if (languages.open) {
            languages.open = false;
            languages.querySelector('summary').focus();
        } else if (sidebar.open) {
            closeSidebar();
        }
    });

    if (compact.matches && (document.body.hasAttribute('data-live-page')
        || (location.hash && links.some((link) => link.pathname === location.pathname)))) {
        sidebar.open = false;
    }
    syncSidebar();
    highlightMetric();
    restoreFilterPosition();
});
