// Keep clock durations in seconds and convert to decimal quantities only for pricing.
(function () {
    const inputs = [...document.querySelectorAll('[data-line-hours]')];
    const table = document.getElementById('bill-lines');
    const form = document.getElementById('create-invoice-form');
    const rate = form?.querySelector('#opt-rate');
    const gst = form?.querySelector('#opt-gst');
    const gstPercent = form?.querySelector('#opt-gst-rate');
    const round2 = (n) => Math.round((n + Number.EPSILON) * 100) / 100;
    const money = (n) => '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const setText = (id, text) => { const el = document.getElementById(id); if (el) { el.textContent = text; } };

    function clock(seconds) {
        return Math.floor(seconds / 3600) + ':' + String(Math.floor(seconds / 60) % 60).padStart(2, '0');
    }

    function readSeconds(input) {
        const parts = /^([0-9]{1,5})(?:[:.]([0-9]{2}))?$/.exec(input.value.trim());
        const seconds = parts ? Number(parts[1]) * 3600 + Number(parts[2] || 0) * 60 : NaN;
        const valid = seconds <= 99999 * 3600;
        input.setCustomValidity(valid ? '' : 'Enter hours and minutes up to 99999:00, for example 1:30.');
        if (!valid) return null;
        const tracked = Number(input.dataset.seconds);
        return clock(seconds) === clock(tracked) ? tracked : seconds;
    }

    function recalculate() {
        const gstRate = gst ? (gst.checked ? Number(gstPercent.value) : 0) : Number(table.dataset.gstRate);
        if (gst) gstPercent.required = gst.checked;
        const durations = inputs.map(readSeconds);
        if (durations.includes(null)) {
            inputs.forEach(input => setText(input.dataset.amount, '—'));
            ['bill-hours', 'bill-quantity', 'bill-subtotal', 'bill-tax', 'bill-total'].forEach(id => setText(id, '—'));
            return;
        }
        const total = durations.reduce((sum, seconds) => sum + seconds, 0);
        // Match TimeInvoice::lines. Each hundredth of an invoice hour represents 36 seconds.
        const hundredths = durations.map(seconds => Math.floor(seconds / 36));
        const extra = Math.round(total / 36) - hundredths.reduce((sum, value) => sum + value, 0);
        if (extra) {
            const order = durations.map((_, index) => index);
            order.sort((a, b) => durations[b] % 36 - durations[a] % 36);
            for (const index of order.slice(0, extra)) hundredths[index]++;
        }
        let subtotal = 0, tax = 0;
        inputs.forEach((input, index) => {
            const amount = round2(hundredths[index] / 100 * Number(rate?.value ?? input.dataset.rate));
            subtotal += amount;
            tax += round2(amount * gstRate / 100);
            setText(input.dataset.amount, money(amount));
        });
        setText('bill-hours', clock(total) + ' h');
        setText('bill-quantity', clock(total) + ' h to bill');
        setText('bill-subtotal', money(round2(subtotal)));
        setText('bill-tax', money(round2(tax)));
        setText('bill-total', money(round2(subtotal + tax)));
    }

    inputs.forEach(input => {
        input.addEventListener('input', recalculate);
        input.addEventListener('change', () => {
            const seconds = readSeconds(input);
            if (seconds !== null) input.value = clock(seconds);
            recalculate();
        });
    });
    if (inputs.length) {
        for (const field of [rate, gst, gstPercent]) field?.addEventListener('input', recalculate);
        recalculate();
        window.addEventListener('pageshow', recalculate);
    }

    const boxes = [...document.querySelectorAll('[data-bill-entry]')];
    if (!boxes.length) return;
    const ids = document.getElementById('bill-entry-ids');
    const submit = form?.querySelector('button[type="submit"]') ?? document.getElementById('logs-apply');
    const description = document.getElementById('opt-description');
    const hours = inputs[0];
    const range = document.getElementById('logs-range');
    const help = document.getElementById('logs-help');
    const hint = help.textContent;
    let rangeStart = null;
    let previous = boxes.filter(box => box.defaultChecked).map(box => box.value).join(',');

    function update() {
        const selected = boxes.filter(box => box.checked);
        const seconds = selected.reduce((sum, box) => sum + Number(box.dataset.seconds), 0);
        setText('logs-total', selected.length + ' of ' + boxes.length + ' selected · ' + clock(seconds) + ' h');
        ids.value = selected.map(box => box.value).join(',');
        if (hours && previous !== ids.value) {
            hours.dataset.seconds = seconds;
            hours.value = clock(seconds);
            if (selected.length && description.value === description.dataset.default) {
                const first = selected[0].dataset.date;
                const last = selected.at(-1).dataset.date;
                const start = first.slice(-4) === last.slice(-4) ? first.slice(0, -5) : first;
                const dates = first === last ? first : start + ' – ' + last;
                description.value = description.dataset.default = description.dataset.project + ' – work from ' + dates;
            }
            recalculate();
        }
        previous = ids.value;
        submit.disabled = !selected.length || rangeStart !== null;
        if (rangeStart === null) {
            help.textContent = selected.length ? hint : 'Select at least one log.';
        }
    }

    function endRange() {
        if (rangeStart !== null && rangeStart >= 0) boxes[rangeStart].closest('.bill-log').classList.remove('range-start');
        rangeStart = null;
        range.setAttribute('aria-pressed', 'false');
        range.textContent = 'Select range';
    }

    function selectBetween(first, last) {
        boxes.forEach((box, index) => {
            box.checked = index >= Math.min(first, last) && index <= Math.max(first, last);
        });
        endRange();
        update();
    }

    document.getElementById('logs-all').addEventListener('click', () => selectBetween(0, boxes.length - 1));
    document.getElementById('logs-none').addEventListener('click', () => selectBetween(-1, -1));
    range.addEventListener('click', () => {
        if (rangeStart === null) {
            rangeStart = -1;
            range.setAttribute('aria-pressed', 'true');
            range.textContent = 'Cancel range';
            help.textContent = 'Choose the first unbilled log.';
        } else {
            endRange();
        }
        update();
    });
    boxes.forEach((box, index) => box.addEventListener('change', () => {
        if (rangeStart === -1) {
            box.checked = !box.checked;
            rangeStart = index;
            box.closest('.bill-log').classList.add('range-start');
            help.textContent = 'Choose the last log. Only unbilled logs in this range will be selected.';
        } else if (rangeStart !== null) {
            selectBetween(rangeStart, index);
        } else {
            update();
        }
    }));

    if (!form) {
        // An invalid selection can be corrected by choosing new logs or changing dates.
        for (const id of ['opt-cycle', 'opt-from', 'opt-to']) {
            document.getElementById(id).addEventListener('change', () => { ids.disabled = true; });
        }
    }
    document.getElementById('bill-logs').disabled = false;
    update();
    window.addEventListener('pageshow', update);
})();
