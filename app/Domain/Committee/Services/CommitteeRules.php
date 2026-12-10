<?php

namespace App\Domain\Committee\Services;

/**
 * The rules of «اللجنة الامتحانية» (pure): the committee kinds, the members' roles, the deadline window, the audit
 * verdicts and the notice kinds. Each check returns the error code of the first broken rule, or null.
 */
final class CommitteeRules
{
    /** لجنة امتحانية / لجنة تدقيق */
    public const KINDS = [1, 2];

    /** رئيس، مقرر، عضو، مدقق */
    public const ROLES = [1, 2, 3, 4];

    public const ROLE_CHAIR = 1;

    /** مطابق / يحتاج تصحيحًا */
    public const VERDICTS = [1, 2];

    public const VERDICT_NEEDS_CORRECTION = 2;

    /** فتح الإدخال، تذكير بالموعد، إعادة سجل، عام */
    public const NOTICE_KINDS = [1, 2, 3, 4];

    public static function committeeError(string $name, int $kind): ?string
    {
        $length = mb_strlen(trim($name));
        if ($length < 3 || $length > 150) {
            return 'committee.errors.name_invalid';
        }

        return in_array($kind, self::KINDS, true) ? null : 'committee.errors.kind_invalid';
    }

    /** The entry window: closes after it opens; the hand-in day (if any) not before the closing. */
    public static function deadlineError(string $title, ?\DateTimeImmutable $opens, \DateTimeImmutable $closes, ?\DateTimeImmutable $submitBy): ?string
    {
        $length = mb_strlen(trim($title));
        if ($length < 3 || $length > 150) {
            return 'committee.errors.title_invalid';
        }
        if ($opens !== null && $opens >= $closes) {
            return 'committee.errors.window_invalid';
        }

        return $submitBy !== null && $submitBy < $closes ? 'committee.errors.submit_before_close' : null;
    }

    public static function extensionError(\DateTimeImmutable $until, \DateTimeImmutable $closes, string $reason): ?string
    {
        if ($until <= $closes) {
            return 'committee.errors.extension_not_later';
        }

        return mb_strlen(trim($reason)) < 3 ? 'committee.errors.reason_required' : null;
    }

    public static function auditError(int $verdict, ?string $note): ?string
    {
        if (! in_array($verdict, self::VERDICTS, true)) {
            return 'committee.errors.verdict_invalid';
        }

        return $verdict === self::VERDICT_NEEDS_CORRECTION && mb_strlen(trim((string) $note)) < 3 ? 'committee.errors.note_required' : null;
    }

    public static function noticeError(int $kind, string $title, string $body): ?string
    {
        if (! in_array($kind, self::NOTICE_KINDS, true)) {
            return 'committee.errors.notice_kind_invalid';
        }

        return mb_strlen(trim($title)) < 3 || mb_strlen(trim($body)) < 3 ? 'committee.errors.notice_empty' : null;
    }

    /**
     * Whether a teacher may enter marks now under the deadlines that cover the sheet: an extension lifts a passed
     * deadline; a window not open yet stays closed.
     *
     * @param  list<array{opens_at: ?\DateTimeImmutable, closes_at: \DateTimeImmutable, extended_until: ?\DateTimeImmutable}>  $deadlines
     */
    public static function entryBlock(array $deadlines, \DateTimeImmutable $now): ?string
    {
        foreach ($deadlines as $d) {
            if ($d['opens_at'] !== null && $now < $d['opens_at']) {
                return 'grading.entry_not_open';
            }
            $until = $d['extended_until'] !== null && $d['extended_until'] > $d['closes_at'] ? $d['extended_until'] : $d['closes_at'];
            if ($now > $until) {
                return 'grading.deadline_passed';
            }
        }

        return null;
    }
}
