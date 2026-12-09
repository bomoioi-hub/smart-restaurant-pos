<?php

namespace Tests\Unit;

use App\Exceptions\PosException;
use App\Services\Pos\OrderCalculator;
use PHPUnit\Framework\TestCase;

class OrderCalculatorTest extends TestCase
{
    private function calc(array $lines, array $order = []): array
    {
        return (new OrderCalculator)->calculate($lines, $order + [
            'discount_type' => null, 'discount_value' => null, 'service_charge_rate' => '0',
            'service_charge_taxable' => true, 'tax_rate' => '0', 'rounding' => 0,
        ]);
    }

    private function line(int $price, int $qty, int $mods = 0, ?string $dt = null, ?string $dv = null): array
    {
        return ['unit_price' => $price, 'modifiers_price' => $mods, 'quantity' => $qty, 'discount_type' => $dt, 'discount_value' => $dv];
    }

    public function test_master_prompt_formula_total_equals_subtotal_minus_discount_plus_tax_plus_service(): void
    {
        $r = $this->calc([$this->line(28000, 2), $this->line(25000, 1, 5000)], [
            'discount_type' => 'amount', 'discount_value' => '6000', 'service_charge_rate' => '5', 'tax_rate' => '10',
        ]);

        // subtotal 56.000 + 30.000 = 86.000; diskon 6.000 → 80.000
        // service 5% = 4.000; pajak 10% × (80.000 + 4.000) = 8.400; total 92.400
        $this->assertSame(86000, $r['subtotal']);
        $this->assertSame(4000, $r['service_charge_amount']);
        $this->assertSame(8400, $r['tax_amount']);
        $this->assertSame(92400, $r['grand_total']);
        $this->assertSame($r['subtotal'] - $r['discount_amount'] + $r['tax_amount'] + $r['service_charge_amount'], $r['grand_total']);
    }

    public function test_service_charge_can_be_excluded_from_tax_base(): void
    {
        $r = $this->calc([$this->line(100000, 1)], ['service_charge_rate' => '5', 'tax_rate' => '10', 'service_charge_taxable' => false]);

        $this->assertSame(10000, $r['tax_amount']);
        $this->assertSame(115000, $r['grand_total']);
    }

    public function test_percent_discounts_round_half_up_to_whole_rupiah(): void
    {
        // 12,5% × 33.333 = 4.166,625 → 4.167
        $r = $this->calc([$this->line(33333, 1, 0, 'percent', '12.5')]);
        $this->assertSame(4167, $r['item_discount_total']);
        $this->assertSame(29166, $r['subtotal']);

        // pajak 10% × 29.165 = 2.916,5 → 2.917 (half-up)
        $r = $this->calc([$this->line(29165, 1)], ['tax_rate' => '10']);
        $this->assertSame(2917, $r['tax_amount']);
    }

    public function test_cash_rounding_records_difference_separately(): void
    {
        $r = $this->calc([$this->line(10049, 1)], ['rounding' => 100]);
        $this->assertSame(10000, $r['grand_total']);
        $this->assertSame(-49, $r['rounding_amount']);

        $r = $this->calc([$this->line(10050, 1)], ['rounding' => 100]);
        $this->assertSame(10100, $r['grand_total']);
        $this->assertSame(50, $r['rounding_amount']);
    }

    public function test_item_discount_applies_before_order_discount(): void
    {
        $r = $this->calc([$this->line(20000, 2, 0, 'amount', '5000'), $this->line(10000, 1)], ['discount_type' => 'percent', 'discount_value' => '10']);

        $this->assertSame(5000, $r['item_discount_total']);
        $this->assertSame(45000, $r['subtotal']);
        $this->assertSame(4500, $r['discount_amount']);
        $this->assertSame(40500, $r['grand_total']);
        $this->assertSame(35000, $r['lines'][0]['line_total']);
    }

    public function test_invalid_discounts_are_rejected(): void
    {
        foreach ([['percent', '100.01'], ['amount', '20001'], ['percent', '-1'], ['bonus', '1']] as [$t, $v]) {
            try {
                $this->calc([$this->line(20000, 1, 0, $t, $v)]);
                $this->fail("{$t} {$v} seharusnya ditolak");
            } catch (PosException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(PosException::class);
        $this->calc([$this->line(1000, 0)]);
    }

    public function test_hundred_percent_discount_yields_zero_without_tax(): void
    {
        $r = $this->calc([$this->line(15000, 1)], ['discount_type' => 'percent', 'discount_value' => '100', 'tax_rate' => '10', 'rounding' => 500]);
        $this->assertSame(0, $r['grand_total']);
        $this->assertSame(0, $r['rounding_amount']);
    }
}
