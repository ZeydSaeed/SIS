<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** Save a scheme as a template (new, or over an existing one), or rename a template. */
final readonly class SaveSchemeTemplateCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public ?int $planId,
        public ?int $templateId,
        public string $name,
        public ?string $description,
        public int $actorUserId,
        public string $idempotencyKey,
        /** «تحرير القالب»: the template's edited tree (nodes as stored) and settings; null keeps them. */
        public ?array $tree = null,
        public ?array $settings = null,
    ) {}
}
