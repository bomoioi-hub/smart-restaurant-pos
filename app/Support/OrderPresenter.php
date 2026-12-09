<?php

namespace App\Support;

use App\Models\Order;

/** Bentuk JSON pesanan untuk layar kasir. */
final class OrderPresenter
{
    public static function toArray(Order $order): array
    {
        $order->loadMissing('items.modifiers', 'payments.method', 'table');

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'order_type' => $order->order_type,
            'dining_table_id' => $order->dining_table_id,
            'table' => $order->table?->number,
            'customer_id' => $order->customer_id,
            'customer_name' => $order->customer_name,
            'notes' => $order->notes,
            'discount' => ['type' => $order->discount_type, 'value' => $order->discount_value],
            'items' => $order->items->map(fn ($i) => [
                'id' => $i->id, 'product_id' => $i->product_id, 'product_variant_id' => $i->product_variant_id,
                'name' => $i->displayName(), 'quantity' => $i->quantity, 'unit_price' => $i->unit_price,
                'modifiers_price' => $i->modifiers_price, 'modifier_ids' => $i->modifiers->pluck('product_modifier_id')->filter()->values(),
                'modifiers' => $i->modifiers->pluck('name'), 'notes' => $i->notes,
                'discount' => ['type' => $i->discount_type, 'value' => $i->discount_value],
                'discount_amount' => $i->discount_amount, 'line_total' => $i->line_total,
            ])->values(),
            'totals' => [
                'subtotal' => $order->subtotal, 'item_discount_total' => $order->item_discount_total,
                'discount_amount' => $order->discount_amount, 'service_charge_amount' => $order->service_charge_amount,
                'tax_amount' => $order->tax_amount, 'rounding_amount' => $order->rounding_amount,
                'grand_total' => $order->grand_total, 'paid_total' => $order->paid_total,
                'change_total' => $order->change_total, 'balance_due' => $order->balanceDue(),
            ],
            'payments' => $order->payments->map(fn ($p) => [
                'method' => $p->method->name, 'type' => $p->type, 'amount' => $p->amount,
                'tendered' => $p->tendered_amount, 'change' => $p->change_amount, 'reference_no' => $p->reference_no,
            ])->values(),
            'created_at' => $order->created_at?->format('H:i'),
            'receipt_url' => route('orders.receipt', $order),
        ];
    }
}
