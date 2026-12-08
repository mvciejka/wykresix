'use strict';

function localDateTime(now = new Date()) {
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    const hours = String(now.getHours()).padStart(2, '0');
    const minutes = String(now.getMinutes()).padStart(2, '0');

    return `${year}-${month}-${day}T${hours}:${minutes}`;
}

function fieldValue(form, name) {
    return form.elements.namedItem(name)?.value?.trim() ?? '';
}

function numberOrNull(value) {
    if (value.trim() === '') {
        return null;
    }

    const number = Number(value);

    return Number.isFinite(number) ? number : null;
}

function showFormErrors(form, errors) {
    let message = form.querySelector('[data-client-error]');

    if (errors.length === 0) {
        message?.remove();
        return;
    }

    if (!message) {
        message = document.createElement('p');
        message.className = 'mock-status-error';
        message.setAttribute('role', 'alert');
        message.dataset.clientError = '';

        form.prepend(message);
    }

    message.textContent = errors.join(' ');
}

function getMeasurementDateTime(form) {
    const measuredAt = fieldValue(form, 'measured_at');

    if (measuredAt) {
        return measuredAt;
    }

    const date =
        fieldValue(form, 'measured_date') ||
        fieldValue(form, 'date');

    const time =
        fieldValue(form, 'measured_time') ||
        fieldValue(form, 'time');

    return `${date}T${time}`;
}

function validateMeasurementDateTime(value) {
    if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value)) {
        return 'Podaj prawidłową datę i godzinę pomiaru.';
    }

    const date = new Date(value);

    if (
        Number.isNaN(date.getTime()) ||
        localDateTime(date) !== value
    ) {
        return 'Podaj prawidłową datę i godzinę pomiaru.';
    }

    if (value > localDateTime()) {
        return 'Data i godzina pomiaru nie mogą przypadać w przyszłości.';
    }

    return null;
}

document.querySelectorAll('[data-pulse-validation]')
    .forEach((form) => {

        form.addEventListener('submit', (event) => {

            const pulse = fieldValue(form, 'pulse');
            const errors = [];

            if (
                !/^\d+$/.test(pulse) ||
                Number(pulse) < 30 ||
                Number(pulse) > 250
            ) {
                errors.push(
                    'Tętno musi być liczbą całkowitą od 30 do 250 uderzeń/min.'
                );
            }

            const dateError = validateMeasurementDateTime(
                getMeasurementDateTime(form)
            );

            if (dateError) {
                errors.push(dateError);
            }

            showFormErrors(form, errors);

            if (errors.length > 0) {
                event.preventDefault();
                form.elements.namedItem('pulse')?.focus();
            }

        });

    });

document.querySelectorAll('form').forEach((form) => {

    const systolicInput = form.elements.namedItem('sys');
    const diastolicInput = form.elements.namedItem('dia');

    if (!systolicInput || !diastolicInput) {
        return;
    }

    form.addEventListener('submit', (event) => {

        const systolic = fieldValue(form, 'sys');
        const diastolic = fieldValue(form, 'dia');

        const sys = Number(systolic);
        const dia = Number(diastolic);

        const errors = [];

        const validSys =
            /^\d+$/.test(systolic) &&
            sys >= 40 &&
            sys <= 300;

        const validDia =
            /^\d+$/.test(diastolic) &&
            dia >= 20 &&
            dia <= 200;

        if (!validSys) {
            errors.push(
                'Ciśnienie skurczowe musi być liczbą całkowitą z zakresu 40–300 mmHg.'
            );
        }

        if (!validDia) {
            errors.push(
                'Ciśnienie rozkurczowe musi być liczbą całkowitą z zakresu 20–200 mmHg.'
            );
        }

        if (validSys && validDia && sys <= dia) {
            errors.push(
                'Ciśnienie skurczowe musi być większe od rozkurczowego.'
            );
        }

        const dateError = validateMeasurementDateTime(
            getMeasurementDateTime(form)
        );

        if (dateError) {
            errors.push(dateError);
        }

        showFormErrors(form, errors);

        if (errors.length > 0) {
            event.preventDefault();
            systolicInput.focus();
        }

    });

});

document.querySelectorAll('form').forEach((form) => {

    const dateInput =
        form.querySelector('[data-measured-date]') ||
        form.querySelector('input[type="date"][name="date"]') ||
        form.querySelector('input[type="date"][name="measured_date"]');

    const timeInput =
        form.querySelector('[data-measured-time]') ||
        form.querySelector('input[type="time"][name="time"]') ||
        form.querySelector('input[type="time"][name="measured_time"]');

    if (!dateInput || !timeInput) {
        return;
    }

    function updateTimeLimit() {
        const now = localDateTime();
        const today = now.slice(0, 10);

        dateInput.max = today;

        timeInput.max =
            dateInput.value === today
                ? now.slice(11)
                : '23:59';
    }

    dateInput.addEventListener('change', updateTimeLimit);
    timeInput.addEventListener('focus', updateTimeLimit);

    updateTimeLimit();

});

document.querySelectorAll(
    'input[type="datetime-local"][name="measured_at"]'
).forEach((input) => {

    input.max = localDateTime();

    input.addEventListener('focus', () => {
        input.max = localDateTime();
    });

});

document.querySelectorAll('[data-confirm-update]')
    .forEach((form) => {

        form.addEventListener('submit', (event) => {

            if (event.defaultPrevented) {
                return;
            }

            const confirmed = window.confirm(
                'Czy na pewno chcesz zapisać zmiany tego pomiaru?'
            );

            if (!confirmed) {
                event.preventDefault();
            }

        });

    });

document.querySelectorAll('[data-confirm-delete]')
    .forEach((form) => {

        form.addEventListener('submit', (event) => {

            if (event.defaultPrevented) {
                return;
            }

            const confirmed = window.confirm(
                'Czy na pewno chcesz usunąć ten pomiar?'
            );

            if (!confirmed) {
                event.preventDefault();
            }

        });

    });

const chart = document.querySelector('#chart-plot');

const seriesToggles = [
    ...document.querySelectorAll('[data-toggle]')
];

const noVisibleSeries = document.querySelector(
    '[data-no-visible-series]'
);

const chartLinks = [
    ...document.querySelectorAll('[data-chart-view]')
];

const hiddenSeriesField = document.querySelector(
    '[data-hidden-series]'
);

function setHiddenSeries(url, value) {

    if (value) {
        url.searchParams.set('ukryte', value);
    } else {
        url.searchParams.delete('ukryte');
    }

    return url;
}

function updateHiddenSeries() {

    const hidden = seriesToggles
        .filter((toggle) => {
            return toggle.getAttribute('aria-pressed') === 'false';
        })
        .map((toggle) => toggle.dataset.toggle);

    if (noVisibleSeries) {
        noVisibleSeries.hidden =
            hidden.length !== seriesToggles.length;
    }

    const value = hidden.join(',');

    const currentUrl = setHiddenSeries(
        new URL(window.location.href),
        value
    );

    window.history.replaceState(
        window.history.state,
        '',
        currentUrl
    );

    chartLinks.forEach((link) => {

        link.href = setHiddenSeries(
            new URL(link.href),
            value
        ).toString();

    });

    if (hiddenSeriesField) {
        hiddenSeriesField.value = value;
        hiddenSeriesField.disabled = !value;
    }
}

if (chart) {

    seriesToggles.forEach((button) => {

        const series = [
            ...chart.querySelectorAll('[data-series]')
        ].filter((element) => {
            return element.dataset.series === button.dataset.toggle;
        });

        if (series.length === 0) {
            return;
        }

        button.addEventListener('click', () => {

            const on =
                button.getAttribute('aria-pressed') !== 'true';

            button.setAttribute(
                'aria-pressed',
                String(on)
            );

            series.forEach((element) => {
                element.classList.toggle('is-hidden', !on);
            });

            updateHiddenSeries();

        });

    });

}

function parseFilterDate(value) {

    value = value.trim();

    if (value === '') {
        return null;
    }

    let year;
    let month;
    let day;

    const isoMatch =
        /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);

    const shortMatch =
        /^(\d{1,2})\.(\d{1,2})$/.exec(value);

    if (isoMatch) {

        year = Number(isoMatch[1]);
        month = Number(isoMatch[2]);
        day = Number(isoMatch[3]);

    } else if (shortMatch) {

        year = new Date().getFullYear();
        month = Number(shortMatch[2]);
        day = Number(shortMatch[1]);

    } else {

        return null;

    }

    if (
        year < 1000 ||
        month < 1 ||
        month > 12 ||
        day < 1 ||
        day > 31
    ) {
        return null;
    }

    const timestamp = Date.UTC(
        year,
        month - 1,
        day
    );

    const date = new Date(timestamp);

    if (
        date.getUTCFullYear() !== year ||
        date.getUTCMonth() !== month - 1 ||
        date.getUTCDate() !== day
    ) {
        return null;
    }

    return timestamp;
}

const dialog = document.querySelector('#filters');

const filterForm = document.querySelector(
    '[data-filters]'
);

document.querySelectorAll('[data-open-filters]')
    .forEach((button) => {

        button.addEventListener('click', () => {

            if (dialog && !dialog.open) {
                dialog.showModal();
            }

        });

    });

filterForm?.addEventListener('submit', (event) => {

    event.preventDefault();

    const error = filterForm.querySelector(
        '[data-filter-error]'
    );

    const summary = document.querySelector(
        '[data-filter-summary]'
    );

    const empty = document.querySelector(
        '[data-empty-history]'
    );

    const rows = [
        ...document.querySelectorAll('.history .reading')
    ];

    const filterNames = [
        'from',
        'to',
        'min',
        'max',
        'diaMin',
        'diaMax'
    ];

    if (event.submitter?.value === 'clear') {

        filterForm.reset();

        filterNames.forEach((name) => {

            const input = filterForm.elements.namedItem(name);

            if (input) {
                input.value = '';
            }

        });

    }

    const fromRaw = fieldValue(filterForm, 'from');
    const toRaw = fieldValue(filterForm, 'to');

    const minRaw = fieldValue(filterForm, 'min');
    const maxRaw = fieldValue(filterForm, 'max');

    const diaMinRaw = fieldValue(filterForm, 'diaMin');
    const diaMaxRaw = fieldValue(filterForm, 'diaMax');

    const from = parseFilterDate(fromRaw);
    const to = parseFilterDate(toRaw);

    const min = numberOrNull(minRaw);
    const max = numberOrNull(maxRaw);

    const diaMin = numberOrNull(diaMinRaw);
    const diaMax = numberOrNull(diaMaxRaw);

    const errors = [];

    if (
        (fromRaw !== '' && from === null) ||
        (toRaw !== '' && to === null)
    ) {
        errors.push('Podaj prawidłowe daty.');
    }

    if (
        from !== null &&
        to !== null &&
        from > to
    ) {
        errors.push(
            'Data początkowa nie może być późniejsza od końcowej.'
        );
    }

    const invalidInteger = (raw, parsed) => {
        return raw !== '' && (
            parsed === null ||
            !Number.isInteger(parsed) ||
            parsed < 0
        );
    };

    if (
        invalidInteger(minRaw, min) ||
        invalidInteger(maxRaw, max) ||
        invalidInteger(diaMinRaw, diaMin) ||
        invalidInteger(diaMaxRaw, diaMax)
    ) {
        errors.push(
            'Wartości filtrów muszą być nieujemnymi liczbami całkowitymi.'
        );
    }

    if (
        min !== null &&
        max !== null &&
        min > max
    ) {
        errors.push(
            'Wartość minimalna nie może być większa od maksymalnej.'
        );
    }

    if (
        diaMin !== null &&
        diaMax !== null &&
        diaMin > diaMax
    ) {
        errors.push(
            'Minimalne ciśnienie rozkurczowe nie może być większe od maksymalnego.'
        );
    }

    if (errors.length > 0) {

        if (error) {
            error.hidden = false;
            error.textContent = errors.join(' ');
        }

        return;
    }

    if (error) {
        error.hidden = true;
        error.textContent = '';
    }

    let visible = 0;

    rows.forEach((row) => {

        const day = parseFilterDate(
            row.dataset.date ||
            row.dataset.day ||
            ''
        );

        const value = numberOrNull(
            row.dataset.value ?? ''
        );

        const diastolic = numberOrNull(
            row.dataset.diastolic ?? ''
        );

        const matchesDate =
            (from === null || (day !== null && day >= from)) &&
            (to === null || (day !== null && day <= to));

        const matchesValue =
            (min === null || (value !== null && value >= min)) &&
            (max === null || (value !== null && value <= max));

        const matchesDiastolic =
            (diaMin === null || (
                diastolic !== null && diastolic >= diaMin
            )) &&
            (diaMax === null || (
                diastolic !== null && diastolic <= diaMax
            ));

        const matches =
            matchesDate &&
            matchesValue &&
            matchesDiastolic;

        row.hidden = !matches;

        if (matches) {
            visible += 1;
        }

    });

    if (empty) {

        empty.hidden = visible !== 0;

        empty.textContent = rows.length === 0
            ? 'Nie dodano jeszcze żadnego pomiaru.'
            : 'Brak pomiarów dla wybranych filtrów.';

    }

    if (summary) {

        const activeFilters = [];

        if (fromRaw || toRaw) {

            activeFilters.push(
                `Data: ${fromRaw || '…'} – ${toRaw || '…'}`
            );

        }

        if (minRaw || maxRaw) {

            activeFilters.push(
                `Wartość: ${minRaw || '…'} – ${maxRaw || '…'}`
            );

        }

        if (diaMinRaw || diaMaxRaw) {

            activeFilters.push(
                `Rozkurczowe: ${diaMinRaw || '…'} – ${diaMaxRaw || '…'} mmHg`
            );

        }

        summary.hidden = activeFilters.length === 0;

        summary.textContent = activeFilters.length
            ? `Aktywne filtry: ${activeFilters.join('; ')}. Wyniki: ${visible}.`
            : '';

    }

    dialog?.close();

});
