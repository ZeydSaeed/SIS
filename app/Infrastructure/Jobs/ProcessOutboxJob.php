<?php

namespace App\Infrastructure\Jobs;

use App\Domain\Academic\Events\HolidayChanged;
use App\Domain\Attendance\Events\AttendanceWorkflowEvent;
use App\Domain\Enrollment\Events\EnrollmentCancelled;
use App\Domain\Enrollment\Events\EnrollmentPlacementUpdated;
use App\Domain\Enrollment\Events\StudentEnrolled;
use App\Infrastructure\Events\AttendanceWorkflowBridgeEvent;
use App\Infrastructure\Events\EnrollmentCancelledBridgeEvent;
use App\Infrastructure\Events\EnrollmentPlacementUpdatedBridgeEvent;
use App\Infrastructure\Events\HolidayChangedBridgeEvent;
use App\Infrastructure\Events\StudentEnrolledBridgeEvent;
use App\Infrastructure\Persistence\Outbox\EloquentOutboxRepository;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

/**
 * Unique (review 2026-12-11): scheduled every minute, so a slow run could overlap the next one and both would deliver
 * the same unprocessed messages. The lock is held while one is queued or running (released after at most 5 minutes).
 */
final class ProcessOutboxJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function handle(EloquentOutboxRepository $outbox): void
    {
        foreach ($outbox->fetchUnprocessed() as $message) {
            try {
                $event = $outbox->rehydrateEvent($message->event_type, $message->payload);

                if ($event === null) {
                    Log::warning('outbox.unknown_event', ['type' => $message->event_type]);
                    $outbox->markProcessed((int) $message->id);

                    continue;
                }

                if ($event instanceof StudentEnrolled) {
                    Event::dispatch(new StudentEnrolledBridgeEvent($event));
                }

                if ($event instanceof EnrollmentCancelled) {
                    Event::dispatch(new EnrollmentCancelledBridgeEvent($event));
                }

                if ($event instanceof EnrollmentPlacementUpdated) {
                    Event::dispatch(new EnrollmentPlacementUpdatedBridgeEvent($event));
                }

                if ($event instanceof HolidayChanged) {
                    Event::dispatch(new HolidayChangedBridgeEvent($event));
                }

                if ($event instanceof AttendanceWorkflowEvent) {
                    Event::dispatch(new AttendanceWorkflowBridgeEvent($event));
                }

                $outbox->markProcessed((int) $message->id);
            } catch (\Throwable $e) {
                $outbox->incrementAttempts((int) $message->id);
                $attempts = (int) $message->attempts + 1;
                Log::log($attempts >= EloquentOutboxRepository::MAX_ATTEMPTS ? 'critical' : 'error', 'outbox.process_failed', [
                    'id' => $message->id,
                    'attempts' => $attempts,
                    'parked' => $attempts >= EloquentOutboxRepository::MAX_ATTEMPTS,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
