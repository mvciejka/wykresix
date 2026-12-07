document.querySelectorAll('[data-mock-form]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const status = form.querySelector('[data-mock-status]');
        if (!status) return;
        status.hidden = false;
        status.textContent = 'Przykład został przyjęty na tym ekranie. Pomiar nie trafia do bazy.';
    });
});

document.querySelectorAll('[data-mock-edit]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const status = form.querySelector('[data-mock-status]');
        if (!status) return;
        status.hidden = false;
        status.textContent = 'Zmiany widać tylko na tym ekranie. Nic nie zostało zapisane.';
    });
});

const chart = document.querySelector('#chart-plot');
const seriesToggles = Array.from(document.querySelectorAll('[data-toggle]'));
const noVisibleSeries = document.querySelector('[data-no-visible-series]');
const chartLinks = document.querySelectorAll('[data-chart-view]');
const hiddenSeriesFields = document.querySelectorAll('[data-hidden-series]');

function updateSeriesParam(url, hiddenSeries) {
    if (hiddenSeries) {
        url.searchParams.set('ukryte', hiddenSeries);
    } else {
        url.searchParams.delete('ukryte');
    }
    return url;
}

seriesToggles.forEach((button) => {
    const series = chart.querySelector('[data-series="' + button.dataset.toggle + '"]');
    button.addEventListener('click', () => {
        const on = button.getAttribute('aria-pressed') !== 'true';
        button.setAttribute('aria-pressed', String(on));
        series.classList.toggle('is-hidden', !on);

        const hidden = seriesToggles.filter((toggle) => toggle.getAttribute('aria-pressed') === 'false');
        chart.hidden = hidden.length === seriesToggles.length;
        noVisibleSeries.hidden = !chart.hidden;

        const hiddenSeries = hidden.map((toggle) => toggle.dataset.toggle).join(',');
        const currentUrl = updateSeriesParam(new URL(window.location.href), hiddenSeries);
        window.history.replaceState(window.history.state, '', currentUrl);
        chartLinks.forEach((link) => {
            link.href = updateSeriesParam(new URL(link.href), hiddenSeries);
        });
        hiddenSeriesFields.forEach((input) => {
            input.value = hiddenSeries;
            input.disabled = hiddenSeries === '';
        });
    });
});

const dialog = document.querySelector('#filters');
document.querySelector('[data-open-filters]')?.addEventListener('click', () => dialog?.showModal());

const filterForm = document.querySelector('[data-filters]');
filterForm?.addEventListener('submit', (event) => {
    const submitter = event.submitter;
    const error = filterForm.querySelector('[data-filter-error]');
    if (submitter?.value === 'clear') {
        filterForm.reset();
        ['from', 'to', 'min', 'max'].forEach((name) => {
            filterForm.elements[name].value = '';
        });
    }
    const from = parseDay(filterForm.elements.from.value);
    const to = parseDay(filterForm.elements.to.value);
    const min = numberOrNull(filterForm.elements.min.value);
    const max = numberOrNull(filterForm.elements.max.value);
    if ((filterForm.elements.from.value && from === null) || (filterForm.elements.to.value && to === null) || (from !== null && to !== null && from > to) || (min !== null && max !== null && min > max)) {
        event.preventDefault();
        error.hidden = false;
        error.textContent = 'Podaj prawidłowy zakres dat i wartości.';
        return;
    }
    error.hidden = true;
    let visible = 0;
    document.querySelectorAll('.reading').forEach((row) => {
        const day = parseDay(row.dataset.day);
        const value = Number(row.dataset.value);
        const matches = (from === null || day >= from) && (to === null || day <= to) && (min === null || value >= min) && (max === null || value <= max);
        row.hidden = !matches;
        if (matches) visible += 1;
    });
    const empty = document.querySelector('[data-empty-history]');
    if (empty) empty.hidden = visible !== 0;
    const summary = document.querySelector('[data-filter-summary]');
    if (summary) {
        const active = [filterForm.elements.from.value, filterForm.elements.to.value, filterForm.elements.min.value, filterForm.elements.max.value].some((value) => value !== '');
        summary.hidden = !active;
        summary.textContent = active
            ? 'Filtr: ' + (filterForm.elements.from.value || '…') + '–' + (filterForm.elements.to.value || '…') + ', ' + (filterForm.elements.min.value || '…') + '–' + (filterForm.elements.max.value || '…')
            : '';
    }
});

function parseDay(value) {
    const match = /^(\d{1,2})\.(\d{1,2})$/.exec(value.trim());
    if (!match) return null;
    const day = Number(match[1]);
    const month = Number(match[2]);
    if (day < 1 || day > 31 || month < 1 || month > 12) return null;
    return month * 100 + day;
}

function numberOrNull(value) {
    if (value.trim() === '') return null;
    const number = Number(value);
    return Number.isFinite(number) ? number : null;
}
