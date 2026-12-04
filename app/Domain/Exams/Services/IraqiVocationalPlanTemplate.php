<?php

namespace App\Domain\Exams\Services;

use App\Domain\Exams\Data\PlanTemplateNode;
use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanItemKind;

/**
 * The default plan of the Iraqi vocational preparatory school (DEC-062). It is only a starting point — every item can be
 * changed, added, inserted or removed while the plan is a draft.
 *
 *   الدرجة النهائية            weighted: السعي السنوي 50 + الامتحان النهائي 50
 *   ├─ السعي السنوي            mean of: معدل الفصل الأول، نصف السنة، معدل الفصل الثاني
 *   │  ├─ الفصل الأول          mean of its monthly exams (term 1)
 *   │  ├─ امتحان نصف السنة     (term 1)
 *   │  └─ الفصل الثاني         mean of its monthly exams (term 2)
 *   └─ الامتحان النهائي        (last term)
 *
 * Mark types are referred to by code (M1, M2 … for the monthly exams, MID, FIN). Monthly exams of both terms share the
 * codes: the term tells them apart, as on the results sheet.
 */
final class IraqiVocationalPlanTemplate
{
    private const MONTHS = ['الأول', 'الثاني', 'الثالث', 'الرابع', 'الخامس', 'السادس', 'السابع', 'الثامن', 'التاسع', 'العاشر', 'الحادي عشر', 'الثاني عشر'];

    public static function build(int $monthsPerTerm = 2, DeliveryMode $mode = DeliveryMode::Theory, int $termCount = 2): PlanTemplateNode
    {
        $monthsPerTerm = max(1, min(count(self::MONTHS), $monthsPerTerm));
        $lastTerm = max(2, $termCount);

        $coursework = new PlanTemplateNode(
            kind: PlanItemKind::Group,
            title: 'السعي السنوي',
            aggregation: PlanAggregation::Mean,
            weight: '50.00',
            children: [
                self::term(1, 'الفصل الأول', $monthsPerTerm, $mode),
                self::exam('امتحان نصف السنة', 1, 'MID', 'نصف السنة', $mode),
                self::term(2, 'الفصل الثاني', $monthsPerTerm, $mode),
            ],
        );

        $final = self::exam('الامتحان النهائي', $lastTerm, 'FIN', 'الامتحان النهائي', $mode, '50.00');

        return new PlanTemplateNode(
            kind: PlanItemKind::Group,
            title: 'الدرجة النهائية',
            aggregation: PlanAggregation::Weighted,
            children: [$coursework, $final],
        );
    }

    private static function term(int $order, string $title, int $months, DeliveryMode $mode): PlanTemplateNode
    {
        $children = [];
        for ($m = 1; $m <= $months; $m++) {
            $name = 'الشهر '.self::MONTHS[$m - 1];
            $children[] = self::exam('امتحان '.$name, null, 'M'.$m, $name, $mode);
        }

        return new PlanTemplateNode(
            kind: PlanItemKind::Group,
            title: $title,
            termOrder: $order,
            aggregation: PlanAggregation::Mean,
            children: $children,
        );
    }

    private static function exam(string $title, ?int $termOrder, string $code, string $typeName, DeliveryMode $mode, ?string $weight = null): PlanTemplateNode
    {
        return new PlanTemplateNode(
            kind: PlanItemKind::Exam,
            title: $title,
            termOrder: $termOrder,
            examTypeCode: $code,
            examTypeName: $typeName,
            deliveryMode: $mode,
            maxScore: '100.00',
            weight: $weight,
        );
    }
}
