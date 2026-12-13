<?php

use App\Infrastructure\Jobs\DetectAttendanceAlertsJob;
use App\Infrastructure\Jobs\ExpireIdCodesJob;
use App\Infrastructure\Jobs\ProcessOutboxJob;
use App\Infrastructure\Jobs\RemindPendingLeaveRequestsJob;
use App\Intelligence\Jobs\RunGrowthOptimizationJob;
use App\Intelligence\Jobs\RunHealthMonitorJob;
use App\Intelligence\Jobs\RunPerformanceAnalysisJob;
use App\Intelligence\Jobs\RunSchemaGuardianJob;
use App\Optimization\Jobs\CaptureBaselineSnapshotJob;
use App\Optimization\Jobs\RunSelfHealingCycleJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

if (config('intelligence.enabled', true) && config('sis.scheduler.intelligence_enabled', true)) {
    Schedule::job(new RunHealthMonitorJob)->everyMinute()->name('intelligence:health');
    Schedule::job(new RunPerformanceAnalysisJob)->everyFiveMinutes()->name('intelligence:performance');
    Schedule::job(new RunGrowthOptimizationJob)->hourly()->name('intelligence:growth');
    Schedule::job(new RunSchemaGuardianJob)->daily()->name('intelligence:schema');
    Schedule::job(new ProcessOutboxJob)->everyMinute()->name('architecture:outbox');
    Schedule::job(new DetectAttendanceAlertsJob)->hourly()->name('attendance:alerts')->withoutOverlapping();
    Schedule::job(new RemindPendingLeaveRequestsJob)->dailyAt('07:00')->name('leave:reminders')->withoutOverlapping();
    Schedule::job(new ExpireIdCodesJob)->dailyAt('00:30')->name('idcodes:expire')->withoutOverlapping();
    Schedule::command('queue:work database --stop-when-empty --max-time=55')
        ->everyMinute()
        ->name('intelligence:queue-worker')
        ->withoutOverlapping();
}

if (config('optimization.enabled', true) && config('sis.scheduler.optimization_enabled', true)) {
    Schedule::job(new RunSelfHealingCycleJob)->everyFiveMinutes()->name('optimization:self-healing');
    Schedule::job(new CaptureBaselineSnapshotJob)->weekly()->name('optimization:baseline');
}
