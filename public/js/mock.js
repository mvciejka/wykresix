const chart = document.querySelector('.chart-card');
document.querySelectorAll('[data-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const on = button.getAttribute('aria-pressed') !== 'true';
        button.setAttribute('aria-pressed', String(on));
        chart?.classList.toggle('is-off-' + button.dataset.toggle, !on);
    });
document.querySelectorAll('[data-mock-form]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const status = form.querySelector('[data-mock-status]');
        if (!status) return;
        status.hidden = false;
        status.textContent = 'Przykład został przyjęty na tym ekranie. Pomiar nie trafia do bazy.';
    });
});

document.querySelectorAll('[data-pulse-validation]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const pulse = form.elements.pulse?.value.trim() ?? '';
        const errors = [];
        if (!/^\d+$/.test(pulse) || Number(pulse) < 30 || Number(pulse) > 250) {
            errors.push('Tętno musi być liczbą całkowitą od 30 do 250 uderzeń/min.');
        }
        let measuredAt = form.elements.measured_at?.value ?? '';
        if (!measuredAt && form.elements.measured_date && form.elements.measured_time) {
            measuredAt = `${form.elements.measured_date.value}T${form.elements.measured_time.value}`;
        }
        const now = new Date();
        const localNow = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}T${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
        if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(measuredAt)) {
            errors.push('Podaj prawidłową datę i godzinę pomiaru.');
        } else if (measuredAt > localNow) {
            errors.push('Data i godzina pomiaru nie mogą przypadać w przyszłości.');
        }
        let message = form.querySelector('[data-client-error]');
        if (errors.length) {
            event.preventDefault();
            if (!message) {
                message = document.createElement('p');
                message.className = 'mock-status is-error';
                message.setAttribute('role', 'alert');
                message.dataset.clientError = '';
                form.prepend(message);
            }
            message.textContent = errors.join(' ');
            form.elements.pulse?.focus();
        } else {
            message?.remove();
        }
    });
});

function localDateTime(now = new Date()) {
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}T${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
}

const measuredDateInput = document.querySelector('[data-measured-date]');
const measuredTimeInput = document.querySelector('[data-measured-time]');
function updateTimeLimit() {
    if (!measuredDateInput || !measuredTimeInput) return;
    const now = new Date();
    const today = localDateTime(now).slice(0, 10);
    measuredDateInput.max = today;
    measuredTimeInput.max = measuredDateInput.value === today ? localDateTime(now).slice(11) : '23:59';
}
measuredDateInput?.addEventListener('change', updateTimeLimit);
updateTimeLimit();
document.querySelectorAll('input[type="datetime-local"][name="measured_at"]').forEach((input) => {
    input.max = localDateTime();
});

document.querySelectorAll('[data-confirm-delete]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm('Czy na pewno chcesz usunąć ten pomiar tętna?')) event.preventDefault();
    });
});
document.querySelectorAll('[data-confirm-update]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm('Czy na pewno chcesz zapisać zmiany tego pomiaru tętna?')) event.preventDefault();
    });
});

const chart = document.querySelector('#chart-plot');
const seriesToggles = [...document.querySelectorAll('[data-toggle]')];
const noVisibleSeries = document.querySelector('[data-no-visible-series]');
const chartLinks = [...document.querySelectorAll('[data-chart-view]')];
const hiddenSeriesField = document.querySelector('[data-hidden-series]');

function setHiddenSeries(url, value) {
    if (value) url.searchParams.set('ukryte', value);
    else url.searchParams.delete('ukryte');
    return url;
}

seriesToggles.forEach((button) => {
    const series = chart?.querySelector(`[data-series="${button.dataset.toggle}"]`);
    if (!series) return;
    button.addEventListener('click', () => {
        const on = button.getAttribute('aria-pressed') !== 'true';
        button.setAttribute('aria-pressed', String(on));
        series.classList.toggle('is-hidden', !on);
        const hidden = seriesToggles.filter((toggle) => toggle.getAttribute('aria-pressed') === 'false').map((toggle) => toggle.dataset.toggle);
        if (noVisibleSeries) noVisibleSeries.hidden = hidden.length !== seriesToggles.length;
        const value = hidden.join(',');
        window.history.replaceState(window.history.state, '', setHiddenSeries(new URL(window.location.href), value));
        chartLinks.forEach((link) => { link.href = setHiddenSeries(new URL(link.href), value); });
        if (hiddenSeriesField) {
            hiddenSeriesField.value = value;
            hiddenSeriesField.disabled = !value;
        }
    });
});

const dialog = document.querySelector('#filters');
document.querySelector('[data-open-filters]')?.addEventListener('click', () => dialog?.showModal());
const filterForm = document.querySelector('[data-filters]');
filterForm?.addEventListener('submit', (event) => {
    const error = filterForm.querySelector('[data-filter-error]');
    if (event.submitter?.value === 'clear') {
        filterForm.reset();
        ['from', 'to', 'min', 'max'].forEach((name) => { filterForm.elements[name].value = ''; });
    }
    const from = parseFilterDate(filterForm.elements.from.value);
    const to = parseFilterDate(filterForm.elements.to.value);
    const min = numberOrNull(filterForm.elements.min.value);
    const max = numberOrNull(filterForm.elements.max.value);
    const invalidNumber = (name, parsed) => filterForm.elements[name].value.trim() !== '' && parsed === null;
    if ((filterForm.elements.from.value && from === null) || (filterForm.elements.to.value && to === null) || (from !== null && to !== null && from > to) || invalidNumber('min', min) || invalidNumber('max', max) || (min !== null && max !== null && min > max)) {
        event.preventDefault();
        error.hidden = false;
        error.textContent = 'Podaj prawidłowy zakres dat i wartości.';
        return;
    }
    error.hidden = true;
    let visible = 0;
    document.querySelectorAll('.reading').forEach((row) => {
        const day = row.dataset.date ? parseFilterDate(row.dataset.date) : parseDay(row.dataset.day);
        const value = Number(row.dataset.value);
        const matches = (from === null || day >= from) && (to === null || day <= to) && (min === null || value >= min) && (max === null || value <= max);
        row.hidden = !matches;
        if (matches) visible += 1;
    });
    const empty = document.querySelector('[data-empty-history]');
    if (empty) empty.hidden = visible !== 0;
    const summary = document.querySelector('[data-filter-summary]');
    if (summary) {
        const values = ['from', 'to', 'min', 'max'].map((name) => filterForm.elements[name].value);
        const active = values.some((value) => value !== '');
        summary.hidden = !active;
        summary.textContent = active ? `Filtr: ${values[0] || '…'}–${values[1] || '…'}, ${values[2] || '…'}–${values[3] || '…'}` : '';
    }
});

function parseFilterDate(value) {
    if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        const timestamp = Date.parse(`${value}T00:00:00`);
        return Number.isNaN(timestamp) ? null : Math.floor(timestamp / 86400000);
    }
    return parseDay(value);
}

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
