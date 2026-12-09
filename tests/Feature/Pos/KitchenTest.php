<?php

namespace Tests\Feature\Pos;

use App\Models\IngredientMovement;
use App\Models\KitchenOrder;
use App\Support\PermissionCatalog;

class KitchenTest extends PosTestCase
{
    private function submit(array $override = []): array
    {
        return $this->actingAs($this->cashier)->postJson('/pos/orders', $this->orderPayload($override))->assertCreated()->json('order');
    }

    public function test_submitted_order_appears_on_kitchen_board_but_held_does_not(): void
    {
        $this->submit(['action' => 'hold']);
        $order = $this->submit(['items' => [['product_id' => $this->latte->id, 'quantity' => 2, 'notes' => 'less ice', 'modifier_ids' => [$this->shot->id]]]]);
        $chef = $this->userWithRole(PermissionCatalog::KITCHEN);

        $board = $this->actingAs($chef)->getJson('/kitchen/board')->assertOk();
        $board->assertJsonCount(1, 'tickets')
            ->assertJsonPath('tickets.0.order_number', $order['order_number'])
            ->assertJsonPath('tickets.0.status', 'pending')
            ->assertJsonPath('tickets.0.items.0.quantity', 2)
            ->assertJsonPath('tickets.0.items.0.notes', 'less ice')
            ->assertJsonPath('tickets.0.items.0.modifiers', 'Extra shot');
        $this->assertSame($order['order_number'].'-K1', $board->json('tickets.0.ticket_number'));
    }

    public function test_status_moves_forward_only_with_timestamps_and_duration(): void
    {
        // Bekukan jam (dibulatkan ke detik) agar travel() tidak terpengaruh waktu nyata
        // yang berjalan di antara permintaan; tanpa ini durasi kadang terbaca 481 detik.
        $this->freezeSecond();
        $this->submit();
        $ticket = KitchenOrder::firstOrFail();
        $chef = $this->userWithRole(PermissionCatalog::KITCHEN);

        $this->actingAs($chef)->postJson("/kitchen/tickets/{$ticket->id}/advance", ['status' => 'ready'])->assertStatus(422);
        $this->travel(3)->minutes();
        $this->actingAs($chef)->postJson("/kitchen/tickets/{$ticket->id}/advance", ['status' => 'cooking'])->assertOk()->assertJsonPath('status', 'cooking');
        $this->travel(5)->minutes();
        $this->actingAs($chef)->postJson("/kitchen/tickets/{$ticket->id}/advance")->assertOk()->assertJsonPath('status', 'ready');
        $this->actingAs($chef)->postJson("/kitchen/tickets/{$ticket->id}/advance")->assertOk()->assertJsonPath('status', 'served');
        $this->actingAs($chef)->postJson("/kitchen/tickets/{$ticket->id}/advance")->assertStatus(422);

        $ticket->refresh();
        $this->assertNotNull($ticket->cooking_at);
        $this->assertNotNull($ticket->served_at);
        $this->assertSame(480, $ticket->prepSeconds(), 'Durasi = diterima → siap (8 menit)');
        $this->assertSame($chef->id, $ticket->updated_by);
    }

    public function test_cashier_sees_kitchen_status_on_open_orders(): void
    {
        $this->submit();
        $ticket = KitchenOrder::firstOrFail();
        $this->actingAs($this->cashier)->getJson('/pos/orders/open')->assertJsonPath('orders.0.kitchen_status', 'pending');

        $chef = $this->userWithRole(PermissionCatalog::KITCHEN);
        $this->actingAs($chef)->postJson("/kitchen/tickets/{$ticket->id}/advance");
        $this->actingAs($chef)->postJson("/kitchen/tickets/{$ticket->id}/advance");

        $this->actingAs($this->cashier)->getJson('/pos/orders/open')
            ->assertJsonPath('orders.0.kitchen_status', 'ready')->assertJsonPath('orders.0.kitchen_label', 'Siap');
    }

    public function test_added_items_create_a_second_ticket(): void
    {
        $order = $this->submit(['order_type' => 'dine_in', 'dining_table_id' => $this->table->id]);
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/items", ['items' => [['product_id' => $this->latte->id, 'quantity' => 1]]])->assertOk();

        $tickets = KitchenOrder::orderBy('sequence')->get();
        $this->assertSame([1, 2], $tickets->pluck('sequence')->all());
        $this->assertSame(1, $tickets[1]->items->first()->quantity);
    }

    public function test_auto_void_returns_uncooked_items_and_wastes_cooked_ones(): void
    {
        $order = $this->submit(['order_type' => 'dine_in', 'dining_table_id' => $this->table->id]);
        // Ticket pertama mulai dimasak; item tambahan belum.
        $this->actingAs($this->userWithRole(PermissionCatalog::KITCHEN))->postJson('/kitchen/tickets/'.KitchenOrder::first()->id.'/advance');
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/items", ['items' => [['product_id' => $this->latte->id, 'quantity' => 1]]]);
        $this->assertSame('946.0000', $this->stockOf($this->beans));

        $auth = $this->approval('void');
        $this->actingAs($this->cashier)->postJson("/pos/orders/{$order['id']}/void", [
            'reason' => 'Tamu batal', 'restock' => null, 'authorization' => ['id' => $auth['id'], 'token' => $auth['token']],
        ])->assertOk();

        // 2 latte sudah dimasak → waste (stok tetap berkurang 36 g); 1 latte tambahan kembali (+18 g).
        $this->assertSame('964.0000', $this->stockOf($this->beans));
        $this->assertSame(2, IngredientMovement::where('type', 'waste')->count(), 'Kopi + susu untuk item yang sudah dimasak');
        $this->assertSame([KitchenOrder::CANCELLED], KitchenOrder::pluck('status')->unique()->values()->all());
        $this->actingAs($this->userWithRole(PermissionCatalog::KITCHEN))->getJson('/kitchen/board')->assertJsonCount(0, 'tickets');
    }

    public function test_kitchen_ticket_print_and_permissions(): void
    {
        $order = $this->submit(['order_type' => 'dine_in', 'dining_table_id' => $this->table->id]);
        $ticket = KitchenOrder::firstOrFail();
        $chef = $this->userWithRole(PermissionCatalog::KITCHEN);

        $this->actingAs($chef)->get("/kitchen/tickets/{$ticket->id}/print")->assertOk()
            ->assertSee('KITCHEN ORDER TICKET')->assertSee($order['order_number'])->assertSee('MEJA A1');
        $this->actingAs($chef)->get('/kitchen')->assertOk();
        $this->actingAs($this->cashier)->get('/kitchen')->assertForbidden();
        $this->actingAs($this->cashier)->postJson("/kitchen/tickets/{$ticket->id}/advance")->assertForbidden();
        $this->actingAs($chef)->get('/pos')->assertForbidden();
    }
}
