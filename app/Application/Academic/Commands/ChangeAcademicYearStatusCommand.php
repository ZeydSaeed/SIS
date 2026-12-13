<?php

namespace App\Application\Academic\Commands;

use App\Application\Contracts\Command;

/** «السنوات الدراسية» › تفعيل / إيقاف / قيد الإعداد / إغلاق / أرشفة — one or several years, all or nothing. */
final readonly class ChangeAcademicYearStatusCommand implements Command
{
    public function __construct(
        /** @var list<int> */
        public array $academicYearIds,
        public int $status,
        public string $idempotencyKey,
    ) {}
}
