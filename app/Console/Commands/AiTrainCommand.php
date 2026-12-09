<?php

namespace App\Console\Commands;

use App\Exceptions\AiEngineException;
use App\Services\Ai\ForecastService;
use Illuminate\Console\Command;

/**
 * Melatih ulang prakiraan dari terminal: `php artisan ai:train`.
 * Tidak dijadwalkan otomatis; pemilik dapat menjadwalkannya sendiri bila mau.
 */
class AiTrainCommand extends Command
{
    protected $signature = 'ai:train';

    protected $description = 'Latih ulang prakiraan penjualan dan kebutuhan stok memakai layanan AI lokal';

    public function handle(ForecastService $forecasts): int
    {
        try {
            $result = $forecasts->train();
        } catch (AiEngineException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Selesai: {$result['models']} target diperbarui (run {$result['run_id']}).");
        foreach ($result['statuses'] as $status => $n) {
            $this->line("  {$status}: {$n}");
        }

        return self::SUCCESS;
    }
}
