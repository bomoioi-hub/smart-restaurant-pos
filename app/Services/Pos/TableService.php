<?php

namespace App\Services\Pos;

use App\Exceptions\PosException;
use App\Models\DiningTable;
use App\Models\KitchenOrder;
use App\Models\Order;
use App\Models\TableSession;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Status meja mengikuti sesi pemakaian (table_sessions):
 *  - pesanan dine-in dikirim  → sesi dibuka, meja "terisi";
 *  - pesanan lunas            → sesi ditutup, meja "dibersihkan" (lalu ditandai tersedia oleh staf);
 *  - void / pindah meja       → sesi ditutup, meja langsung "tersedia".
 * Meja yang masih memiliki sesi aktif tidak dapat diubah statusnya secara manual.
 */
class TableService
{
    /** Status yang boleh diatur manual (bukan oleh pesanan). */
    public const MANUAL = [DiningTable::AVAILABLE, DiningTable::RESERVED, DiningTable::CLEANING];

    public function __construct(private readonly AuditLogger $audit) {}

    public function occupy(Order $order, int $tableId): void
    {
        $exists = TableSession::query()->where('order_id', $order->id)->where('dining_table_id', $tableId)->whereNull('ended_at')->exists();
        if (! $exists) {
            TableSession::create(['dining_table_id' => $tableId, 'order_id' => $order->id, 'started_at' => now()]);
        }
        DiningTable::query()->whereKey($tableId)->update(['status' => DiningTable::OCCUPIED]);
    }

    public function release(Order $order, string $reason): void
    {
        $sessions = TableSession::query()->where('order_id', $order->id)->whereNull('ended_at')->get();
        foreach ($sessions as $session) {
            $session->update(['ended_at' => now(), 'end_reason' => $reason]);
            $this->refreshStatus($session->dining_table_id, $reason === 'paid' ? DiningTable::CLEANING : DiningTable::AVAILABLE);
        }
    }

    public function move(Order $order, int $toTableId, User $by): Order
    {
        return DB::transaction(function () use ($order, $toTableId, $by) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, [Order::HELD, Order::OPEN], true) || $order->order_type !== 'dine_in') {
                throw new PosException('Hanya pesanan dine-in yang belum dibayar yang dapat dipindah meja.');
            }
            $target = DiningTable::query()->whereKey($toTableId)->where('is_active', true)->lockForUpdate()->first()
                ?? throw new PosException('Meja tujuan tidak tersedia.');
            if ($target->id === $order->dining_table_id) {
                throw new PosException('Meja tujuan sama dengan meja saat ini.');
            }
            if (! in_array($target->status, [DiningTable::AVAILABLE, DiningTable::RESERVED], true)) {
                throw new PosException("Meja {$target->number} sedang ".mb_strtolower(DiningTable::STATUSES[$target->status]).'.');
            }

            $from = $order->dining_table_id;
            TableSession::query()->where('order_id', $order->id)->where('dining_table_id', $from)->whereNull('ended_at')
                ->update(['ended_at' => now(), 'end_reason' => 'moved']);
            if ($from) {
                $this->refreshStatus($from, DiningTable::AVAILABLE);
            }
            $order->update(['dining_table_id' => $target->id]);
            if ($order->status === Order::OPEN) {
                $this->occupy($order, $target->id);
            }
            $this->audit->log('table.moved', $order, ['table_id' => $from], ['table_id' => $target->id],
                "Pindah meja {$order->order_number} ke {$target->number}", $by->id);

            return $order;
        });
    }

    /**
     * Gabung meja: seluruh item pesanan sumber dipindah ke pesanan tujuan, meja
     * sumber tetap terisi dan tercatat pada pesanan tujuan. Pesanan sumber berstatus "digabung".
     */
    public function merge(Order $source, Order $target, User $by, OrderService $orders): Order
    {
        return DB::transaction(function () use ($source, $target, $by, $orders) {
            [$a, $b] = $source->id < $target->id ? [$source->id, $target->id] : [$target->id, $source->id];
            $locked = Order::query()->whereIn('id', [$a, $b])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $locked[$source->id] ?? throw new PosException('Pesanan sumber tidak ditemukan.');
            $target = $locked[$target->id] ?? throw new PosException('Pesanan tujuan tidak ditemukan.');

            if ($source->id === $target->id) {
                throw new PosException('Pilih dua pesanan yang berbeda.');
            }
            foreach ([$source, $target] as $o) {
                if ($o->status !== Order::OPEN || $o->paid_total > 0 || $o->order_type !== 'dine_in') {
                    throw new PosException("Pesanan {$o->order_number} harus dine-in, sudah dikirim ke dapur, dan belum dibayar.");
                }
                if ($o->discount_type) {
                    throw new PosException("Hapus diskon transaksi pada {$o->order_number} sebelum menggabung meja.");
                }
            }

            $source->items()->update(['order_id' => $target->id]);
            KitchenOrder::query()->where('order_id', $source->id)->update(['order_id' => $target->id]);
            TableSession::query()->where('order_id', $source->id)->whereNull('ended_at')->update(['order_id' => $target->id]);
            $source->update(['status' => Order::MERGED, 'merged_into_order_id' => $target->id]);
            $orders->recalculate($source);
            $orders->recalculate($target);

            $this->audit->log('table.merged', $target, ['from_order' => $source->order_number], ['into_order' => $target->order_number],
                "Gabung {$source->order_number} ke {$target->order_number}", $by->id);

            return $target->fresh(['items']);
        });
    }

    public function setStatus(DiningTable $table, string $status, User $by): DiningTable
    {
        if (! in_array($status, self::MANUAL, true)) {
            throw new PosException('Status meja ini diatur otomatis oleh pesanan.');
        }

        return DB::transaction(function () use ($table, $status, $by) {
            $table = DiningTable::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();
            if ($table->activeSessions()->exists()) {
                throw new PosException("Meja {$table->number} masih dipakai pesanan yang belum lunas.");
            }
            $old = $table->status;
            $table->forceFill(['status' => $status])->saveQuietly();
            $this->audit->log('table.status', $table, ['status' => $old], ['status' => $status], "Meja {$table->number}", $by->id);

            return $table;
        });
    }

    private function refreshStatus(int $tableId, string $whenFree): void
    {
        $busy = TableSession::query()->where('dining_table_id', $tableId)->whereNull('ended_at')->exists();
        DiningTable::query()->whereKey($tableId)->update(['status' => $busy ? DiningTable::OCCUPIED : $whenFree]);
    }
}
