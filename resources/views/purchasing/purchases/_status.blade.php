@php($cls = ['draft' => 'secondary', 'ordered' => 'warning', 'partially_received' => 'warning', 'received' => 'success', 'cancelled' => 'danger'][$purchase->status] ?? 'secondary')
<span class="badge badge-soft-{{ $cls }}">{{ $purchase->statusLabel() }}</span>
@if ($purchase->status !== 'cancelled' && $purchase->status !== 'draft' && $purchase->status !== 'ordered')
    @php($pcls = ['unpaid' => 'danger', 'partial' => 'warning', 'paid' => 'success'][$purchase->payment_status])
    <span class="badge badge-soft-{{ $pcls }}">{{ \App\Models\Purchase::PAYMENT_STATUSES[$purchase->payment_status] }}</span>
@endif
