/* Kitchen Display System: polling ringan setiap 4 detik, tanpa WebSocket (cocok untuk XAMPP). */
(function () {
    'use strict';
    var csrf = document.querySelector('meta[name="csrf-token"]').content;
    var known = {}, first = true, sound = true, offset = 0;
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
    var NEXT = { pending: ['cooking', 'Mulai masak', 'btn-primary'], cooking: ['ready', 'Siap', 'btn-success'], ready: ['served', 'Sudah disajikan', 'btn-dark'] };
    var TYPES = { dine_in: 'Dine-in', takeaway: 'Takeaway', delivery: 'Delivery' };

    function beep() {
        if (!sound) { return; }
        try {
            var ctx = new (window.AudioContext || window.webkitAudioContext)(), o = ctx.createOscillator(), g = ctx.createGain();
            o.frequency.value = 880; o.connect(g); g.connect(ctx.destination); g.gain.value = 0.15;
            o.start(); setTimeout(function () { o.stop(); ctx.close(); }, 250);
        } catch (e) { /* audio tidak tersedia */ }
    }
    function mmss(sec) { var m = Math.floor(sec / 60), s = sec % 60; return m + ':' + (s < 10 ? '0' : '') + s; }

    function render(tickets) {
        var cols = { pending: [], cooking: [], ready: [] }, isNew = false;
        tickets.forEach(function (t) {
            if (!known[t.id] && !first && t.status === 'pending') { isNew = true; }
            known[t.id] = true;
            if (cols[t.status]) { cols[t.status].push(t); }
        });
        Object.keys(cols).forEach(function (st) {
            var list = document.querySelector('[data-col="' + st + '"]');
            document.querySelector('[data-count="' + st + '"]').textContent = cols[st].length;
            list.innerHTML = cols[st].map(card).join('') || '<div class="kds-empty">Kosong</div>';
        });
        if (isNew) { beep(); }
        first = false;
        tick();
    }
    function card(t) {
        var next = NEXT[t.status];
        var items = t.items.map(function (i) {
            return '<li><span class="q">' + i.quantity + '×</span>' + esc(i.name)
                + (i.modifiers ? '<small>+ ' + esc(i.modifiers) + '</small>' : '')
                + (i.notes ? '<small class="note">' + esc(i.notes) + '</small>' : '') + '</li>';
        }).join('');
        var where = (TYPES[t.order_type] || '') + (t.table ? ' · Meja ' + esc(t.table) : '') + (t.customer_name ? ' · ' + esc(t.customer_name) : '');
        return '<article class="ticket ' + t.status + '" data-received="' + t.received_at + '" data-ready="' + (t.ready_at || '') + '">'
            + '<header><div><div class="no">' + esc(t.order_number) + (t.sequence > 1 ? ' <span class="badge bg-warning text-dark">Tambahan ' + (t.sequence - 1) + '</span>' : '') + '</div><div class="small text-secondary">' + where + '</div></div>'
            + '<div class="timer" data-timer>0:00</div></header><ul>' + items + '</ul>'
            + '<footer><button class="btn ' + next[2] + '" data-advance="' + t.id + '" data-to="' + next[0] + '">' + next[1] + '</button>'
            + '<a class="btn btn-light" style="flex:0 0 52px" target="_blank" rel="noopener" href="' + t.print_url + '" title="Cetak tiket"><i class="bi bi-printer"></i></a></footer></article>';
    }
    function tick() {
        var now = Date.now() + offset;
        document.querySelectorAll('.ticket').forEach(function (el) {
            var end = el.dataset.ready ? Date.parse(el.dataset.ready) : now;
            var sec = Math.max(0, Math.floor((end - Date.parse(el.dataset.received)) / 1000));
            el.querySelector('[data-timer]').textContent = mmss(sec);
            el.classList.toggle('late', !el.dataset.ready && sec > window.KDS.lateMinutes * 60);
        });
        document.getElementById('kdsClock').textContent = new Date(now).toLocaleTimeString('id-ID');
    }
    function load() {
        fetch(window.KDS.board, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (d) {
                offset = Date.parse(d.server_time) - Date.now();
                document.getElementById('kdsConn').innerHTML = '<i class="bi bi-circle-fill text-success"></i> Terhubung';
                render(d.tickets);
            })
            .catch(function () { document.getElementById('kdsConn').innerHTML = '<i class="bi bi-circle-fill text-danger"></i> Terputus, mencoba lagi…'; });
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-advance]');
        if (b) {
            b.disabled = true;
            fetch(window.KDS.advanceBase + '/' + b.dataset.advance + '/advance', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ status: b.dataset.to })
            }).then(function (r) { return r.json().then(function (d) { if (!r.ok) { alert(d.message || 'Gagal memperbarui status.'); } }); })
              .finally(load);
        }
        if (e.target.closest('#kdsSound')) {
            sound = !sound;
            e.target.closest('#kdsSound').innerHTML = sound ? '<i class="bi bi-volume-up"></i> Suara aktif' : '<i class="bi bi-volume-mute"></i> Suara mati';
        }
    });
    load();
    setInterval(load, 4000);
    setInterval(tick, 1000);
})();
