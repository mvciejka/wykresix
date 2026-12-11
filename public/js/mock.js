function currentMeasurementTime(timeZone) {
    const formatter = new Intl.DateTimeFormat('sv-SE', {
        timeZone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit',
    });
    const parts = Object.fromEntries(formatter.formatToParts().map(({type, value}) => [type, value]));
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

function fieldError(input) {
    if (input.validity.badInput) return 'Podaj prawidłową wartość.';
    if (!input.value) return input.required ? 'Uzupełnij to pole.' : '';
    if (input.type === 'number' && (!/^\d+$/.test(input.value) || !input.validity.valid)) {
        return `Podaj liczbę całkowitą od ${input.min} do ${input.max}.`;
    }
    if (input.type === 'date' && !/^\d{4}-\d{2}-\d{2}$/.test(input.value)) {
        return 'Podaj datę w prawidłowym formacie.';
    }
    return '';
}

function showFormErrors(form, errors) {
    form.querySelectorAll('[data-validate]').forEach((input) => {
        const error = errors.get(input.name);
        const message = form.querySelector(`[data-error-for="${input.name}"]`);
        message.textContent = error || '';
        message.hidden = !error;
        if (error) input.setAttribute('aria-invalid', 'true');
        else input.removeAttribute('aria-invalid');
    });
    const seriesMessage = form.querySelector('[data-error-for="serie"]');
    if (seriesMessage && !form.querySelector('[data-validate][name="serie"]')) {
        const seriesError = errors.get('serie') || '';
        seriesMessage.textContent = seriesError;
        seriesMessage.hidden = seriesError === '';
    }
    form.querySelector('[data-form-error]').hidden = errors.size === 0;
    if (errors.size) {
        const field = form.elements[errors.keys().next().value];
        if (typeof field?.focus === 'function') field.focus();
        else if (typeof field?.[0]?.focus === 'function') field[0].focus();
        else form.querySelector('input[name="serie[]"]')?.focus();
    }
}

function validateMeasurement(form, errors) {
    const {systolic, diastolic, measured_at, measured_date, measured_time} = form.elements;
    if (systolic && !errors.has('systolic') && !errors.has('diastolic') && Number(systolic.value) <= Number(diastolic.value)) {
        errors.set('systolic', 'Ciśnienie skurczowe musi być wyższe od rozkurczowego.');
    }

    const dateFields = measured_at ? ['measured_at'] : ['measured_date', 'measured_time'];
    if (dateFields.some((name) => errors.has(name))) return;
    const timestamp = measured_at?.value ?? `${measured_date.value}T${measured_time.value}`;
    const field = measured_at ? 'measured_at' : 'measured_date';
    if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(timestamp) || timestamp < form.elements[field].min) {
        errors.set(field, 'Podaj prawidłową datę i godzinę pomiaru.');
    } else if (timestamp > currentMeasurementTime(form.dataset.timezone)) {
        errors.set(field, 'Data i godzina pomiaru nie mogą przypadać w przyszłości.');
    }
}

function validateRanges(form, errors) {
    form.querySelectorAll('[data-range-from]').forEach((group) => {
        const {rangeFrom, rangeTo} = group.dataset;
        const from = form.elements[rangeFrom];
        const to = form.elements[rangeTo];
        if (!from.value || !to.value || errors.has(rangeFrom) || errors.has(rangeTo)) return;

        if (from.type === 'date' && from.value > to.value) {
            errors.set(rangeTo, 'Data końcowa nie może być wcześniejsza od początkowej.');
        } else if (from.type === 'number' && Number(from.value) > Number(to.value)) {
            errors.set(rangeTo, 'Górna granica musi być równa lub większa od dolnej.');
        }
    });
}

document.querySelectorAll('[data-measurement-form], [data-measurement-filters]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const errors = new Map();
        form.querySelectorAll('[data-validate]').forEach((input) => {
            const error = fieldError(input);
            if (error) errors.set(input.name, error);
        });

        if (form.hasAttribute('data-measurement-form')) validateMeasurement(form, errors);
        else validateRanges(form, errors);
        if (form.hasAttribute('data-report-form')) {
            for (const [name, message] of Object.entries({od: 'Podaj datę początkową.', do: 'Podaj datę końcową.'})) {
                const input = form.elements[name];
                if (input && !String(input.value).trim() && !errors.has(name)) errors.set(name, message);
            }
            const series = [...form.querySelectorAll('input[name="serie[]"]')];
            if (series.length && !series.some((input) => input.checked)) {
                errors.set('serie', 'Wybierz co najmniej jedną serię pomiarów.');
            }
        }
        showFormErrors(form, errors);
        if (errors.size) event.preventDefault();
    });
});

document.querySelectorAll('[data-filter-toggle]').forEach((button) => {
    const panel = document.getElementById(button.getAttribute('aria-controls'));
    if (!panel) return;
    button.addEventListener('click', () => {
        const open = panel.hidden;
        panel.hidden = !open;
        button.setAttribute('aria-expanded', String(open));
    });
});

document.querySelectorAll('[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!event.defaultPrevented && !window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});

const chart = document.querySelector('#chart-plot');
const seriesToggles = [...document.querySelectorAll('[data-toggle]')];
const measurementToggles = seriesToggles.filter((button) => button.hasAttribute('data-measurement-toggle'));
const noVisibleSeries = document.querySelector('[data-no-visible-series]');
const chartLinks = [...document.querySelectorAll('[data-chart-view]')];
const hiddenSeriesField = document.querySelector('[data-hidden-series]');
const alertColorsToggle = document.querySelector('[data-toggle-alert-colors]');

if (alertColorsToggle && chart) {
    alertColorsToggle.addEventListener('change', () => {
        chart.classList.toggle('without-alert-colors', !alertColorsToggle.checked);
        chart.querySelectorAll('[data-highlight-fill]').forEach((point) => {
            point.style.fill = alertColorsToggle.checked ? point.dataset.highlightFill : point.dataset.baseFill;
        });
        const url = new URL(window.location.href);
        if (alertColorsToggle.checked) url.searchParams.set('kolory', '1');
        else url.searchParams.set('kolory', '0');
        window.history.replaceState(window.history.state, '', url);
        chartLinks.forEach((link) => {
            const linkUrl = new URL(link.href);
            linkUrl.searchParams.set('kolory', alertColorsToggle.checked ? '1' : '0');
            link.href = linkUrl;
        });
        const colorField = document.querySelector('[data-color-setting]');
        if (colorField) colorField.value = alertColorsToggle.checked ? '1' : '0';
    });
}

document.querySelectorAll('.filter-level-button input').forEach((input) => {
    input.addEventListener('change', () => input.closest('.filter-level-button').classList.toggle('is-selected', input.checked));
});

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
        if (noVisibleSeries) {
            noVisibleSeries.hidden = measurementToggles.some((toggle) => toggle.getAttribute('aria-pressed') === 'true');
        }
        const value = hidden.join(',');
        window.history.replaceState(window.history.state, '', setHiddenSeries(new URL(window.location.href), value));
        chartLinks.forEach((link) => { link.href = setHiddenSeries(new URL(link.href), value); });
        if (hiddenSeriesField) {
            hiddenSeriesField.value = value;
            hiddenSeriesField.disabled = !value;
        }
    });
});
