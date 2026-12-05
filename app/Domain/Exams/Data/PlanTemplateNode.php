<?php

namespace App\Domain\Exams\Data;

use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanItemKind;

/**
 * A node of a plan template. Terms are referred to by their order in the year (1, 2, …) and mark types by code;
 * the application maps them to the school's real rows when it applies the template.
 */
final readonly class PlanTemplateNode
{
    /** @param  list<PlanTemplateNode>  $children */
    public function __construct(
        public PlanItemKind $kind,
        public string $title,
        public ?int $termOrder = null,
        public ?string $examTypeCode = null,
        public ?string $examTypeName = null,
        public ?DeliveryMode $deliveryMode = null,
        public ?PlanAggregation $aggregation = null,
        public ?string $maxScore = null,
        public ?string $weight = null,
        public array $children = [],
        /** A name other nodes' `sources` refer to (the template has no ids yet). */
        public ?string $ref = null,
        /** «يُحسب من»: refs of the nodes this computed node combines. @var list<string> */
        public array $sources = [],
        public bool $isFinal = false,
        public ?string $abbreviation = null,
    ) {}
}
