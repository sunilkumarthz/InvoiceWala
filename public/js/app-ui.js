/* InvoiceWala shared UI behaviour. Loaded on every signed-in page after Bootstrap. */
(function () {
    'use strict';

    // Flash toasts
    document.querySelectorAll('.toast').forEach(function (el) { bootstrap.Toast.getOrCreateInstance(el).show(); });

    // Mobile sidebar (below 992px it is an off-canvas drawer; the CSS hides it from Tab while closed).
    var sidebar = document.getElementById('sidebar');
    var backdrop = document.getElementById('sidebarBackdrop');
    var mainEl = document.getElementById('main');
    var toggles = document.querySelectorAll('[data-sidebar-toggle]');
    var drawerQuery = window.matchMedia('(max-width: 991.98px)');
    function isOpen() { return !!sidebar && sidebar.classList.contains('open'); }
    function setSidebar(open, returnFocus) {
        if (!sidebar || open === isOpen()) return;
        sidebar.classList.toggle('open', open);
        if (backdrop) backdrop.classList.toggle('show', open);
        document.body.classList.toggle('sidebar-open', open);
        toggles.forEach(function (b) { b.setAttribute('aria-expanded', open ? 'true' : 'false'); });
        // While the drawer is open, the page behind it can't be reached by Tab or a screen reader.
        if (mainEl) mainEl.inert = open && drawerQuery.matches;
        if (open) {
            var first = sidebar.querySelector('[aria-current="page"]') || sidebar.querySelector('[data-sidebar-close]');
            if (first) first.focus();
        } else if (returnFocus && toggles[0]) {
            toggles[0].focus();
        }
    }
    toggles.forEach(function (b) {
        b.addEventListener('click', function () { setSidebar(!isOpen(), true); });
    });
    document.querySelectorAll('[data-sidebar-close]').forEach(function (b) {
        b.addEventListener('click', function () { setSidebar(false, true); });
    });
    if (backdrop) backdrop.addEventListener('click', function () { setSidebar(false, true); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && isOpen()) setSidebar(false, true); });
    drawerQuery.addEventListener('change', function () { setSidebar(false, false); });

    // Sticky bars below the topbar (and anchor jumps) use its real height, which grows when page actions wrap.
    var topbar = document.querySelector('.topbar');
    if (topbar && window.ResizeObserver) {
        new ResizeObserver(function () {
            document.documentElement.style.setProperty('--topbar-h', Math.round(topbar.getBoundingClientRect().height) + 'px');
        }).observe(topbar);
    }

    // "/" focuses the invoice search
    document.addEventListener('keydown', function (e) {
        if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
        var t = e.target;
        if (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) return;
        var s = document.querySelector('[data-global-search]');
        if (s && s.offsetParent !== null) { e.preventDefault(); s.focus(); s.select(); }
    });

    // Clickable table rows: <tr data-href="...">. Links, buttons and forms inside keep working.
    document.addEventListener('click', function (e) {
        var row = e.target.closest('tr[data-href]');
        if (!row || e.target.closest('a, button, input, select, textarea, label, form')) return;
        if (e.ctrlKey || e.metaKey || e.button === 1) { window.open(row.dataset.href, '_blank'); return; }
        window.location.href = row.dataset.href;
    });

    // Confirmation dialog for <form data-confirm="Message" data-confirm-button="Delete">
    var modalEl = document.getElementById('confirmModal');
    var pendingForm = null;
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.matches('form[data-confirm]') || form.dataset.confirmed === '1' || !modalEl) return;
        e.preventDefault();
        pendingForm = form;
        document.getElementById('confirmTitle').textContent = form.dataset.confirmTitle || 'Are you sure?';
        document.getElementById('confirmText').textContent = form.dataset.confirm;
        document.getElementById('confirmOk').textContent = form.dataset.confirmButton || 'Delete';
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }, true);
    if (modalEl) {
        document.getElementById('confirmOk').addEventListener('click', function () {
            if (!pendingForm) return;
            pendingForm.dataset.confirmed = '1';
            bootstrap.Modal.getInstance(modalEl).hide();
            if (pendingForm.requestSubmit) pendingForm.requestSubmit(); else pendingForm.submit();
        });
        modalEl.addEventListener('hidden.bs.modal', function () {
            if (pendingForm && pendingForm.dataset.confirmed !== '1') pendingForm = null;
        });
    }

    // Browser confirm before a form submits: <form data-confirm-native="Message">. Cancelling marks the submit as
    // prevented, so the double-submit lock below leaves the button alone (as the old inline onsubmit did).
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (form.matches('form[data-confirm-native]') && !window.confirm(form.dataset.confirmNative)) e.preventDefault();
    }, true);

    // Submit the form as soon as a field changes: <select data-autosubmit>.
    // data-autosubmit-clear="from to" empties those fields first (a new period replaces custom dates).
    document.addEventListener('change', function (e) {
        var field = e.target;
        if (!field.matches('[data-autosubmit]') || !field.form) return;
        (field.dataset.autosubmitClear || '').split(' ').forEach(function (name) {
            if (name && field.form.elements[name]) field.form.elements[name].value = '';
        });
        field.form.submit();
    });

    // Copy a field's value: <button data-copy-from="#fieldId">; the button then says "Copied!".
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-copy-from]');
        var field = btn && document.querySelector(btn.dataset.copyFrom);
        if (!field) return;
        navigator.clipboard.writeText(field.value);
        btn.innerText = 'Copied!';
    });

    // Prevent double submits: disable the submit button and show a spinner (POST forms only).
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (e.defaultPrevented || (form.method || '').toLowerCase() !== 'post' || form.hasAttribute('data-no-lock')) return;
        if (form.dataset.submitting === '1') { e.preventDefault(); return; }
        form.dataset.submitting = '1';
        var btn = e.submitter || form.querySelector('button[type=submit], button:not([type])');
        if (btn) {
            btn.dataset.label = btn.innerHTML;
            btn.disabled = true;
            btn.insertAdjacentHTML('afterbegin', '<span class="spinner-border me-1" aria-hidden="true"></span>');
        }
        // A file download keeps the page open: release the lock after a while.
        setTimeout(function () {
            form.dataset.submitting = '';
            if (btn && btn.dataset.label) { btn.innerHTML = btn.dataset.label; btn.disabled = false; }
        }, 8000);
    });
    // Back/forward cache can restore a page with a locked button.
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        document.querySelectorAll('form[data-submitting="1"]').forEach(function (f) {
            f.dataset.submitting = '';
            f.querySelectorAll('button[disabled]').forEach(function (b) { if (b.dataset.label) b.innerHTML = b.dataset.label; b.disabled = false; });
        });
    });

    // Warn before leaving a form with unsaved changes: <form data-dirty-guard>
    document.querySelectorAll('form[data-dirty-guard]').forEach(function (form) {
        var dirty = false;
        form.addEventListener('input', function () { dirty = true; });
        form.addEventListener('change', function () { dirty = true; });
        form.addEventListener('submit', function () { dirty = false; });
        window.addEventListener('beforeunload', function (e) {
            if (!dirty) return;
            e.preventDefault();
            e.returnValue = '';
        });
    });

    // Show/hide a field (its hidden attribute) based on a select value: <select data-toggle-target="#id" data-toggle-value="paid">
    document.querySelectorAll('select[data-toggle-target]').forEach(function (sel) {
        var target = document.querySelector(sel.dataset.toggleTarget);
        var sync = function () { if (target) target.hidden = sel.value !== sel.dataset.toggleValue; };
        sel.addEventListener('change', sync);
        sync();
    });

    // Print the invoice preview iframe: <button data-print-frame="#iframeId" data-print-title="Invoice-123">
    document.querySelectorAll('[data-print-frame]').forEach(function (b) {
        b.addEventListener('click', function () {
            var f = document.querySelector(b.dataset.printFrame);
            if (!f) return;
            var printNow = function () {
                var oldTitle = document.title;
                var newTitle = b.dataset.printTitle;
                if (newTitle) document.title = newTitle;
                var restore = function () { document.title = oldTitle; };
                if (newTitle) {
                    document.title = newTitle;
                    window.addEventListener('afterprint', restore, { once: true });
                    f.contentWindow.addEventListener('afterprint', restore, { once: true });
                }
                f.contentWindow.focus();
                f.contentWindow.print();
            };
            if (!f.src && f.dataset.src) { f.src = f.dataset.src; f.addEventListener('load', printNow, { once: true }); return; }
            printNow();
        });
    });

    // Bootstrap tooltips
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) { bootstrap.Tooltip.getOrCreateInstance(el); });

    // Live ticking timer for any active running time entry in the admin panel
    function updateLiveTimers() {
        document.querySelectorAll('[data-running-timer]').forEach(function (el) {
            var startTs = parseInt(el.dataset.started, 10);
            if (!startTs || isNaN(startTs)) return;
            var nowSec = Math.floor(Date.now() / 1000);
            var elapsed = Math.max(0, nowSec - startTs);
            var h = Math.floor(elapsed / 3600);
            var m = Math.floor((elapsed % 3600) / 60);
            var s = elapsed % 60;
            var pad = function (n) { return n < 10 ? '0' + n : n; };
            var clockStr = pad(h) + ':' + pad(m) + ':' + pad(s);
            var clockEl = el.querySelector('[data-live-clock]');
            if (clockEl) {
                clockEl.textContent = clockStr;
            }
        });
    }
    setInterval(updateLiveTimers, 1000);
    updateLiveTimers();
})();
