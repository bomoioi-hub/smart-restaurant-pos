<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Kasir · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pos.css') }}">
</head>
<body class="pos">
<div class="pos-shell">
    <header class="pos-top">
        <div class="brand"><span class="srp-logo d-grid rounded" style="width:32px;height:32px;place-items:center;background:var(--srp-emerald)"><i class="bi bi-cup-hot"></i></span> KASIR</div>
        <div class="flex-grow-1">
            <input type="search" id="posSearch" class="form-control form-control-sm bg-transparent text-white border-secondary" placeholder="Cari menu, SKU, atau scan barcode…" autocomplete="off" style="max-width:420px">
        </div>
        <button class="btn btn-sm btn-ghost" type="button" id="btnOpenOrders"><i class="bi bi-receipt"></i> Pesanan aktif <span class="badge bg-warning text-dark" id="openCount"></span></button>
        @can('tables.manage')<a class="btn btn-sm btn-ghost" href="{{ route('tables.board') }}" target="_blank" title="Papan meja"><i class="bi bi-grid-3x3-gap"></i> Meja</a>@endcan
        <a class="btn btn-sm btn-ghost" href="{{ route('shifts.show', $shift) }}" title="Shift"><i class="bi bi-cash-stack"></i> Shift</a>
        <a class="btn btn-sm btn-ghost" href="{{ route('home') }}" title="Back office"><i class="bi bi-grid"></i></a>
        <span class="small text-white-50 d-none d-lg-inline">{{ auth()->user()->name }}</span>
    </header>

    <div class="pos-main">
        <section class="pos-catalog">
            <div class="pos-cats" id="posCats"></div>
            <div class="pos-grid" id="posGrid"></div>
        </section>

        <aside class="pos-cart">
            <div class="pos-cart-head">
                <div class="pos-mode d-none" id="posMode"></div>
                <div class="btn-group pos-types" role="group" id="posTypes">
                    <button class="btn btn-outline-dark active" data-type="dine_in" type="button">Dine-in</button>
                    <button class="btn btn-outline-dark" data-type="takeaway" type="button">Takeaway</button>
                    <button class="btn btn-outline-dark" data-type="delivery" type="button">Delivery</button>
                </div>
                <div class="d-flex gap-2">
                    <select class="form-select" id="posTable" aria-label="Meja"></select>
                    <button class="btn btn-light text-nowrap" type="button" id="btnCustomer"><i class="bi bi-person"></i> <span id="customerLabel">Pelanggan</span></button>
                </div>
            </div>
            <div class="pos-lines" id="posLines"></div>
            <div class="pos-totals" id="posTotals"></div>
            <div class="pos-actions">
                <button class="btn btn-light" type="button" id="btnHold"><i class="bi bi-pause-circle"></i><br><small>Tahan</small></button>
                <button class="btn btn-dark" type="button" id="btnSubmit"><i class="bi bi-send"></i><br><small>Kirim</small></button>
                <button class="btn btn-primary" type="button" id="btnPay"><i class="bi bi-wallet2"></i><br><small>Bayar</small></button>
            </div>
        </aside>
    </div>
</div>

{{-- Modal: varian, topping, catatan --}}
<div class="modal fade" id="mProduct" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="mProductTitle"></h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
    <div class="modal-body">
        <div id="mProductVariants"></div>
        <div id="mProductModifiers" class="mt-3"></div>
        <div class="row g-2 mt-3 align-items-end">
            <div class="col-md-8"><label class="form-label small">Catatan untuk dapur</label><input class="form-control" id="mProductNotes" maxlength="255" placeholder="mis. less ice, tanpa gula"></div>
            <div class="col-md-4"><label class="form-label small d-block">Jumlah</label>
                <div class="qty"><button type="button" data-q="-1">−</button><span id="mProductQty">1</span><button type="button" data-q="1">+</button></div></div>
        </div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary btn-lg w-100" type="button" id="mProductAdd">Tambah ke pesanan</button></div>
</div></div></div>

{{-- Modal: diskon --}}
<div class="modal fade" id="mDiscount" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="mDiscountTitle">Diskon</h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
    <div class="modal-body">
        <div class="alert alert-warning small"><i class="bi bi-shield-lock me-1"></i>Semua diskon wajib disetujui manager.</div>
        <div class="btn-group w-100 mb-3"><input type="radio" class="btn-check" name="dtype" id="dtPercent" value="percent" checked><label class="btn btn-outline-dark" for="dtPercent">Persen (%)</label>
            <input type="radio" class="btn-check" name="dtype" id="dtAmount" value="amount"><label class="btn btn-outline-dark" for="dtAmount">Nominal (Rp)</label></div>
        <input class="form-control form-control-lg" id="mDiscountValue" inputmode="decimal" placeholder="0">
    </div>
    <div class="modal-footer"><button class="btn btn-outline-danger" type="button" id="mDiscountClear">Hapus diskon</button><button class="btn btn-primary" type="button" id="mDiscountSave">Terapkan</button></div>
</div></div></div>

{{-- Modal: persetujuan manager --}}
<div class="modal fade" id="mApprove" tabindex="-1" data-bs-backdrop="static"><div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-shield-check text-amber"></i> Persetujuan manager</h5></div>
    <div class="modal-body">
        <p class="small text-secondary" id="mApproveText"></p>
        <input class="form-control mb-2" id="mApproveUser" placeholder="Username manager" autocomplete="off">
        <input class="form-control" id="mApprovePin" type="password" inputmode="numeric" placeholder="PIN" autocomplete="off">
        <div class="text-danger small mt-2" id="mApproveError"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" id="mApproveCancel">Batal</button><button class="btn btn-primary" type="button" id="mApproveOk">Setujui</button></div>
</div></div></div>

{{-- Modal: pembayaran --}}
<div class="modal fade" id="mPay" tabindex="-1" data-bs-backdrop="static"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Pembayaran <span class="text-secondary fw-normal" id="mPayOrder"></span></h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
    <div class="modal-body">
        <div class="d-flex justify-content-between align-items-end mb-3">
            <div><div class="small text-secondary">Total tagihan</div><div class="display-6 fw-bold" id="mPayDue"></div></div>
            <div class="text-end"><div class="small text-secondary">Kembalian</div><div class="fs-3 fw-bold text-success" id="mPayChange">Rp 0</div></div>
        </div>
        <div id="mPayRows" class="d-grid gap-2"></div>
        <button class="btn btn-light mt-2" type="button" id="mPayAddRow"><i class="bi bi-plus-lg"></i> Tambah metode (split payment)</button>
        <div class="text-danger mt-2" id="mPayError"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary btn-lg w-100" type="button" id="mPayConfirm">Konfirmasi pembayaran</button></div>
</div></div></div>

{{-- Modal: pesanan aktif --}}
<div class="modal fade" id="mOrders" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Pesanan aktif</h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
    <div class="modal-body p-0"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>No</th><th>Status</th><th>Dapur</th><th>Jenis</th><th>Pelanggan</th><th class="text-end">Total</th><th class="text-end">Sisa</th><th class="text-end">Aksi</th></tr></thead>
        <tbody id="mOrdersBody"></tbody></table></div></div>
</div></div></div>

{{-- Modal: split bill --}}
<div class="modal fade" id="mSplit" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Split bill <span class="text-secondary fw-normal" id="mSplitOrder"></span></h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
    <div class="modal-body"><p class="small text-secondary">Pilih jumlah item yang dipindah ke tagihan baru.</p><div id="mSplitItems"></div></div>
    <div class="modal-footer"><button class="btn btn-primary" type="button" id="mSplitOk">Pisahkan tagihan</button></div>
</div></div></div>

{{-- Modal: void --}}
<div class="modal fade" id="mVoid" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title text-danger">Batalkan pesanan <span class="fw-normal" id="mVoidOrder"></span></h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
    <div class="modal-body">
        <label class="form-label">Alasan</label><input class="form-control mb-3" id="mVoidReason" maxlength="255" placeholder="mis. salah input">
        <div class="form-check"><input class="form-check-input" type="radio" name="restock" id="rsAuto" value="auto" checked><label class="form-check-label" for="rsAuto">Otomatis sesuai status dapur (disarankan)</label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="restock" id="rsYes" value="1"><label class="form-check-label" for="rsYes">Semua bahan dikembalikan ke stok</label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="restock" id="rsNo" value="0"><label class="form-check-label" for="rsNo">Semua bahan terbuang — dicatat sebagai waste</label></div>
    </div>
    <div class="modal-footer"><button class="btn btn-danger" type="button" id="mVoidOk">Batalkan pesanan</button></div>
</div></div></div>

{{-- Modal: pelanggan --}}
<div class="modal fade" id="mCustomer" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Pelanggan</h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
    <div class="modal-body">
        <label class="form-label small">Nama panggilan (tanpa menyimpan data pelanggan)</label>
        <input class="form-control mb-3" id="mCustName" maxlength="100" placeholder="mis. Budi">
        <label class="form-label small">Atau pilih pelanggan terdaftar</label>
        <input class="form-control mb-2" id="mCustSearch" placeholder="Cari nama atau telepon">
        <div class="list-group mb-3" id="mCustList"></div>
        <details><summary class="small">Daftarkan pelanggan baru</summary>
            <div class="row g-2 mt-1"><div class="col-6"><input class="form-control" id="mCustNewName" placeholder="Nama"></div>
                <div class="col-6"><input class="form-control" id="mCustNewPhone" placeholder="Telepon"></div>
                <div class="col-12"><button class="btn btn-dark btn-sm" type="button" id="mCustCreate">Simpan pelanggan</button></div></div>
        </details>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" id="mCustClear">Kosongkan</button><button class="btn btn-primary" type="button" id="mCustOk">Gunakan</button></div>
</div></div></div>

{{-- Modal: hasil / galat --}}
<div class="modal fade" id="mResult" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-body text-center p-4" id="mResultBody"></div>
    <div class="modal-footer justify-content-center" id="mResultFoot"></div>
</div></div></div>

<div class="srp-toasts" id="posToasts"></div>
<script>window.POS_BOOT = @json($boot);</script>
<script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('js/pos.js') }}"></script>
</body>
</html>
