<?php

namespace App\Http\Controllers\Grading;

use App\Application\Grading\Queries\GetStudentResultHandler;
use App\Application\Grading\Queries\GetStudentResultQuery;
use App\Domain\Grading\Exceptions\GradingException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «نتيجة الطالب» (/exams/transcript/{enrollment}): one student's result, read only; needs grades.view. It opens as
 * the system window over «نتائج الطلاب» (the same list and filters), so «إغلاق» returns to that list.
 */
final class StudentResultController extends GradingController
{
    private const STATUS = [1 => 'ناجح', 2 => 'راسب', 3 => 'معفى', 4 => 'غير مكتمل', 5 => 'غائب'];

    public function show(Request $request, int $enrollment, GetStudentResultHandler $handler): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $result = $handler->handle(new GetStudentResultQuery($this->schoolId(), $yearId, $enrollment));
        abort_if($result === null, 404);
        $search = (string) $request->query('q', '');
        $place = [];
        foreach (['branch_id', 'department_id', 'class_id', 'section_id', 'plan_id'] as $key) {
            $place[$key] = self::idList($request, $key);
        }

        return Inertia::render('exams/transcript', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'filters' => ['enrollment_id' => null, 'q' => $search, ...$place],
            'students' => $this->queries->reads()->students($this->schoolId(), $yearId, $search, 200, $place),
            'result' => $result,
        ]);
    }

    /** «تحميل النتيجة»: the same result as a CSV file for Excel (UTF-8 with BOM). */
    public function export(Request $request, int $enrollment, GetStudentResultHandler $handler): StreamedResponse
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $r = $handler->handle(new GetStudentResultQuery($this->schoolId(), $yearId, $enrollment));
        abort_if($r === null, 404);
        $st = $r['student'];
        $sm = $r['summary'];
        $rank = static fn (?int $rank, int $of): string => $rank === null ? 'غير مرتّب' : $rank.' من '.$of;

        $rows = [
            ['نتيجة الطالب'],
            ['الاسم', $st['full_name']],
            ['الرقم التعريفي', $st['student_code'] ?? ''],
            ['التسلسل', $st['serial'] === null ? '' : $st['serial'].' من '.$st['section_size']],
            ['الفرع', $st['branch_name'] ?? ''],
            ['الاختصاص', $st['department_name'] ?? ''],
            ['الصف', $st['class_name']],
            ['الشعبة', $st['section_name']],
            ['السنة الدراسية', $st['year_name'] ?? ''],
            [],
            ['ت', 'المادة', 'الدرجة', 'العظمى', 'الحالة', 'اسم المدرس'],
        ];
        foreach ($r['subjects'] as $i => $s) {
            $rows[] = [$i + 1, $s['subject_name'], $s['final_score'] ?? '', $s['max_score'], self::STATUS[$s['status']] ?? '', implode('، ', $s['teachers'])];
        }
        array_push($rows, [],
            ['المجموع', $sm['total'] === null ? '' : $sm['total'].' / '.$sm['max_total']],
            ['المعدل', $sm['average'] === null ? '' : $sm['average'].'%'],
            ['الترتيب في الشعبة', $rank($sm['section_rank'], $sm['section_ranked'])],
            ['الترتيب في الصف', $rank($sm['class_rank'], $sm['class_ranked'])],
            ['المواد الراسبة', implode('، ', array_column($sm['failed'], 'subject_name'))],
        );

        $name = 'result-'.($st['student_code'] ?? $st['enrollment_id']).'.csv';

        return response()->streamDownload(static function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                throw GradingException::invalidInput();
            }
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                // A leading = + - @ would run as a formula in Excel: prefix it (CSV injection).
                fputcsv($out, array_map(static fn (mixed $v): string => preg_match('/^[=+\-@]/', (string) $v) === 1 && ! is_numeric($v) ? "'".$v : (string) $v, $row));
            }
            fclose($out);
        }, preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?? 'result.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
