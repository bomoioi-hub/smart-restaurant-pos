<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    public const DRAFT = 'draft';

    public const ORDERED = 'ordered';

    public const PARTIAL = 'partially_received';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [
        self::DRAFT => 'Draft', self::ORDERED => 'Dipesan', self::PARTIAL => 'Diterima sebagian',
        self::RECEIVED => 'Diterima lengkap', self::CANCELLED => 'Dibatalkan',
    ];

    public const PAYMENT_STATUSES = ['unpaid' => 'Belum dibayar', 'partial' => 'Dibayar sebagian', 'paid' => 'Lunas'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'order_date' => 'date', 'expected_date' => 'date', 'invoice_date' => 'date', 'due_date' => 'date',
            'total_amount' => 'integer', 'returned_amount' => 'integer', 'paid_amount' => 'integer',
            'ordered_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class)->latest('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class)->latest('id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class)->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** Utang ke supplier = nilai barang yang sudah diterima − retur − pembayaran. */
    public function receivedValue(): int
    {
        return (int) $this->items->sum(fn (PurchaseItem $i) => $i->receivedValue());
    }

    public function amountDue(): int
    {
        return max(0, $this->receivedValue() - $this->returned_amount - $this->paid_amount);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
