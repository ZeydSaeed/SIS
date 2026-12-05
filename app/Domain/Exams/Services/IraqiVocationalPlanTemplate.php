<?php

namespace App\Domain\Exams\Services;

use App\Domain\Exams\Data\PlanTemplateNode;
use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanItemKind;

/**
 * The default plan of the Iraqi vocational preparatory school (DEC-062), in the owner's layout (2026-12-04): headings
 * hold the entered marks and their average, and computed items name the items they combine («يُحسب من»).
 *
 *   الفصل الأول (عنوان، الفصل 1)    امتحان الشهر الأول، الثاني …، معدل الفصل الأول = متوسط أشهره
 *   امتحان نصف السنة                درجة مُدخلة من 100 (الفصل 1)
 *   الفصل الثاني (عنوان، الفصل 2)   امتحان الشهر الأول، الثاني …، معدل الفصل الثاني = متوسط أشهره
 *   السعي السنوي                    متوسط (معدل الفصل الأول، نصف السنة، معدل الفصل الثاني)
 *   الامتحان النهائي                درجة مُدخلة من 100 (الفصل الأخير)
 *   الدرجة النهائية                 متوسط (السعي السنوي، الامتحان النهائي) — درجة المادة
 *
 * Mark types are referred to by code (M1, M2 … for the monthly exams, MID, FIN).
 */
final class IraqiVocationalPlanTemplate
{
    private const MONTHS = ['الأول', 'الثاني', 'الثالث', 'الرابع', 'الخامس', 'السادس', 'السابع', 'الثامن', 'التاسع', 'العاشر', 'الحادي عشر', 'الثاني عشر'];

    /** @return list<PlanTemplateNode> the top-level items, in order */
    public static function build(int $monthsPerTerm = 2, DeliveryMode $mode = DeliveryMode::Theory, int $termCount = 2): array
    {
        $monthsPerTerm = max(1, min(count(self::MONTHS), $monthsPerTerm));
        $lastTerm = max(2, $termCount);

        return [
            self::term(1, 'الفصل الأول', 'معدل الفصل الأول', 't1', $monthsPerTerm, $mode),
            self::exam('امتحان نصف السنة', 1, 'MID', 'نصف السنة', $mode, 'mid', 'ن س'),
            self::term(2, 'الفصل الثاني', 'معدل الفصل الثاني', 't2', $monthsPerTerm, $mode),
            new PlanTemplateNode(kind: PlanItemKind::Group, title: 'السعي السنوي', aggregation: PlanAggregation::Mean, ref: 'cw', sources: ['t1', 'mid', 't2'], abbreviation: 'س س'),
            self::exam('الامتحان النهائي', $lastTerm, 'FIN', 'الامتحان النهائي', $mode, 'fin', 'ن'),
            new PlanTemplateNode(kind: PlanItemKind::Group, title: 'الدرجة النهائية', aggregation: PlanAggregation::Mean, ref: 'final', sources: ['cw', 'fin'], isFinal: true, abbreviation: 'د ن'),
        ];
    }

    private static function term(int $order, string $title, string $average, string $ref, int $months, DeliveryMode $mode): PlanTemplateNode
    {
        $children = [];
        $refs = [];
        for ($m = 1; $m <= $months; $m++) {
            $name = 'الشهر '.self::MONTHS[$m - 1];
            $refs[] = $ref.'m'.$m;
            $children[] = self::exam('امتحان '.$name, null, 'M'.$m, $name, $mode, $ref.'m'.$m, 'ش '.$m);
        }
        $children[] = new PlanTemplateNode(kind: PlanItemKind::Group, title: $average, aggregation: PlanAggregation::Mean, ref: $ref, sources: $refs, abbreviation: 'م ف '.$order);

        // A heading («عنوان»): no aggregation — it carries the term for the items under it.
        return new PlanTemplateNode(kind: PlanItemKind::Group, title: $title, termOrder: $order, children: $children);
    }

    private static function exam(string $title, ?int $termOrder, string $code, string $typeName, DeliveryMode $mode, string $ref, ?string $abbreviation = null): PlanTemplateNode
    {
        return new PlanTemplateNode(
            kind: PlanItemKind::Exam,
            title: $title,
            termOrder: $termOrder,
            examTypeCode: $code,
            examTypeName: $typeName,
            deliveryMode: $mode,
            maxScore: '100.00',
            ref: $ref,
            abbreviation: $abbreviation,
        );
    }
}
