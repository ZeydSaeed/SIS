<?php

namespace App\Application\Admission\Support;

use App\Domain\Admission\Repositories\AdmissionRepositoryInterface;
use App\Domain\Student\Data\CreateStudentData;
use App\Domain\Student\Exceptions\DuplicateNationalIdException;
use App\Domain\Student\Repositories\StudentDocumentRepositoryInterface;
use App\Domain\Student\Repositories\StudentRepositoryInterface;

/**
 * Turning an accepted application into a student: the national id must be free (in this school and any other), the
 * student record is built from the application, and the application's documents are copied once per type.
 */
final class ConvertedStudentSetup
{
    public function __construct(
        private readonly AdmissionRepositoryInterface $admission,
        private readonly StudentRepositoryInterface $students,
        private readonly StudentDocumentRepositoryInterface $studentDocuments,
    ) {}

    /** @param  array<string, mixed>  $application */
    public function assertNationalIdFree(array $application, int $schoolId): void
    {
        $nationalId = $application['national_id'] !== null && $application['national_id'] !== ''
            ? (string) $application['national_id']
            : null;
        if ($nationalId === null) {
            return;
        }
        if ($this->students->findIdByNationalIdForSchool($nationalId, $schoolId) !== null) {
            throw DuplicateNationalIdException::forNationalId($nationalId);
        }
        if ($this->students->existsByNationalId($nationalId)) {
            throw DuplicateNationalIdException::forNationalIdInOtherSchool($nationalId);
        }
    }

    /** @param  array<string, mixed>  $application */
    public static function studentData(array $application, string $studentCode, string $fullName, int $schoolId): CreateStudentData
    {
        $intendedGrade = isset($application['intended_grade_name']) && is_string($application['intended_grade_name'])
            ? trim($application['intended_grade_name'])
            : '';
        $departmentName = isset($application['department_name']) && is_string($application['department_name'])
            ? trim($application['department_name'])
            : '';

        return new CreateStudentData(
            studentCode: $studentCode,
            firstName: $application['first_name'],
            middleName: null,
            fatherName: $application['father_name'] ?? null,
            grandfatherName: $application['grandfather_name'] ?? null,
            greatGrandfatherName: $application['great_grandfather_name'] ?? null,
            motherName: $application['mother_name'] ?? null,
            maternalFatherName: $application['maternal_father_name'] ?? null,
            maternalGrandfatherName: $application['maternal_grandfather_name'] ?? null,
            lastName: $application['last_name'],
            fullName: $fullName,
            gender: (int) $application['gender'],
            birthDate: self::normalizeDate((string) $application['birth_date']),
            nationalId: $application['national_id'],
            birthPlace: $application['birth_place'] ?? null,
            governorate: $application['governorate'] ?? null,
            neighborhood: $application['neighborhood'] ?? null,
            admittedClassName: $intendedGrade !== '' ? $intendedGrade : null,
            notes: $application['notes'] ?? null,
            mobile: $application['student_mobile'] ?? null,
            guardianMobile: $application['guardian_mobile'] ?? null,
            schoolName: $application['school_name'] ?? null,
            branchId: isset($application['branch_id']) ? (int) $application['branch_id'] : null,
            departmentName: $departmentName !== '' ? $departmentName : null,
            previousSchoolName: $application['previous_school_name'] ?? null,
            fatherOccupation: $application['father_occupation'] ?? null,
            motherOccupation: $application['mother_occupation'] ?? null,
            administrativeUnit: isset($application['administrative_unit']) ? (int) $application['administrative_unit'] : null,
            graduationYear: isset($application['graduation_year']) ? (int) $application['graduation_year'] : null,
            previousGpa: isset($application['previous_gpa']) ? (float) $application['previous_gpa'] : null,
            previousStudyTrack: isset($application['previous_study_track']) ? (int) $application['previous_study_track'] : null,
            mathematicsGrade: isset($application['mathematics_grade']) ? (float) $application['mathematics_grade'] : null,
            physicsGrade: isset($application['physics_grade']) ? (float) $application['physics_grade'] : null,
            requestKind: isset($application['request_kind']) ? (int) $application['request_kind'] : 2,
            schoolId: $schoolId,
            admittedAcademicYearId: isset($application['academic_year_id']) ? (int) $application['academic_year_id'] : null,
        );
    }

    public function copyDocuments(int $applicationId, int $schoolId, int $studentId): void
    {
        $docs = $this->admission->listDocumentsForApplication($applicationId);
        if ($docs === []) {
            return;
        }

        $existingTypes = [];
        foreach ($this->studentDocuments->listActiveForStudent($schoolId, $studentId) as $existing) {
            $existingTypes[$existing->documentType] = true;
        }

        $now = (new \DateTimeImmutable)->format(\DateTimeInterface::ATOM);
        foreach ($docs as $doc) {
            $type = $doc['document_type'];
            if (isset($existingTypes[$type])) {
                continue;
            }

            $fileName = $doc['file_name'];
            $this->studentDocuments->create(
                $schoolId,
                $studentId,
                $type,
                $doc['storage_key'],
                $fileName,
                self::guessMimeType($fileName),
                0,
                $doc['file_hash'],
                null,
                $now,
            );
            $existingTypes[$type] = true;
        }
    }

    private static function normalizeDate(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return $trimmed;
        }

        try {
            return (new \DateTimeImmutable($trimmed))->format('Y-m-d');
        } catch (\Exception) {
            return substr($trimmed, 0, 10);
        }
    }

    private static function guessMimeType(string $fileName): string
    {
        $lower = strtolower($fileName);
        if (str_ends_with($lower, '.png')) {
            return 'image/png';
        }
        if (str_ends_with($lower, '.webp')) {
            return 'image/webp';
        }
        if (str_ends_with($lower, '.pdf')) {
            return 'application/pdf';
        }

        return 'image/jpeg';
    }
}
