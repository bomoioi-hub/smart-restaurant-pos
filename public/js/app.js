/* SMART RESTAURANT POS — perilaku UI umum (tanpa dependensi selain Bootstrap) */
(function () {
    'use strict';

    // Tampilkan toast flash yang dirender server.
    document.querySelectorAll('.toast[data-autoshow]').forEach(function (el) {
        bootstrap.Toast.getOrCreateInstance(el, { delay: 5000 }).show();
    });

    // Buka/tutup sidebar di layar kecil.
    var sidebar = document.querySelector('.srp-sidebar');
    document.querySelectorAll('[data-srp-toggle="sidebar"]').forEach(function (btn) {
        btn.addEventListener('click', function () { sidebar && sidebar.classList.toggle('show'); });
    });

    // Konfirmasi aksi berisiko memakai modal Bootstrap, bukan window.confirm.
    var modalEl = document.getElementById('srpConfirmModal');
    if (modalEl) {
        var modal = new bootstrap.Modal(modalEl);
        var pendingForm = null;
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form.matches('form[data-confirm]') || form.dataset.confirmed === '1') { return; }
            e.preventDefault();
            pendingForm = form;
            modalEl.querySelector('[data-confirm-text]').textContent = form.dataset.confirm;
            modal.show();
        });
        modalEl.querySelector('[data-confirm-ok]').addEventListener('click', function () {
            if (!pendingForm) { return; }
            pendingForm.dataset.confirmed = '1';
            modal.hide();
            pendingForm.submit();
        });
    }

    // Cegah submit ganda.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (form.matches('form[data-confirm]') && form.dataset.confirmed !== '1') { return; }
        form.querySelectorAll('button[type=submit]').forEach(function (b) { b.disabled = true; });
    });
})();
