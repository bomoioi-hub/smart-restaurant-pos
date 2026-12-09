{{-- Isi satu insight: lokal selalu ada, interpretasi cloud bila tersedia. --}}
<div class="row g-3">
    <div class="{{ $insight->cloud_text ? 'col-xl-6' : 'col-12' }}"><div class="card h-100">
        <div class="card-header d-flex align-items-center gap-2"><i class="bi bi-cpu"></i> Insight lokal <span class="badge badge-soft-success">berbasis aturan, tanpa internet</span></div>
        <div class="card-body">@foreach (preg_split("/\n\n+/", $insight->local_text) as $para)<p>{{ $para }}</p>@endforeach</div>
    </div></div>
    @if ($insight->cloud_text)
    <div class="col-xl-6"><div class="card h-100 border-primary-subtle">
        <div class="card-header d-flex align-items-center gap-2"><i class="bi bi-cloud"></i> Interpretasi AI (cloud) <span class="badge badge-soft-warning">bisa keliru</span>
            <span class="ms-auto small text-secondary">{{ $insight->model }}</span></div>
        <div class="card-body">
            @if (! empty($insight->unverified_numbers))
                <div class="alert alert-warning small"><strong>Periksa angka ini:</strong> {{ implode(' · ', $insight->unverified_numbers) }}. Angka tersebut tidak dapat dicocokkan otomatis dengan data yang dikirim, jadi mungkin hasil hitungan atau karangan AI. Angka resmi ada di laporan.</div>
            @endif
            @foreach (preg_split("/\n\n+/", $insight->cloud_text) as $para)<p>{{ $para }}</p>@endforeach
            <p class="small text-secondary mb-0">Teks ini dibuat oleh model bahasa dari ringkasan angka agregat (tanpa data pelanggan). Gunakan sebagai bahan pertimbangan, bukan keputusan.</p>
        </div>
    </div></div>
    @endif
</div>
