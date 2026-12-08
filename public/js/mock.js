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
        const localNow = (() => {
            const now = new Date();
            return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}T${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
        })();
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

const measuredDateInput = document.querySelector('[data-measured-date]');
const measuredTimeInput = document.querySelector('[data-measured-time]');
function updateTimeLimit() {
    if (!measuredDateInput || !measuredTimeInput) return;
    const now = new Date();
    const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    measuredDateInput.max = today;
    measuredTimeInput.max = measuredDateInput.value === today ? now.toTimeString().slice(0, 5) : '23:59';
}
measuredDateInput?.addEventListener('change', updateTimeLimit);
updateTimeLimit();
document.querySelectorAll('input[type="datetime-local"][name="measured_at"]').forEach((input) => {
    const now = new Date();
    const localNow = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}T${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
    input.max = localNow;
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
const seriesToggles = Array.from(document.querySelectorAll('[data-toggle]'));
const noVisibleSeries = document.querySelector('[data-no-visible-series]');
const chartLinks = document.querySelectorAll('[data-chart-view]');
const hiddenSeriesField = document.querySelector('[data-hidden-series]');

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

const periodButton = document.querySelector('.period-button');
const periodList = document.querySelector('.period-list');
const periodCurrent = document.querySelector('[data-period-current]');
const pulseLine = document.querySelector('[data-series="pulse"]');
const pulsePoints = [...document.querySelectorAll('[data-pulse-point]')];
const dateLabels = [...document.querySelectorAll('.date')];
const pulseAxis = [...document.querySelectorAll('[data-pulse-axis]')];
let chartPeriod = 'week';

function renderPulseChart() {
    if (!pulseLine) return;
    const now = new Date();
    const spanDays = chartPeriod === 'year' ? 365 : chartPeriod === 'month' ? 30 : 7;
    const end = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1).getTime() / 1000;
    const start = end - spanDays * 86400;
    const visible = pulsePoints.filter((point) => Number(point.dataset.timestamp) >= start && Number(point.dataset.timestamp) < end);
    const values = visible.map((point) => Number(point.dataset.value));
    let scaleMin = 40;
    let scaleMax = 100;
    if (values.length) {
        const low = Math.min(...values);
        const high = Math.max(...values);
        const padding = Math.max(2, (high - low) * 0.12);
        scaleMin = Math.max(30, Math.floor((low - padding) / 5) * 5);
        scaleMax = Math.min(250, Math.ceil((high + padding) / 5) * 5);
        if (scaleMin === scaleMax) {
            if (scaleMax === 250) scaleMin = 245;
            else scaleMax = scaleMin + 5;
        }
    }
    pulseAxis.forEach((label, index) => {
        label.textContent = String(Math.round(scaleMax - ((scaleMax - scaleMin) * index / 4)));
    });
    const positions = visible.map((point) => {
        const time = Number(point.dataset.timestamp);
        const value = Number(point.dataset.value);
        const x = 50 + ((time - start) / (end - start)) * 271;
        const y = 242 - ((value - scaleMin) * 192 / (scaleMax - scaleMin));
        point.setAttribute('cx', String(x));
        point.setAttribute('cy', String(y));
        return `${x},${y}`;
    });
    pulseLine.setAttribute('points', positions.join(' '));
    pulsePoints.forEach((point) => point.toggleAttribute('hidden', !visible.includes(point)));
    dateLabels.forEach((label, index) => {
        const date = new Date((start + ((end - start) * index / 3)) * 1000);
        label.textContent = `${date.getDate()}.${date.getMonth() + 1}`;
    });
}
renderPulseChart();
periodButton?.addEventListener('click', () => {
    const open = periodList.hasAttribute('hidden');
    periodList.toggleAttribute('hidden', !open);
    periodButton.setAttribute('aria-expanded', String(open));
});
periodList?.querySelectorAll('[data-period]').forEach((choice) => {
    choice.addEventListener('click', () => {
        const period = choice.dataset.period;
        chartPeriod = period;
        periodCurrent.textContent = choice.textContent;
        renderPulseChart();
        periodList.querySelectorAll('button').forEach((item) => item.removeAttribute('aria-current'));
        choice.setAttribute('aria-current', 'true');
        periodList.hidden = true;
        periodButton.setAttribute('aria-expanded', 'false');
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
    const from = parseFilterDate(filterForm.elements.from.value);
    const to = parseFilterDate(filterForm.elements.to.value);
    const min = numberOrNull(filterForm.elements.min.value);
    const max = numberOrNull(filterForm.elements.max.value);
    if ((filterForm.elements.from.value && from === null) || (filterForm.elements.to.value && to === null) || (from !== null && to !== null && from > to) || (filterForm.elements.min.value.trim() && min === null) || (filterForm.elements.max.value.trim() && max === null) || (min !== null && max !== null && min > max)) {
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

function parseFilterDate(value) {
    if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        const timestamp = Date.parse(value + 'T00:00:00');
        return Number.isNaN(timestamp) ? null : Math.floor(timestamp / 86400000);
    }
    return parseDay(value);
}

function numberOrNull(value) {
    if (value.trim() === '') return null;
    const number = Number(value);
    return Number.isFinite(number) ? number : null;
}
