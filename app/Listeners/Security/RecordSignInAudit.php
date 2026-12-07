<?php

namespace App\Listeners\Security;

use App\Application\Results\Contracts\StudentSignInReadPort;
use App\Models\User;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;

/**
 * Every web sign-in in the security audit (owner's request, 2026-12-07 — «دخول الطلاب وعرض النتائج»): a success with
 * whether «تذكّرني على هذا الجهاز» was ticked (the ID saved on the device), and a failed attempt of a known account
 * (a wrong ID or password: «نُسي»). The entered ID or password is never stored. Best effort: a sign-in never fails
 * because of the audit.
 */
final class RecordSignInAudit
{
    public const ACTION = StudentSignInReadPort::SIGN_IN_ACTION;

    public function __construct(private readonly SecurityAuditLoggerInterface $audit) {}

    public function handleLogin(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->safely(fn () => $this->audit->record(SecurityEventType::LoginSuccess, self::ACTION, 'success', $event->user,
                'user:'.$event->user->id, ['remembered' => $event->remember, 'guard' => $event->guard]));
        }
    }

    public function handleFailed(Failed $event): void
    {
        // An unknown account cannot be told apart from a stranger's attempt: only a known account's failures count.
        if ($event->user instanceof User) {
            $this->safely(fn () => $this->audit->record(SecurityEventType::LoginFailed, self::ACTION, 'failed', $event->user,
                'user:'.$event->user->id, ['guard' => $event->guard]));
        }
    }

    private function safely(callable $write): void
    {
        try {
            $write();
        } catch (\Throwable) {
            // The audit never blocks a sign-in.
        }
    }
}
