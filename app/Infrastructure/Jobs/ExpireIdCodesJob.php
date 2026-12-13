<?php

namespace App\Infrastructure\Jobs;

use App\Application\IdCodes\Commands\ExpireIdCodesCommand;
use App\Application\IdCodes\Commands\ExpireIdCodesHandler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Daily: ends the «الأرقام التعريفية» whose time is over (validity date, holder left, duty ended, promotion). Running
 * it twice a day ends nothing twice (the idempotency key is the day).
 */
final class ExpireIdCodesJob implements ShouldQueue
{
    use Queueable;

    public function handle(ExpireIdCodesHandler $handler): void
    {
        $today = (new \DateTimeImmutable)->format('Y-m-d');
        $result = $handler->handle(new ExpireIdCodesCommand(null, $today, 'idcodes-expire-'.$today));
        Log::info('idcodes.expired', ['ended' => $result->count, 'date' => $today]);
    }
}
