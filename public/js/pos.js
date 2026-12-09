/*
 * SMART RESTAURANT POS — layar kasir.
 * Nilai yang tampil di keranjang adalah PRATINJAU; server menghitung ulang dan
 * nilai dari server yang disimpan (lihat OrderCalculator di PHP).
 */
(function () {
    'use strict';

    var B = window.POS_BOOT;
    var csrf = document.querySelector('meta[name="csrf-token"]').content;
    var $ = function (sel, root) { return (root || document).querySelector(sel); };
    var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
    var modal = function (id) { return bootstrap.Modal.getOrCreateInstance(document.getElementById(id)); };
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
    var rp = function (n) { return 'Rp ' + Math.round(n || 0).toLocaleString('id-ID'); };
    var productsById = {};
    B.products.forEach(function (p) { productsById[p.id] = p; });

    var state = {
        category: null, search: '',
        orderType: 'dine_in', tableId: null, customerId: null, customerName: '', customerLabel: '',
        items: [], discount: null, orderId: null, appendTo: null, appendNumber: null, heldNumber: null
    };

    // ---------- Perhitungan pratinjau (sama dengan OrderCalculator) ----------
    function pct(amount, rate) {
        var r = Math.round(parseFloat(rate || 0) * 100);
        return Math.floor((amount * r + 5000) / 10000);
    }
    function disc(base, d) {
        if (!d || !d.type || d.value === '' || d.value == null) { return 0; }
        return d.type === 'percent' ? pct(base, d.value) : Math.min(base, Math.round(parseFloat(d.value)));
    }
    function totals() {
        var subtotal = 0;
        state.items.forEach(function (i) {
            var gross = (i.unit_price + i.modifiers_price) * i.quantity;
            i._discount = disc(gross, i.discount);
            i._line = gross - i._discount;
            subtotal += i._line;
        });
        var discount = disc(subtotal, state.discount);
        var base = subtotal - discount;
        var service = pct(base, B.settings.service_charge_rate);
        var tax = pct(base + (B.settings.service_charge_taxable ? service : 0), B.settings.tax_rate);
        var total = base + service + tax, rounding = 0;
        if (B.settings.rounding > 0 && total > 0) {
            var r = Math.floor((total + B.settings.rounding / 2) / B.settings.rounding) * B.settings.rounding;
            rounding = r - total; total = r;
        }
        return { subtotal: subtotal, discount: discount, service: service, tax: tax, rounding: rounding, total: total };
    }
    function hasDiscount() {
        return !!(state.discount && state.discount.type) || state.items.some(function (i) { return i.discount && i.discount.type; });
    }

    // ---------- HTTP ----------
    function api(method, url, body) {
        return fetch(url, {
            method: method,
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : undefined,
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (!res.ok) { var e = new Error(data.message || ('Galat ' + res.status)); e.data = data; e.status = res.status; throw e; }
                return data;
            });
        });
    }
    function toast(msg, type) {
        var el = document.createElement('div');
        el.className = 'toast align-items-center text-bg-' + (type || 'success') + ' border-0 mb-2';
        el.innerHTML = '<div class="d-flex"><div class="toast-body">' + esc(msg) + '</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';
        $('#posToasts').appendChild(el);
        bootstrap.Toast.getOrCreateInstance(el, { delay: 4000 }).show();
    }
    function showError(err) {
        var d = err.data || {};
        if (d.shortages && d.shortages.length) {
            var rows = d.shortages.map(function (s) { return '<li><b>' + esc(s.name) + '</b>: butuh ' + esc(s.required) + ' ' + esc(s.unit) + ', tersedia ' + esc(s.available) + ' ' + esc(s.unit) + '</li>'; }).join('');
            result('<i class="bi bi-exclamation-octagon text-danger display-5"></i><h5 class="mt-2">Stok bahan tidak cukup</h5><ul class="text-start small">' + rows + '</ul><p class="small text-secondary mb-0">Pesanan tidak disimpan. Kurangi jumlah atau hubungi bagian inventori.</p>',
                '<button class="btn btn-primary" data-bs-dismiss="modal">Mengerti</button>');
            return;
        }
        var msg = err.message;
        if (d.errors) { msg = Object.keys(d.errors).map(function (k) { return d.errors[k][0]; }).join(' '); }
        toast(msg, 'danger');
    }
    function result(body, foot) {
        $('#mResultBody').innerHTML = body; $('#mResultFoot').innerHTML = foot; modal('mResult').show();
    }

    // ---------- Persetujuan manager ----------
    var approveResolve = null, approveAction = null;
    function requestApproval(action, text) {
        return new Promise(function (resolve, reject) {
            approveResolve = { resolve: resolve, reject: reject }; approveAction = action;
            $('#mApproveText').textContent = text; $('#mApproveError').textContent = '';
            $('#mApproveUser').value = ''; $('#mApprovePin').value = '';
            modal('mApprove').show();
            setTimeout(function () { $('#mApproveUser').focus(); }, 300);
        });
    }
    $('#mApproveOk').addEventListener('click', function () {
        api('POST', B.urls.authorize, { action: approveAction, username: $('#mApproveUser').value, pin: $('#mApprovePin').value })
            .then(function (data) { modal('mApprove').hide(); toast('Disetujui oleh ' + data.approver); approveResolve.resolve({ id: data.id, token: data.token }); })
            .catch(function (e) { $('#mApproveError').textContent = (e.data && e.data.errors && e.data.errors.pin) ? e.data.errors.pin[0] : e.message; });
    });
    $('#mApproveCancel').addEventListener('click', function () { modal('mApprove').hide(); approveResolve.reject(new Error('cancelled')); });
    function approvalFor(action, needed, text) {
        if (!needed) { return Promise.resolve(null); }
        var self = action === 'discount' ? B.can.approve_discount : B.can.void;
        return self ? Promise.resolve(null) : requestApproval(action, text);
    }

    // ---------- Katalog ----------
    function renderCategories() {
        var html = '<button class="btn ' + (state.category === null ? 'btn-dark' : 'btn-light') + '" data-cat="">Semua</button>';
        B.categories.forEach(function (c) {
            html += '<button class="btn ' + (state.category === c.id ? 'btn-dark' : 'btn-light') + '" data-cat="' + c.id + '">' + esc(c.name) + '</button>';
        });
        $('#posCats').innerHTML = html;
    }
    function renderProducts() {
        var q = state.search.toLowerCase();
        var list = B.products.filter(function (p) {
            return (state.category === null || p.category_id === state.category)
                && (!q || p.name.toLowerCase().indexOf(q) >= 0 || (p.sku || '').toLowerCase().indexOf(q) >= 0 || p.barcode === state.search);
        });
        if (!list.length) { $('#posGrid').innerHTML = '<div class="pos-empty">Tidak ada menu yang tersedia saat ini.</div>'; return; }
        $('#posGrid').innerHTML = list.map(function (p) {
            var ph = p.photo ? ' style="background-image:url(\'' + encodeURI(p.photo) + '\')"' : '';
            return '<button type="button" class="pos-product" data-id="' + p.id + '"><div class="ph"' + ph + '>' + (p.photo ? '' : '<i class="bi bi-cup-straw"></i>') + '</div>'
                + '<div class="meta"><span class="name">' + esc(p.name) + '</span><span class="price">' + rp(p.price) + (p.variants.length ? '+' : '') + '</span></div></button>';
        }).join('');
    }
    $('#posCats').addEventListener('click', function (e) {
        var b = e.target.closest('[data-cat]'); if (!b) { return; }
        state.category = b.dataset.cat ? parseInt(b.dataset.cat, 10) : null; renderCategories(); renderProducts();
    });
    $('#posSearch').addEventListener('input', function (e) { state.search = e.target.value.trim(); renderProducts(); });
    $('#posSearch').addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') { return; }
        var hit = B.products.filter(function (p) { return p.barcode && p.barcode === state.search; })[0];
        if (hit) { openProduct(hit); e.target.value = ''; state.search = ''; renderProducts(); }
    });
    $('#posGrid').addEventListener('click', function (e) {
        var b = e.target.closest('[data-id]'); if (b) { openProduct(productsById[b.dataset.id]); }
    });

    // ---------- Modal produk ----------
    var draft = null;
    function openProduct(p) {
        if (!p.variants.length && !p.modifiers.length) { addItem(p, null, [], 1, ''); return; }
        var def = p.variants.filter(function (v) { return v.is_default; })[0] || p.variants[0] || null;
        draft = { product: p, variant: def, modifiers: [], qty: 1 };
        $('#mProductTitle').textContent = p.name;
        $('#mProductVariants').innerHTML = p.variants.length ? '<div class="fw-semibold mb-2">Varian</div><div class="choice">' + p.variants.map(function (v) {
            return '<button type="button" class="btn ' + (def && def.id === v.id ? 'btn-dark' : 'btn-outline-dark') + '" data-variant="' + v.id + '">' + esc(v.name) + '<br><small>' + rp(v.price) + '</small></button>';
        }).join('') + '</div>' : '';
        $('#mProductModifiers').innerHTML = p.modifiers.length ? '<div class="fw-semibold mb-2">Topping &amp; modifier</div><div class="choice">' + p.modifiers.map(function (m) {
            return '<button type="button" class="btn btn-outline-secondary" data-mod="' + m.id + '">' + esc(m.name) + '<br><small>' + (m.price ? '+' + rp(m.price) : 'gratis') + '</small></button>';
        }).join('') + '</div>' : '';
        $('#mProductNotes').value = ''; $('#mProductQty').textContent = '1';
        modal('mProduct').show();
    }
    $('#mProduct').addEventListener('click', function (e) {
        var v = e.target.closest('[data-variant]'), m = e.target.closest('[data-mod]'), q = e.target.closest('[data-q]');
        if (v) {
            draft.variant = draft.product.variants.filter(function (x) { return x.id === parseInt(v.dataset.variant, 10); })[0];
            $$('[data-variant]', $('#mProduct')).forEach(function (b) { b.className = 'btn ' + (b === v ? 'btn-dark' : 'btn-outline-dark'); });
        }
        if (m) {
            var id = parseInt(m.dataset.mod, 10), idx = draft.modifiers.indexOf(id);
            if (idx >= 0) { draft.modifiers.splice(idx, 1); m.className = 'btn btn-outline-secondary'; } else { draft.modifiers.push(id); m.className = 'btn btn-secondary'; }
        }
        if (q) { draft.qty = Math.max(1, draft.qty + parseInt(q.dataset.q, 10)); $('#mProductQty').textContent = draft.qty; }
    });
    $('#mProductAdd').addEventListener('click', function () {
        addItem(draft.product, draft.variant, draft.modifiers, draft.qty, $('#mProductNotes').value.trim());
        modal('mProduct').hide();
    });

    // ---------- Keranjang ----------
    function addItem(p, variant, modifierIds, qty, notes) {
        var mods = p.modifiers.filter(function (m) { return modifierIds.indexOf(m.id) >= 0; });
        var key = [p.id, variant ? variant.id : 0, modifierIds.slice().sort().join('.'), notes].join('|');
        var same = state.items.filter(function (i) { return i.key === key && !(i.discount && i.discount.type); })[0];
        if (same) { same.quantity += qty; } else {
            state.items.push({
                key: key, product_id: p.id, product_variant_id: variant ? variant.id : null, modifier_ids: modifierIds.slice(),
                name: p.name + (variant ? ' (' + variant.name + ')' : ''), modifiers: mods.map(function (m) { return m.name; }),
                unit_price: variant ? variant.price : p.price, modifiers_price: mods.reduce(function (s, m) { return s + m.price; }, 0),
                quantity: qty, notes: notes, discount: null
            });
        }
        renderCart();
    }
    function renderCart() {
        var t = totals();
        if (!state.items.length) {
            $('#posLines').innerHTML = '<div class="pos-empty"><i class="bi bi-basket display-6"></i><p class="mt-2 mb-0">Belum ada item. Ketuk menu untuk menambahkan.</p></div>';
        } else {
            $('#posLines').innerHTML = state.items.map(function (i, idx) {
                var sub = [];
                if (i.modifiers.length) { sub.push('+ ' + i.modifiers.map(esc).join(', ')); }
                if (i.notes) { sub.push('<i>' + esc(i.notes) + '</i>'); }
                if (i._discount) { sub.push('<span class="text-danger">Diskon −' + rp(i._discount) + '</span>'); }
                return '<div class="pos-line"><div class="d-flex justify-content-between gap-2"><div><div class="title">' + esc(i.name) + '</div><div class="sub">' + rp(i.unit_price + i.modifiers_price) + (sub.length ? ' · ' + sub.join(' · ') : '') + '</div></div>'
                    + '<div class="fw-semibold text-nowrap">' + rp(i._line) + '</div></div>'
                    + '<div class="d-flex align-items-center gap-2 mt-2"><div class="qty"><button type="button" data-act="dec" data-i="' + idx + '">−</button><span>' + i.quantity + '</span><button type="button" data-act="inc" data-i="' + idx + '">+</button></div>'
                    + (B.can.discount || B.can.approve_discount ? '<button type="button" class="btn btn-sm btn-light" data-act="disc" data-i="' + idx + '" title="Diskon item"><i class="bi bi-percent"></i></button>' : '')
                    + '<button type="button" class="btn btn-sm btn-light" data-act="note" data-i="' + idx + '" title="Catatan"><i class="bi bi-chat-left-text"></i></button>'
                    + '<button type="button" class="btn btn-sm btn-outline-danger ms-auto" data-act="del" data-i="' + idx + '" title="Hapus"><i class="bi bi-trash"></i></button></div></div>';
            }).join('');
        }
        var discBtn = (B.can.discount || B.can.approve_discount) ? '<button class="btn btn-link btn-sm p-0" type="button" id="btnOrderDiscount">' + (state.discount ? 'Ubah diskon' : '+ Diskon transaksi') + '</button>' : '';
        $('#posTotals').innerHTML =
            '<div class="d-flex justify-content-between"><span>Subtotal</span><span>' + rp(t.subtotal) + '</span></div>'
            + (t.discount ? '<div class="d-flex justify-content-between text-danger"><span>Diskon</span><span>−' + rp(t.discount) + '</span></div>' : '')
            + (t.service ? '<div class="d-flex justify-content-between"><span>Service charge</span><span>' + rp(t.service) + '</span></div>' : '')
            + (t.tax ? '<div class="d-flex justify-content-between"><span>Pajak</span><span>' + rp(t.tax) + '</span></div>' : '')
            + (t.rounding ? '<div class="d-flex justify-content-between"><span>Pembulatan</span><span>' + rp(t.rounding) + '</span></div>' : '')
            + '<div class="d-flex justify-content-between align-items-center mt-1"><span>' + discBtn + '</span><span class="grand">' + rp(t.total) + '</span></div>';
        var appending = !!state.appendTo;
        $('#btnHold').disabled = !state.items.length || appending;
        $('#btnSubmit').disabled = !state.items.length;
        $('#btnPay').disabled = !state.items.length || appending;
        $('#btnSubmit').innerHTML = appending ? '<i class="bi bi-plus-circle"></i><br><small>Tambahkan</small>' : '<i class="bi bi-send"></i><br><small>Kirim</small>';
        var mode = $('#posMode');
        if (appending) { mode.classList.remove('d-none'); mode.innerHTML = 'Menambah item ke <b>' + esc(state.appendNumber) + '</b> · <a href="#" id="cancelMode">batal</a>'; }
        else if (state.orderId) { mode.classList.remove('d-none'); mode.innerHTML = 'Melanjutkan pesanan ditahan <b>' + esc(state.heldNumber) + '</b> · <a href="#" id="cancelMode">kosongkan</a>'; }
        else { mode.classList.add('d-none'); }
    }
    $('#posLines').addEventListener('click', function (e) {
        var b = e.target.closest('[data-act]'); if (!b) { return; }
        var i = state.items[b.dataset.i];
        if (b.dataset.act === 'inc') { i.quantity++; }
        if (b.dataset.act === 'dec') { i.quantity > 1 ? i.quantity-- : state.items.splice(b.dataset.i, 1); }
        if (b.dataset.act === 'del') { state.items.splice(b.dataset.i, 1); }
        if (b.dataset.act === 'note') { var n = window.prompt('Catatan untuk dapur', i.notes || ''); if (n !== null) { i.notes = n.trim().slice(0, 255); } }
        if (b.dataset.act === 'disc') { openDiscount(i); return; }
        renderCart();
    });
    $('#posTotals').addEventListener('click', function (e) { if (e.target.id === 'btnOrderDiscount') { openDiscount(null); } });
    document.addEventListener('click', function (e) { if (e.target.id === 'cancelMode') { e.preventDefault(); resetCart(); } });

    // ---------- Diskon ----------
    var discountTarget = null;
    function openDiscount(item) {
        discountTarget = item;
        var d = item ? item.discount : state.discount;
        $('#mDiscountTitle').textContent = item ? 'Diskon item: ' + item.name : 'Diskon transaksi';
        $('#dtPercent').checked = !d || d.type === 'percent'; $('#dtAmount').checked = !!d && d.type === 'amount';
        $('#mDiscountValue').value = d ? d.value : '';
        modal('mDiscount').show();
    }
    $('#mDiscountSave').addEventListener('click', function () {
        var type = $('input[name=dtype]:checked').value, raw = $('#mDiscountValue').value.replace(',', '.').replace(/[^0-9.]/g, '');
        var val = parseFloat(raw);
        if (!(val > 0) || (type === 'percent' && val > 100)) { toast('Nilai diskon tidak valid.', 'danger'); return; }
        var d = { type: type, value: type === 'amount' ? String(Math.round(val)) : String(val) };
        if (discountTarget) { discountTarget.discount = d; } else { state.discount = d; }
        modal('mDiscount').hide(); renderCart();
    });
    $('#mDiscountClear').addEventListener('click', function () {
        if (discountTarget) { discountTarget.discount = null; } else { state.discount = null; }
        modal('mDiscount').hide(); renderCart();
    });

    // ---------- Jenis pesanan, meja, pelanggan ----------
    function renderTables() {
        var sel = $('#posTable');
        sel.innerHTML = '<option value="">Pilih meja…</option>' + B.tables.map(function (t) {
            return '<option value="' + t.id + '"' + (state.tableId === t.id ? ' selected' : '') + '>Meja ' + esc(t.number) + (t.area ? ' · ' + esc(t.area) : '') + (t.status === 'occupied' ? ' (terisi)' : '') + '</option>';
        }).join('');
        sel.disabled = state.orderType !== 'dine_in';
        if (state.orderType !== 'dine_in') { sel.innerHTML = '<option>Tanpa meja</option>'; }
    }
    $('#posTypes').addEventListener('click', function (e) {
        var b = e.target.closest('[data-type]'); if (!b) { return; }
        state.orderType = b.dataset.type;
        $$('[data-type]').forEach(function (x) { x.classList.toggle('active', x === b); });
        renderTables();
    });
    $('#posTable').addEventListener('change', function (e) { state.tableId = e.target.value ? parseInt(e.target.value, 10) : null; });

    var custPick = null;
    $('#btnCustomer').addEventListener('click', function () {
        custPick = state.customerId ? { id: state.customerId, name: state.customerLabel } : null;
        $('#mCustName').value = state.customerName; $('#mCustSearch').value = ''; $('#mCustList').innerHTML = '';
        modal('mCustomer').show();
    });
    var custTimer = null;
    $('#mCustSearch').addEventListener('input', function (e) {
        clearTimeout(custTimer);
        custTimer = setTimeout(function () {
            api('GET', B.urls.customers + '?q=' + encodeURIComponent(e.target.value)).then(function (d) {
                $('#mCustList').innerHTML = d.customers.map(function (c) {
                    return '<button type="button" class="list-group-item list-group-item-action" data-cust="' + c.id + '" data-name="' + esc(c.name) + '">' + esc(c.name) + ' <small class="text-secondary">' + esc(c.phone || '') + '</small></button>';
                }).join('') || '<div class="small text-secondary">Tidak ditemukan.</div>';
            }).catch(showError);
        }, 250);
    });
    $('#mCustList').addEventListener('click', function (e) {
        var b = e.target.closest('[data-cust]'); if (!b) { return; }
        custPick = { id: parseInt(b.dataset.cust, 10), name: b.dataset.name };
        $$('[data-cust]').forEach(function (x) { x.classList.toggle('active', x === b); });
    });
    $('#mCustCreate').addEventListener('click', function () {
        api('POST', B.urls.customers, { name: $('#mCustNewName').value, phone: $('#mCustNewPhone').value || null })
            .then(function (d) { custPick = { id: d.customer.id, name: d.customer.name }; toast('Pelanggan disimpan.'); })
            .catch(showError);
    });
    $('#mCustOk').addEventListener('click', function () {
        state.customerName = $('#mCustName').value.trim();
        state.customerId = custPick ? custPick.id : null; state.customerLabel = custPick ? custPick.name : '';
        $('#customerLabel').textContent = state.customerLabel || state.customerName || 'Pelanggan';
        modal('mCustomer').hide();
    });
    $('#mCustClear').addEventListener('click', function () {
        state.customerId = null; state.customerName = ''; state.customerLabel = ''; custPick = null;
        $('#customerLabel').textContent = 'Pelanggan'; modal('mCustomer').hide();
    });

    // ---------- Simpan / kirim / bayar ----------
    function payloadItems() {
        return state.items.map(function (i) {
            return { product_id: i.product_id, product_variant_id: i.product_variant_id, modifier_ids: i.modifier_ids, quantity: i.quantity, notes: i.notes || null, discount: i.discount };
        });
    }
    function payload(action, auth, payments) {
        return {
            order_id: state.orderId, action: action, order_type: state.orderType,
            dining_table_id: state.orderType === 'dine_in' ? state.tableId : null,
            customer_id: state.customerId, customer_name: state.customerName || null,
            items: payloadItems(), discount: state.discount, authorization: auth, payments: payments || null
        };
    }
    function guard() {
        if (state.orderType === 'dine_in' && !state.tableId && !state.appendTo) { toast('Pilih meja untuk pesanan dine-in.', 'danger'); return false; }
        return true;
    }
    function save(action, payments) {
        return approvalFor('discount', hasDiscount(), 'Pesanan ini memiliki diskon. Minta manager memasukkan username dan PIN.')
            .then(function (auth) { return api('POST', B.urls.orders, payload(action, auth, payments)); });
    }
    $('#btnHold').addEventListener('click', function () {
        if (!guard()) { return; }
        save('hold').then(function (d) { toast('Pesanan ' + d.order.order_number + ' ditahan.'); resetCart(); refreshOpenCount(); })
            .catch(function (e) { if (e.message !== 'cancelled') { showError(e); } });
    });
    $('#btnSubmit').addEventListener('click', function () {
        if (state.appendTo) {
            approvalFor('discount', hasDiscount(), 'Item tambahan memiliki diskon.')
                .then(function (auth) { return api('POST', B.urls.order + '/' + state.appendTo + '/items', { items: payloadItems(), authorization: auth }); })
                .then(function (d) { toast('Item ditambahkan ke ' + d.order.order_number + '.'); resetCart(); })
                .catch(function (e) { if (e.message !== 'cancelled') { showError(e); } });
            return;
        }
        if (!guard()) { return; }
        save('submit').then(function (d) {
            toast('Pesanan ' + d.order.order_number + ' dikirim ke dapur (belum dibayar).'); resetCart(); refreshOpenCount();
        }).catch(function (e) { if (e.message !== 'cancelled') { showError(e); } });
    });
    $('#btnPay').addEventListener('click', function () {
        if (!guard()) { return; }
        openPayment(null, totals().total, '');
    });

    // ---------- Modal pembayaran ----------
    var payCtx = null;
    function payRow(methodId, amount) {
        var opts = B.paymentMethods.map(function (m) { return '<option value="' + m.id + '"' + (m.id === methodId ? ' selected' : '') + '>' + esc(m.name) + '</option>'; }).join('');
        var div = document.createElement('div');
        div.className = 'pay-row';
        div.innerHTML = '<div class="row g-2 align-items-center"><div class="col-md-4"><select class="form-select form-select-lg" data-f="method">' + opts + '</select></div>'
            + '<div class="col-md-4"><input class="form-control form-control-lg" data-f="amount" inputmode="numeric" placeholder="Nominal" value="' + (amount || '') + '"></div>'
            + '<div class="col-md-3"><input class="form-control form-control-lg" data-f="ref" placeholder="No. referensi"></div>'
            + '<div class="col-md-1"><button class="btn btn-outline-danger" type="button" data-f="del"><i class="bi bi-x-lg"></i></button></div>'
            + '<div class="col-12 d-flex flex-wrap gap-1" data-f="quick"></div></div>';
        $('#mPayRows').appendChild(div);
        syncRow(div);
    }
    function methodOf(row) { var id = parseInt($('[data-f=method]', row).value, 10); return B.paymentMethods.filter(function (m) { return m.id === id; })[0]; }
    function syncRow(row) {
        var m = methodOf(row);
        $('[data-f=ref]', row).classList.toggle('d-none', !m.requires_reference);
        $('[data-f=amount]', row).placeholder = m.is_cash ? 'Uang diterima' : 'Nominal';
        var quick = $('[data-f=quick]', row);
        if (m.is_cash) {
            var due = payCtx.due, opts = [due], steps = [5000, 10000, 20000, 50000, 100000];
            steps.forEach(function (s) { var v = Math.ceil(due / s) * s; if (opts.indexOf(v) < 0) { opts.push(v); } });
            quick.innerHTML = opts.slice(0, 5).map(function (v) { return '<button type="button" class="btn btn-light" data-cash="' + v + '">' + (v === due ? 'Uang pas' : rp(v)) + '</button>'; }).join('');
        } else { quick.innerHTML = ''; }
        updateChange();
    }
    function readPayments() {
        return $$('.pay-row').map(function (row) {
            var m = methodOf(row), n = parseInt(($('[data-f=amount]', row).value || '').replace(/[^0-9]/g, ''), 10) || 0;
            return m.is_cash ? { payment_method_id: m.id, tendered: n } : { payment_method_id: m.id, amount: n, reference_no: $('[data-f=ref]', row).value || null };
        });
    }
    function updateChange() {
        var ps = readPayments(), nonCash = 0, cash = 0;
        ps.forEach(function (p) { if (p.tendered != null) { cash += p.tendered; } else { nonCash += p.amount; } });
        var change = Math.max(0, cash - Math.max(0, payCtx.due - nonCash));
        $('#mPayChange').textContent = rp(change);
    }
    function openPayment(order, due, label) {
        payCtx = { order: order, due: due };
        $('#mPayDue').textContent = rp(due); $('#mPayOrder').textContent = label;
        $('#mPayRows').innerHTML = ''; $('#mPayError').textContent = '';
        payRow(B.paymentMethods[0] ? B.paymentMethods[0].id : null, '');
        modal('mPay').show();
    }
    $('#mPayRows').addEventListener('input', updateChange);
    $('#mPayRows').addEventListener('change', function (e) { if (e.target.dataset.f === 'method') { syncRow(e.target.closest('.pay-row')); } });
    $('#mPayRows').addEventListener('click', function (e) {
        var c = e.target.closest('[data-cash]'), d = e.target.closest('[data-f=del]');
        if (c) { $('[data-f=amount]', c.closest('.pay-row')).value = c.dataset.cash; updateChange(); }
        if (d && $$('.pay-row').length > 1) { d.closest('.pay-row').remove(); updateChange(); }
    });
    $('#mPayAddRow').addEventListener('click', function () {
        var nonCash = B.paymentMethods.filter(function (m) { return !m.is_cash; })[0];
        payRow(nonCash ? nonCash.id : B.paymentMethods[0].id, '');
    });
    $('#mPayConfirm').addEventListener('click', function () {
        var payments = readPayments().filter(function (p) { return (p.tendered || p.amount) > 0; });
        if (!payments.length) { $('#mPayError').textContent = 'Isi nominal pembayaran.'; return; }
        var btn = $('#mPayConfirm'); btn.disabled = true;
        var req = payCtx.order
            ? api('POST', B.urls.order + '/' + payCtx.order + '/payments', { payments: payments })
            : save('submit', payments);
        req.then(function (d) {
            modal('mPay').hide();
            if (!payCtx.order) { resetCart(); }
            paid(d.order); refreshOpenCount();
        }).catch(function (e) {
            if (e.message === 'cancelled') { return; }
            if (e.data && e.data.shortages) { modal('mPay').hide(); showError(e); return; }
            $('#mPayError').textContent = (e.data && e.data.errors) ? Object.values(e.data.errors).map(function (x) { return x[0]; }).join(' ') : e.message;
        }).finally(function () { btn.disabled = false; });
    });
    function paid(order) {
        var done = order.status === 'paid';
        var body = done
            ? '<i class="bi bi-check-circle text-success display-4"></i><h4 class="mt-2">Pembayaran berhasil</h4><p class="mb-1">' + esc(order.order_number) + '</p><p class="fs-4 mb-0">Kembalian <b>' + rp(order.totals.change_total) + '</b></p>'
            : '<i class="bi bi-hourglass-split text-warning display-5"></i><h5 class="mt-2">Pembayaran sebagian tercatat</h5><p class="mb-0">Sisa tagihan <b>' + rp(order.totals.balance_due) + '</b></p>';
        result(body, '<a class="btn btn-dark" target="_blank" rel="noopener" href="' + order.receipt_url + '?print=1">Cetak struk</a><button class="btn btn-primary" data-bs-dismiss="modal">Pesanan baru</button>');
        if (done && B.settings.auto_print) { window.open(order.receipt_url + '?print=1', '_blank', 'noopener'); }
    }

    // ---------- Pesanan aktif ----------
    // Status dapur dipantau berkala; kasir diberi tahu saat pesanan siap disajikan.
    var kitchenSeen = {};
    function refreshOpenCount() {
        api('GET', B.urls.open).then(function (d) {
            $('#openCount').textContent = d.orders.length || '';
            d.orders.forEach(function (o) {
                if (o.kitchen_status === 'ready' && kitchenSeen[o.id] && kitchenSeen[o.id] !== 'ready') {
                    toast('Pesanan ' + o.order_number + (o.table ? ' (Meja ' + o.table + ')' : '') + ' siap disajikan.', 'success');
                }
                kitchenSeen[o.id] = o.kitchen_status;
            });
        }).catch(function () {});
    }
    setInterval(refreshOpenCount, 8000);
    function loadOrders() {
        $('#mOrdersBody').innerHTML = '<tr><td colspan="8" class="text-center py-4 text-secondary">Memuat…</td></tr>';
        api('GET', B.urls.open).then(function (d) {
            $('#openCount').textContent = d.orders.length || '';
            $('#mOrdersBody').innerHTML = d.orders.map(function (o) {
                var acts = o.status === 'held'
                    ? '<button class="btn btn-sm btn-primary" data-o="resume" data-id="' + o.id + '">Lanjutkan</button>'
                    : '<button class="btn btn-sm btn-primary" data-o="pay" data-id="' + o.id + '">Bayar</button> <button class="btn btn-sm btn-light" data-o="add" data-id="' + o.id + '" data-no="' + esc(o.order_number) + '">+ Item</button> <button class="btn btn-sm btn-light" data-o="split" data-id="' + o.id + '">Split</button>';
                return '<tr><td><b>' + esc(o.order_number) + '</b><div class="small text-secondary">' + esc(o.time) + ' · ' + esc(o.cashier || '') + '</div></td>'
                    + '<td><span class="badge ' + (o.status === 'held' ? 'badge-soft-secondary' : 'badge-soft-warning') + '">' + esc(o.status_label) + '</span></td>'
                    + '<td>' + (o.kitchen_label ? '<span class="badge ' + (o.kitchen_status === 'ready' ? 'badge-soft-success' : 'badge-soft-secondary') + '">' + esc(o.kitchen_label) + '</span>' : '—') + '</td>'
                    + '<td>' + esc(o.order_type) + (o.table ? ' · Meja ' + esc(o.table) : '') + '</td><td>' + esc(o.customer_name || '—') + '</td>'
                    + '<td class="text-end">' + rp(o.grand_total) + '</td><td class="text-end">' + rp(o.balance_due) + '</td>'
                    + '<td class="text-end text-nowrap">' + acts + ' <button class="btn btn-sm btn-outline-danger" data-o="void" data-id="' + o.id + '" data-no="' + esc(o.order_number) + '"><i class="bi bi-x-circle"></i></button></td></tr>';
            }).join('') || '<tr><td colspan="8" class="text-center py-4 text-secondary">Tidak ada pesanan aktif.</td></tr>';
        }).catch(showError);
    }
    $('#btnOpenOrders').addEventListener('click', function () { loadOrders(); modal('mOrders').show(); });
    $('#mOrdersBody').addEventListener('click', function (e) {
        var b = e.target.closest('[data-o]'); if (!b) { return; }
        var id = parseInt(b.dataset.id, 10);
        if (b.dataset.o === 'add') {
            resetCart(); state.appendTo = id; state.appendNumber = b.dataset.no; modal('mOrders').hide(); renderCart(); return;
        }
        if (b.dataset.o === 'void') { openVoid(id, b.dataset.no); return; }
        api('GET', B.urls.order + '/' + id).then(function (d) {
            var o = d.order;
            if (b.dataset.o === 'resume') { modal('mOrders').hide(); loadIntoCart(o); }
            if (b.dataset.o === 'pay') { modal('mOrders').hide(); openPayment(o.id, o.totals.balance_due, o.order_number); }
            if (b.dataset.o === 'split') { modal('mOrders').hide(); openSplit(o); }
        }).catch(showError);
    });
    function loadIntoCart(o) {
        resetCart();
        state.orderId = o.id; state.heldNumber = o.order_number; state.orderType = o.order_type; state.tableId = o.dining_table_id;
        state.customerId = o.customer_id; state.customerName = o.customer_name || ''; state.discount = o.discount && o.discount.type ? { type: o.discount.type, value: String(parseFloat(o.discount.value)) } : null;
        o.items.forEach(function (i) {
            var p = productsById[i.product_id];
            var mods = p ? p.modifiers.filter(function (m) { return i.modifier_ids.indexOf(m.id) >= 0; }) : [];
            state.items.push({
                key: 'r' + i.id, product_id: i.product_id, product_variant_id: i.product_variant_id, modifier_ids: i.modifier_ids,
                name: i.name, modifiers: mods.map(function (m) { return m.name; }), unit_price: i.unit_price, modifiers_price: i.modifiers_price,
                quantity: i.quantity, notes: i.notes, discount: i.discount && i.discount.type ? { type: i.discount.type, value: String(parseFloat(i.discount.value)) } : null
            });
        });
        $$('[data-type]').forEach(function (x) { x.classList.toggle('active', x.dataset.type === state.orderType); });
        $('#customerLabel').textContent = state.customerName || 'Pelanggan';
        renderTables(); renderCart();
    }

    // ---------- Split bill ----------
    var splitOrder = null;
    function openSplit(o) {
        splitOrder = o; $('#mSplitOrder').textContent = o.order_number;
        $('#mSplitItems').innerHTML = o.items.map(function (i) {
            return '<div class="d-flex align-items-center justify-content-between border-bottom py-2"><div>' + esc(i.name) + '<div class="small text-secondary">' + i.quantity + ' × ' + rp(i.unit_price + i.modifiers_price) + '</div></div>'
                + '<input type="number" min="0" max="' + i.quantity + '" value="0" class="form-control" style="width:90px" data-split="' + i.id + '"></div>';
        }).join('');
        modal('mSplit').show();
    }
    $('#mSplitOk').addEventListener('click', function () {
        var items = $$('[data-split]').map(function (el) { return { order_item_id: parseInt(el.dataset.split, 10), quantity: parseInt(el.value, 10) || 0 }; })
            .filter(function (x) { return x.quantity > 0; });
        api('POST', B.urls.order + '/' + splitOrder.id + '/split', { items: items }).then(function (d) {
            modal('mSplit').hide(); toast('Tagihan baru ' + d.order.order_number + ' dibuat.'); refreshOpenCount();
        }).catch(showError);
    });

    // ---------- Void ----------
    var voidId = null;
    function openVoid(id, no) {
        voidId = id; $('#mVoidOrder').textContent = no; $('#mVoidReason').value = ''; $('#rsAuto').checked = true;
        modal('mOrders').hide(); modal('mVoid').show();
    }
    $('#mVoidOk').addEventListener('click', function () {
        var reason = $('#mVoidReason').value.trim();
        if (!reason) { toast('Alasan pembatalan wajib diisi.', 'danger'); return; }
        var restock = $('#rsAuto').checked ? null : $('#rsYes').checked;
        modal('mVoid').hide();
        approvalFor('void', true, 'Pembatalan pesanan memerlukan persetujuan manager.')
            .then(function (auth) { return api('POST', B.urls.order + '/' + voidId + '/void', { reason: reason, restock: restock, authorization: auth }); })
            .then(function (d) { toast('Pesanan ' + d.order.order_number + ' dibatalkan.'); refreshOpenCount(); })
            .catch(function (e) { if (e.message !== 'cancelled') { showError(e); } });
    });

    // ---------- Reset ----------
    function resetCart() {
        state.items = []; state.discount = null; state.orderId = null; state.appendTo = null; state.appendNumber = null; state.heldNumber = null;
        state.tableId = null; state.customerId = null; state.customerName = ''; state.customerLabel = '';
        $('#customerLabel').textContent = 'Pelanggan';
        renderTables(); renderCart();
    }

    renderCategories(); renderProducts(); renderTables(); renderCart(); refreshOpenCount();
})();
