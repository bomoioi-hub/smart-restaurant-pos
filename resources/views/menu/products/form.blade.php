@extends('layouts.app')
@section('title', $product->exists ? $product->name : 'Tambah Menu')
@section('subtitle', $product->exists ? 'Kelola informasi menu, varian, topping, jadwal, dan resep.' : 'Varian, topping, dan resep dapat ditambahkan setelah menu disimpan.')
@section('content')
@include('partials.form-errors')
<div class="row g-3">
    <div class="col-xl-7">
        <div class="card">
            <div class="card-header">Informasi menu</div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data" action="{{ $product->exists ? route('menu.products.update', $product) : route('menu.products.store') }}" novalidate>
                    @csrf @if ($product->exists) @method('PUT') @endif
                    <div class="row g-3">
                        <div class="col-md-8"><label class="form-label" for="name">Nama menu</label>
                            <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $product->name) }}" required maxlength="150"></div>
                        <div class="col-md-4"><label class="form-label" for="category_id">Kategori</label>
                            <select class="form-select @error('category_id') is-invalid @enderror" id="category_id" name="category_id" required>
                                <option value="">Pilih</option>
                                @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('category_id', $product->category_id) == $c->id)>{{ $c->name }}</option>@endforeach
                            </select>
                            @if ($categories->isEmpty())<div class="form-text text-danger">Buat kategori menu terlebih dahulu.</div>@endif
                        </div>
                        <div class="col-md-4"><label class="form-label" for="sku">SKU</label>
                            <input class="form-control text-uppercase @error('sku') is-invalid @enderror" id="sku" name="sku" value="{{ old('sku', $product->sku) }}" required maxlength="50"></div>
                        <div class="col-md-4"><label class="form-label" for="barcode">Barcode <span class="small text-secondary">(opsional)</span></label>
                            <input class="form-control @error('barcode') is-invalid @enderror" id="barcode" name="barcode" value="{{ old('barcode', $product->barcode) }}" maxlength="64"></div>
                        <div class="col-md-4"><label class="form-label" for="price">Harga jual (Rp)</label>
                            <input class="form-control @error('price') is-invalid @enderror" id="price" name="price" inputmode="numeric" value="{{ old('price', $product->price) }}" required></div>
                        <div class="col-12"><label class="form-label" for="description">Deskripsi</label>
                            <textarea class="form-control" id="description" name="description" rows="2" maxlength="2000">{{ old('description', $product->description) }}</textarea></div>
                        <div class="col-md-8"><label class="form-label" for="photo">Foto <span class="small text-secondary">(JPG/PNG/WebP, maks. 2 MB)</span></label>
                            <input type="file" class="form-control @error('photo') is-invalid @enderror" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
                            @if ($product->photo_path)
                                <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="remove_photo" name="remove_photo" value="1"><label class="form-check-label" for="remove_photo">Hapus foto saat ini</label></div>
                            @endif
                        </div>
                        <div class="col-md-4 d-flex align-items-end">@if ($product->photoUrl())<img src="{{ $product->photoUrl() }}" alt="Foto {{ $product->name }}" class="rounded border" style="width:96px;height:96px;object-fit:cover">@endif</div>
                        <div class="col-12"><div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_available" name="is_available" value="1" @checked(old('is_available', $product->is_available))>
                            <label class="form-check-label" for="is_available">Tersedia untuk dijual</label></div></div>
                    </div>
                    <div class="d-flex gap-2 mt-4">
                        <button class="btn btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Simpan</button>
                        <a class="btn btn-light" href="{{ route('menu.products.index') }}">Kembali</a>
                    </div>
                </form>
                @if ($product->exists)
                    <form class="mt-3 text-end" method="POST" action="{{ route('menu.products.destroy', $product) }}" data-confirm="Hapus menu {{ $product->name }} dari daftar jual? Riwayat penjualan dan resepnya tetap tersimpan.">
                        @csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i> Hapus menu</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    @if ($product->exists)
    <div class="col-xl-5">
        <div class="card" id="recipe">
            <div class="card-header d-flex align-items-center">Resep dasar
                @can('recipes.manage')<a class="btn btn-sm btn-primary ms-auto" href="{{ route('menu.recipes.edit', ['product', $product->id]) }}"><i class="bi bi-journal-richtext"></i> {{ $product->activeRecipe ? 'Ubah resep' : 'Buat resep' }}</a>@endcan
            </div>
            <div class="card-body">
                @if ($product->activeRecipe)
                    <ul class="list-unstyled mb-3">
                        @foreach ($product->activeRecipe->items as $item)
                            <li class="d-flex justify-content-between border-bottom py-1"><span>{{ $item->ingredient->name }}</span><span class="text-secondary">{{ \App\Support\Quantity::format($item->quantity) }} {{ $item->unit->code }}@if ((float) $item->waste_percentage > 0) · waste {{ \App\Support\Quantity::format($item->waste_percentage, 2) }}%@endif</span></li>
                        @endforeach
                    </ul>
                    @php($margin = $product->price - \App\Support\Money::toRupiah($recipeCost))
                    <dl class="row srp-kv mb-0">
                        <dt class="col-6">Versi aktif</dt><dd class="col-6">v{{ $product->activeRecipe->version }}</dd>
                        <dt class="col-6">HPP per porsi</dt><dd class="col-6">{{ \App\Support\Money::format($recipeCost) }}</dd>
                        <dt class="col-6">Margin</dt><dd class="col-6 @if($margin < 0) text-danger @endif">{{ \App\Support\Money::format($margin) }}@if($product->price > 0) ({{ number_format($margin / $product->price * 100, 1, ',', '.') }}%)@endif</dd>
                    </dl>
                @else
                    <div class="alert alert-warning mb-0"><i class="bi bi-exclamation-triangle me-1"></i>Menu ini belum memiliki resep, sehingga stok bahan tidak akan berkurang saat terjual dan HPP-nya Rp 0.</div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-xl-6" id="variants">
        <div class="card h-100">
            <div class="card-header">Varian <span class="small text-secondary fw-normal">(mis. Regular, Large, Hot, Ice)</span></div>
            <div class="card-body">
                @include('partials.form-errors', ['bagName' => 'variant'])
                <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Nama</th><th class="text-end">Harga akhir</th><th>Resep</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($product->variants as $v)
                        <tr>
                            <td>{{ $v->name }} @if($v->is_default)<span class="badge badge-soft-success">Default</span>@endif @unless($v->is_active)<span class="badge badge-soft-secondary">Nonaktif</span>@endunless
                                <div class="small text-secondary">{{ $v->price_adjustment >= 0 ? '+' : '' }}{{ \App\Support\Money::format($v->price_adjustment) }}</div></td>
                            <td class="text-end">{{ \App\Support\Money::format($product->price + $v->price_adjustment) }}</td>
                            <td class="small">@if ($v->activeRecipe)Khusus v{{ $v->activeRecipe->version }} · HPP {{ \App\Support\Money::format($variantCosts[$v->id]) }}@else<span class="text-secondary">Ikut resep dasar</span>@endif</td>
                            <td class="text-end text-nowrap">
                                @can('recipes.manage')<a class="btn btn-sm btn-light" href="{{ route('menu.recipes.edit', ['variant', $v->id]) }}" title="Resep varian"><i class="bi bi-journal-richtext"></i></a>@endcan
                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="collapse" data-bs-target="#variant-{{ $v->id }}" title="Ubah"><i class="bi bi-pencil"></i></button>
                                <form class="d-inline" method="POST" action="{{ route('menu.products.variants.destroy', [$product, $v]) }}" data-confirm="Hapus varian {{ $v->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i></button></form>
                            </td>
                        </tr>
                        <tr class="collapse" id="variant-{{ $v->id }}"><td colspan="4" class="bg-light">
                            <form class="row g-2 align-items-end" method="POST" action="{{ route('menu.products.variants.update', [$product, $v]) }}">
                                @csrf @method('PUT')
                                <div class="col-5"><label class="form-label small">Nama</label><input class="form-control form-control-sm" name="name" value="{{ $v->name }}" required></div>
                                <div class="col-4"><label class="form-label small">Selisih harga</label><input class="form-control form-control-sm" name="price_adjustment" value="{{ $v->price_adjustment }}"></div>
                                <div class="col-3"><button class="btn btn-sm btn-primary w-100">Simpan</button></div>
                                <div class="col-12 d-flex gap-3 small">
                                    <div class="form-check"><input class="form-check-input" type="checkbox" name="is_default" value="1" @checked($v->is_default)><label class="form-check-label">Default</label></div>
                                    <input type="hidden" name="is_active" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($v->is_active)><label class="form-check-label">Aktif</label></div>
                                </div>
                            </form>
                        </td></tr>
                    @empty
                        <tr><td colspan="4" class="text-secondary small">Belum ada varian. Menu dijual dengan harga dasar.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
                <form class="row g-2 align-items-end border-top pt-3" method="POST" action="{{ route('menu.products.variants.store', $product) }}">
                    @csrf
                    <div class="col-md-5"><label class="form-label small" for="v_name">Varian baru</label><input class="form-control" id="v_name" name="name" placeholder="Large" required maxlength="100"></div>
                    <div class="col-md-4"><label class="form-label small" for="v_adj">Selisih harga (Rp)</label><input class="form-control" id="v_adj" name="price_adjustment" value="0" inputmode="numeric"></div>
                    <div class="col-md-3"><button class="btn btn-dark w-100" type="submit"><i class="bi bi-plus-lg"></i> Tambah</button></div>
                    <div class="col-12"><div class="form-check small"><input class="form-check-input" type="checkbox" id="v_default" name="is_default" value="1"><label class="form-check-label" for="v_default">Jadikan varian default</label></div></div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-xl-6" id="modifiers">
        <div class="card h-100">
            <div class="card-header">Topping &amp; modifier</div>
            <div class="card-body">
                @include('partials.form-errors', ['bagName' => 'modifier'])
                <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Nama</th><th class="text-end">Harga</th><th>Resep</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($product->modifiers as $m)
                        <tr>
                            <td>{{ $m->name }} <span class="badge badge-soft-secondary">{{ $modifierTypes[$m->type] }}</span> @unless($m->is_active)<span class="badge badge-soft-secondary">Nonaktif</span>@endunless</td>
                            <td class="text-end">{{ \App\Support\Money::format($m->price) }}</td>
                            <td class="small">@if ($m->activeRecipe)v{{ $m->activeRecipe->version }} · HPP {{ \App\Support\Money::format($modifierCosts[$m->id]) }}@else<span class="text-secondary">Tanpa bahan</span>@endif</td>
                            <td class="text-end text-nowrap">
                                @can('recipes.manage')<a class="btn btn-sm btn-light" href="{{ route('menu.recipes.edit', ['modifier', $m->id]) }}" title="Resep"><i class="bi bi-journal-richtext"></i></a>@endcan
                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="collapse" data-bs-target="#modifier-{{ $m->id }}" title="Ubah"><i class="bi bi-pencil"></i></button>
                                <form class="d-inline" method="POST" action="{{ route('menu.products.modifiers.destroy', [$product, $m]) }}" data-confirm="Hapus {{ $m->name }}?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i></button></form>
                            </td>
                        </tr>
                        <tr class="collapse" id="modifier-{{ $m->id }}"><td colspan="4" class="bg-light">
                            <form class="row g-2 align-items-end" method="POST" action="{{ route('menu.products.modifiers.update', [$product, $m]) }}">
                                @csrf @method('PUT')
                                <div class="col-3"><label class="form-label small">Jenis</label><select class="form-select form-select-sm" name="type">@foreach ($modifierTypes as $k => $t)<option value="{{ $k }}" @selected($m->type === $k)>{{ $t }}</option>@endforeach</select></div>
                                <div class="col-4"><label class="form-label small">Nama</label><input class="form-control form-control-sm" name="name" value="{{ $m->name }}" required></div>
                                <div class="col-3"><label class="form-label small">Harga</label><input class="form-control form-control-sm" name="price" value="{{ $m->price }}"></div>
                                <div class="col-2"><button class="btn btn-sm btn-primary w-100">Simpan</button></div>
                                <div class="col-12 small"><input type="hidden" name="is_active" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($m->is_active)><label class="form-check-label">Aktif</label></div></div>
                            </form>
                        </td></tr>
                    @empty
                        <tr><td colspan="4" class="text-secondary small">Belum ada topping atau modifier.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
                <form class="row g-2 align-items-end border-top pt-3" method="POST" action="{{ route('menu.products.modifiers.store', $product) }}">
                    @csrf
                    <div class="col-md-3"><label class="form-label small" for="m_type">Jenis</label><select class="form-select" id="m_type" name="type">@foreach ($modifierTypes as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label small" for="m_name">Nama</label><input class="form-control" id="m_name" name="name" placeholder="Extra shot" required maxlength="100"></div>
                    <div class="col-md-3"><label class="form-label small" for="m_price">Harga (Rp)</label><input class="form-control" id="m_price" name="price" value="0" inputmode="numeric"></div>
                    <div class="col-md-2"><button class="btn btn-dark w-100" type="submit"><i class="bi bi-plus-lg"></i></button></div>
                </form>
                <p class="small text-secondary mt-2 mb-0">Topping menambah bahan lewat resepnya sendiri. Modifier tanpa resep (mis. "less ice") hanya menjadi catatan dapur.</p>
            </div>
        </div>
    </div>

    <div class="col-12" id="schedules">
        <div class="card">
            <div class="card-header">Jadwal ketersediaan <span class="small text-secondary fw-normal">(kosong = tersedia sepanjang jam buka)</span></div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    @forelse ($product->schedules as $s)
                        <form method="POST" action="{{ route('menu.products.schedules.destroy', [$product, $s]) }}" class="d-inline">@csrf @method('DELETE')
                            <span class="badge badge-soft-success fs-6 fw-normal">{{ $days[$s->day_of_week] }} {{ substr($s->start_time, 0, 5) }}–{{ substr($s->end_time, 0, 5) }}
                                <button type="submit" class="btn btn-link btn-sm p-0 ms-1 text-danger" title="Hapus jadwal"><i class="bi bi-x-circle"></i></button></span>
                        </form>
                    @empty
                        <span class="text-secondary small">Tidak ada jadwal khusus.</span>
                    @endforelse
                </div>
                <form class="row g-2 align-items-end" method="POST" action="{{ route('menu.products.schedules.store', $product) }}">
                    @csrf
                    <div class="col-lg-6"><label class="form-label small d-block">Hari</label>
                        @foreach ($days as $num => $day)
                            <input type="checkbox" class="btn-check" name="days[]" value="{{ $num }}" id="day{{ $num }}" autocomplete="off">
                            <label class="btn btn-outline-secondary btn-sm mb-1" for="day{{ $num }}">{{ $day }}</label>
                        @endforeach
                    </div>
                    <div class="col-lg-2 col-4"><label class="form-label small" for="start_time">Mulai</label><input type="time" class="form-control" id="start_time" name="start_time" required></div>
                    <div class="col-lg-2 col-4"><label class="form-label small" for="end_time">Selesai</label><input type="time" class="form-control" id="end_time" name="end_time" required></div>
                    <div class="col-lg-2 col-4"><button class="btn btn-dark w-100" type="submit"><i class="bi bi-plus-lg"></i> Jadwal</button></div>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection
