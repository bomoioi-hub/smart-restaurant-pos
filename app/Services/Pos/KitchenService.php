<?php

namespace App\Services\Pos;

use App\Exceptions\PosException;
use App\Models\KitchenOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tiket dapur. Tiket terbit saat pesanan dikirim ke dapur dan setiap kali item
 * ditambahkan ke open bill. Status hanya bergerak maju:
 * pending → cooking → ready → served (atau cancelled bila pesanan di-void).
 */
class KitchenService
{
    /** @param  iterable<OrderItem>  $items */
    public function createTicket(Order $order, iterable $items): KitchenOrder
    {
        $sequence = (int) KitchenOrder::query()->where('order_id', $order->id)->max('sequence') + 1;
        $ticket = KitchenOrder::create([
            'order_id' => $order->id,
            'ticket_number' => $order->order_number.'-K'.$sequence,
            'sequence' => $sequence,
            'status' => KitchenOrder::PENDING,
            'received_at' => now(),
        ]);
        foreach ($items as $item) {
            $item->loadMissing('modifiers');
            $ticket->items()->create([
                'order_item_id' => $item->id,
                'name' => $item->displayName(),
                'quantity' => $item->quantity,
                'modifiers' => $item->modifiers->pluck('name')->implode(', ') ?: null,
                'notes' => $item->notes,
            ]);
        }

        return $ticket;
    }

    public function advance(KitchenOrder $ticket, User $by, ?string $target = null): KitchenOrder
    {
        return DB::transaction(function () use ($ticket, $by, $target) {
            $ticket = KitchenOrder::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $next = KitchenOrder::NEXT[$ticket->status] ?? null;
            if ($next === null) {
                throw new PosException('Tiket ini sudah selesai atau dibatalkan.');
            }
            if ($target !== null && $target !== $next) {
                throw new PosException('Status dapur hanya dapat maju satu langkah: '.KitchenOrder::STATUSES[$next].'.');
            }
            $ticket->forceFill(['status' => $next, $next.'_at' => now(), 'updated_by' => $by->id])->save();

            return $ticket;
        });
    }

    public function cancelForOrder(Order $order): void
    {
        KitchenOrder::query()->where('order_id', $order->id)
            ->whereIn('status', [KitchenOrder::PENDING, KitchenOrder::COOKING, KitchenOrder::READY])
            ->update(['status' => KitchenOrder::CANCELLED, 'cancelled_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Item yang bahannya sudah mulai diolah (tiket berstatus cooking/ready/served).
     *
     * @return list<int>
     */
    public function cookedItemIds(Order $order): array
    {
        return DB::table('kitchen_order_items')
            ->join('kitchen_orders', 'kitchen_orders.id', '=', 'kitchen_order_items.kitchen_order_id')
            ->where('kitchen_orders.order_id', $order->id)
            ->whereIn('kitchen_orders.status', [KitchenOrder::COOKING, KitchenOrder::READY, KitchenOrder::SERVED])
            ->whereNotNull('kitchen_order_items.order_item_id')
            ->pluck('kitchen_order_items.order_item_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** Status dapur gabungan sebuah pesanan untuk ditampilkan di kasir. */
    public function orderStatus(Collection $tickets): ?string
    {
        $active = $tickets->where('status', '!=', KitchenOrder::CANCELLED);
        if ($active->isEmpty()) {
            return null;
        }
        foreach ([KitchenOrder::PENDING, KitchenOrder::COOKING, KitchenOrder::READY] as $status) {
            if ($active->contains('status', $status)) {
                return $status;
            }
        }

        return KitchenOrder::SERVED;
    }

    /** Tiket aktif untuk layar dapur, ditambah yang baru disajikan 15 menit terakhir. */
    public function board(): Collection
    {
        return KitchenOrder::query()
            ->with(['items', 'order:id,order_number,order_type,dining_table_id,customer_name,notes', 'order.table:id,number'])
            ->where(fn ($q) => $q->whereIn('status', [KitchenOrder::PENDING, KitchenOrder::COOKING, KitchenOrder::READY])
                ->orWhere(fn ($w) => $w->where('status', KitchenOrder::SERVED)->where('served_at', '>=', now()->subMinutes(15))))
            ->orderBy('received_at')
            ->get();
    }
}
