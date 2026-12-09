<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Order extends Model
{
    public const HELD = 'held';

    public const OPEN = 'open';

    public const PAID = 'paid';

    public const VOID = 'void';

    public const REFUNDED = 'refunded';

    public const PARTIALLY_REFUNDED = 'partially_refunded';

    public const MERGED = 'merged';

    public const STATUSES = [
        self::HELD => 'Ditahan', self::OPEN => 'Belum dibayar', self::PAID => 'Lunas',
        self::VOID => 'Dibatalkan', self::REFUNDED => 'Direfund', self::PARTIALLY_REFUNDED => 'Refund sebagian', self::MERGED => 'Digabung',
    ];

    /** Status pesanan yang sudah menjadi pendapatan (lunas, termasuk yang kemudian direfund). */
    public const REVENUE_STATUSES = [self::PAID, self::REFUNDED, self::PARTIALLY_REFUNDED];

    public const TYPES = ['dine_in' => 'Dine-in', 'takeaway' => 'Takeaway', 'delivery' => 'Delivery'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        $ints = array_fill_keys([
            'item_discount_total', 'subtotal', 'discount_amount', 'service_charge_amount', 'tax_amount',
            'rounding_amount', 'grand_total', 'paid_total', 'change_total', 'refunded_total',
        ], 'integer');

        return $ints + [
            'discount_value' => 'decimal:2', 'service_charge_rate' => 'decimal:2', 'tax_rate' => 'decimal:2',
            'service_charge_taxable' => 'boolean', 'submitted_at' => 'datetime', 'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Transaksi yang sudah dibayar tidak boleh dihapus permanen.
        static::deleting(function (Order $order) {
            if ($order->paid_total > 0 || in_array($order->status, [self::PAID, self::REFUNDED, self::PARTIALLY_REFUNDED], true)) {
                throw new LogicException('Pesanan yang sudah dibayar tidak boleh dihapus.');
            }
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id')->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'cashier_shift_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'parent_order_id');
    }

    public function discountAuthorization(): BelongsTo
    {
        return $this->belongsTo(Authorization::class, 'discount_authorization_id');
    }

    public function voidAuthorization(): BelongsTo
    {
        return $this->belongsTo(Authorization::class, 'void_authorization_id');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by')->withTrashed();
    }

    public function kitchenOrders(): HasMany
    {
        return $this->hasMany(KitchenOrder::class)->orderBy('sequence');
    }

    public function tableSessions(): HasMany
    {
        return $this->hasMany(TableSession::class);
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'merged_into_order_id');
    }

    public function balanceDue(): int
    {
        return max(0, $this->grand_total - $this->paid_total);
    }

    public function isEditable(): bool
    {
        return $this->status === self::HELD;
    }

    public function isPayable(): bool
    {
        return $this->status === self::OPEN;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
