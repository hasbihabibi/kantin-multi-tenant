<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:production-check')]
#[Description('Periksa kesiapan konfigurasi aplikasi sebelum deploy produksi')]
class ProductionReadinessCheck extends Command
{
    public function handle(): int
    {
        $checks = [
            'APP_ENV=production' => config('app.env') === 'production',
            'APP_DEBUG=false' => config('app.debug') === false,
            'APP_KEY terisi' => ! empty(config('app.key')),
            'QRIS_WEBHOOK_SECRET terisi' => ! empty(config('services.qris.webhook_secret')),
            'QUEUE_CONNECTION bukan sync' => config('queue.default') !== 'sync',
            'SESSION_ENCRYPT=true' => (bool) config('session.encrypt') === true,
        ];

        $passed = true;
        foreach ($checks as $label => $ok) {
            if ($ok) {
                $this->components->twoColumnDetail($label, '<fg=green;options=bold>PASS</>');
            } else {
                $passed = false;
                $this->components->twoColumnDetail($label, '<fg=red;options=bold>FAIL</>');
            }
        }

        if (! $passed) {
            $this->components->warn('Beberapa konfigurasi belum siap produksi.');

            return self::FAILURE;
        }

        $this->components->info('Semua pemeriksaan kesiapan produksi lolos.');

        return self::SUCCESS;
    }
}
