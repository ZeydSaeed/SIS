<?php

namespace App\Providers;

use App\Application\Admission\Contracts\AdmissionReadRepositoryInterface;
use App\Application\Attendance\Contracts\AttendanceReadRepositoryInterface;
use App\Application\Communication\Contracts\OutboundMessagePort;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Documents\Contracts\DocumentObjectStoragePort;
use App\Application\Enrollment\Contracts\CurriculumApplicationQueue;
use App\Application\Enrollment\Contracts\EnrollmentReadRepositoryInterface;
use App\Application\Exams\Contracts\ExamAdministrationAuthorityPort;
use App\Application\Exams\Contracts\GradeEntryScopePort;
use App\Application\Exams\Contracts\ExamDisplayNamesReadRepositoryInterface;
use App\Application\Exams\Contracts\ExamFormLookupsReadRepositoryInterface;
use App\Application\Exams\Contracts\ExamSeatingReadRepositoryInterface;
use App\Application\Exams\Contracts\ExamSessionRosterReadRepositoryInterface;
use App\Application\Exams\Contracts\GradeListStudentsReadRepositoryInterface;
use App\Domain\Exams\Repositories\ExamTypeRepositoryInterface;
use App\Domain\Exams\Repositories\ExamTypeWeightVersionRepositoryInterface;
use App\Application\Exams\Contracts\GradeEntrySheetReadRepositoryInterface;
use App\Application\Exams\Contracts\StudentGradeReadRepositoryInterface;
use App\Application\Graduation\Contracts\GraduationAuthorityPort;
use App\Application\Graduation\Contracts\GraduationReadRepositoryInterface;
use App\Application\Intelligence\Contracts\DatabaseMonitoringPort;
use App\Application\Intelligence\Contracts\RecommendationCommandPort;
use App\Application\Intelligence\Contracts\RecommendationReadRepositoryInterface;
use App\Application\Observability\Contracts\DatabaseHealthPort;
use App\Application\Observability\Contracts\HttpWorkloadReadRepositoryInterface;
use App\Application\Organization\Contracts\SchoolMembershipPort;
use App\Application\Organization\Contracts\SchoolRegistryReadRepositoryInterface;
use App\Application\Student\Contracts\StudentReadRepositoryInterface as StudentManagementReadRepositoryInterface;
use App\Application\Timetable\Contracts\TimetableGenerationDispatcher;
use App\Application\Transfers\Contracts\TransferApprovalHookPort;
use App\Application\Workflow\Contracts\ActorSchoolRolesPort;
use App\Application\Workflow\Contracts\ApprovalEntityCompletionHookPort;
use App\Domain\Academic\Repositories\AcademicYearRepositoryInterface;
use App\Domain\Academic\Repositories\GradeLevelRepositoryInterface;
use App\Domain\Academic\Repositories\HolidayRepositoryInterface;
use App\Domain\Academic\Repositories\TermRepositoryInterface;
use App\Domain\Admission\Repositories\AdmissionRepositoryInterface;
use App\Domain\Attendance\Repositories\AttendanceWriteRepositoryInterface;
use App\Domain\Audit\Repositories\AuditLogRepositoryInterface;
use App\Domain\Audit\Repositories\LoginHistoryRepositoryInterface;
use App\Domain\Communication\Repositories\MessageRepositoryInterface;
use App\Domain\Communication\Repositories\NotificationJobRepositoryInterface;
use App\Domain\Communication\Repositories\NotificationTemplateRepositoryInterface;
use App\Domain\Curriculum\Contracts\SpecializationCatalogPort;
use App\Domain\Curriculum\Repositories\CurriculumRepositoryInterface;
use App\Domain\Curriculum\Repositories\PrerequisiteRepositoryInterface;
use App\Domain\Curriculum\Repositories\SubjectRepositoryInterface;
use App\Domain\Documents\Repositories\DocumentRepositoryInterface;
use App\Domain\Enrollment\Contracts\EnrollmentCurriculumPort;
use App\Domain\Enrollment\Contracts\HomeroomTeacherPort;
use App\Domain\Enrollment\Contracts\PrerequisiteCatalogPort;
use App\Domain\Enrollment\Contracts\PrerequisitePassEvidencePort;
use App\Domain\Enrollment\Repositories\EnrollmentPlacementRepositoryInterface;
use App\Domain\Enrollment\Repositories\EnrollmentRepositoryInterface;
use App\Domain\Enrollment\Repositories\EnrollmentStructureRepositoryInterface;
use App\Domain\Enrollment\Repositories\EnrollmentSubjectRepositoryInterface;
use App\Domain\Enrollment\Repositories\StudentReadRepositoryInterface;
use App\Domain\Exams\Repositories\ExamRepositoryInterface;
use App\Domain\Exams\Repositories\GradeReviewRepositoryInterface;
use App\Domain\Bank\Repositories\QuestionRepositoryInterface;
use App\Application\Bank\Contracts\QuestionAuthorScopePort;
use App\Application\Bank\Contracts\QuestionBankReadRepositoryInterface;
use App\Infrastructure\Bank\TeachingAssignmentQuestionAuthorScope;
use App\Infrastructure\Persistence\Bank\EloquentQuestionRepository;
use App\Infrastructure\Persistence\Bank\QuestionBankReadRepository;
use App\Domain\Exams\Repositories\StudentGradeRepositoryInterface;
use App\Domain\Finance\Repositories\FeeTypeRepositoryInterface;
use App\Domain\Finance\Repositories\FinanceTransactionRepositoryInterface;
use App\Domain\Finance\Repositories\PaymentRepositoryInterface;
use App\Domain\Finance\Repositories\StudentFeeRepositoryInterface;
use App\Domain\Graduation\Repositories\GraduationWriteRepositoryInterface;
use App\Domain\Hr\Repositories\HrRepositoryInterface;
use App\Domain\Organization\Repositories\BranchRepositoryInterface;
use App\Domain\Organization\Repositories\BranchStructureRepositoryInterface;
use App\Domain\Organization\Repositories\DepartmentRepositoryInterface;
use App\Domain\Organization\Repositories\DirectorateRepositoryInterface;
use App\Domain\Organization\Repositories\OrganizationAppearanceRepositoryInterface;
use App\Domain\Organization\Repositories\RoomCatalogueRepositoryInterface;
use App\Domain\Timetable\Repositories\TimetableTestMarkRepositoryInterface;
use App\Application\Curriculum\Imports\SubjectImportProfile;
use App\Application\Imports\Contracts\ImportJobDispatcher;
use App\Application\Imports\Contracts\SpreadsheetPort;
use App\Application\Imports\Support\ImportProfileRegistry;
use App\Application\Organization\Imports\StructureImportProfile;
use App\Application\Student\Imports\StudentImportProfile;
use App\Application\Teachers\Imports\TeacherImportProfile;
use App\Domain\Imports\Repositories\ImportBatchRepositoryInterface;
use App\Infrastructure\Imports\QueuedImportJobs;
use App\Infrastructure\Persistence\Imports\EloquentImportBatchRepository;
use App\Infrastructure\Spreadsheet\SimpleSpreadsheet;
use App\Infrastructure\Persistence\Timetable\EloquentTimetableTestMarkRepository;
use App\Domain\Organization\Repositories\RoomRepositoryInterface;
use App\Domain\Organization\Repositories\SchoolRepositoryInterface;
use App\Domain\Portal\Repositories\PortalScopeRepositoryInterface;
use App\Domain\Promotion\Repositories\PromotionRepositoryInterface;
use App\Domain\Results\Repositories\AnnualResultRepositoryInterface;
use App\Domain\Results\Repositories\GpaResultRepositoryInterface;
use App\Domain\Results\Repositories\RankingSnapshotRepositoryInterface;
use App\Domain\Results\Repositories\TermResultRepositoryInterface;
use App\Application\Results\Contracts\TermResultSheetReadRepositoryInterface;
use App\Application\Results\Contracts\PortalPublishedResultsReadRepositoryInterface;
use App\Application\Results\Contracts\ResultPublicationRepositoryInterface;
use App\Application\Results\Contracts\YearResultSheetReadRepositoryInterface;
use App\Domain\Results\Repositories\TranscriptRepositoryInterface;
use App\Domain\Student\Contracts\StudentEnrollmentPlacementPort;
use App\Domain\Student\Repositories\StudentDocumentRepositoryInterface;
use App\Domain\Student\Repositories\StudentGuardianRepositoryInterface;
use App\Domain\Student\Repositories\StudentRepositoryInterface;
use App\Domain\Teachers\Contracts\CurriculumLineCatalogPort;
use App\Domain\Teachers\Contracts\TeachingPlacementCatalogPort;
use App\Domain\Teachers\Repositories\TeacherRepositoryInterface;
use App\Domain\Teachers\Repositories\TeacherRosterReadRepositoryInterface;
use App\Domain\Teachers\Repositories\AcademicTitleRepositoryInterface;
use App\Infrastructure\Persistence\Teachers\EloquentAcademicTitleRepository;
use App\Domain\Timetable\Repositories\GenerationRunRepositoryInterface;
use App\Domain\Timetable\Repositories\PeriodRepositoryInterface;
use App\Domain\Timetable\Repositories\ScheduleExceptionRepositoryInterface;
use App\Domain\Timetable\Repositories\ScheduleRepositoryInterface;
use App\Domain\Timetable\Repositories\TimetableConfigurationRepositoryInterface;
use App\Domain\Timetable\Repositories\TimetableEngineReadRepositoryInterface;
use App\Domain\Timetable\Repositories\TimetableVersionRepositoryInterface;
use App\Domain\Timetable\Repositories\TimetableWorkspaceReadRepositoryInterface;
use App\Domain\Timetable\Solver\HeuristicTimetableSolver;
use App\Domain\Timetable\Solver\TimetableSolverInterface;
use App\Domain\Transfers\Repositories\TransferRepositoryInterface;
use App\Domain\Vocational\Repositories\VocationalCatalogRepositoryInterface;
use App\Domain\Vocational\Repositories\WorkshopEquipmentRepositoryInterface;
use App\Domain\Vocational\Repositories\WorkshopRepositoryInterface;
use App\Domain\Workflow\Repositories\ApprovalFlowRepositoryInterface;
use App\Domain\Workflow\Repositories\ApprovalRequestRepositoryInterface;
use App\Infrastructure\Communication\LocalOutboundMessageAdapter;
use App\Infrastructure\Curriculum\VocationalSpecializationCatalogAdapter;
use App\Infrastructure\Documents\LocalDocumentObjectStorageAdapter;
use App\Infrastructure\Enrollment\CurriculumPrerequisiteCatalogAdapter;
use App\Infrastructure\Enrollment\EloquentEnrollmentCurriculumAdapter;
use App\Infrastructure\Enrollment\EloquentPrerequisitePassEvidenceAdapter;
use App\Infrastructure\Enrollment\QueuedCurriculumApplication;
use App\Infrastructure\Enrollment\TeachersHomeroomTeacherAdapter;
use App\Infrastructure\Events\EnrollmentCancelledBridgeEvent;
use App\Infrastructure\Events\EnrollmentPlacementUpdatedBridgeEvent;
use App\Infrastructure\Events\StudentEnrolledBridgeEvent;
use App\Infrastructure\Exams\PermissionCatalogExamAuthority;
use App\Infrastructure\Exams\TeachingAssignmentGradeEntryScope;
use App\Infrastructure\Graduation\FailClosedGraduationAuthority;
use App\Infrastructure\Intelligence\PgStatDatabaseMonitoringAdapter;
use App\Infrastructure\Intelligence\RecommendationCommandAdapter;
use App\Infrastructure\Observability\EloquentDatabaseHealthAdapter;
use App\Infrastructure\Observability\EloquentHttpWorkloadReadRepository;
use App\Infrastructure\Organization\EloquentSchoolMembershipAdapter;
use App\Infrastructure\Persistence\Academic\EloquentAcademicYearRepository;
use App\Infrastructure\Persistence\Academic\EloquentGradeLevelRepository;
use App\Infrastructure\Persistence\Academic\EloquentHolidayRepository;
use App\Infrastructure\Persistence\Academic\EloquentTermRepository;
use App\Infrastructure\Persistence\Admission\EloquentAdmissionReadRepository;
use App\Infrastructure\Persistence\Admission\EloquentAdmissionRepository;
use App\Infrastructure\Persistence\Attendance\EloquentAttendanceReadRepository;
use App\Infrastructure\Persistence\Attendance\EloquentAttendanceWriteRepository;
use App\Infrastructure\Persistence\Audit\EloquentAuditLogRepository;
use App\Infrastructure\Persistence\Audit\EloquentLoginHistoryRepository;
use App\Infrastructure\Persistence\Communication\EloquentMessageRepository;
use App\Infrastructure\Persistence\Communication\EloquentNotificationJobRepository;
use App\Infrastructure\Persistence\Communication\EloquentNotificationTemplateRepository;
use App\Infrastructure\Persistence\Curriculum\EloquentCurriculumRepository;
use App\Infrastructure\Persistence\Curriculum\EloquentPrerequisiteRepository;
use App\Infrastructure\Persistence\Curriculum\EloquentSubjectRepository;
use App\Infrastructure\Persistence\Documents\EloquentDocumentRepository;
use App\Infrastructure\Persistence\EloquentUnitOfWork;
use App\Infrastructure\Persistence\Enrollment\EloquentEnrollmentPlacementRepository;
use App\Infrastructure\Persistence\Enrollment\EloquentEnrollmentReadRepository;
use App\Infrastructure\Persistence\Enrollment\EloquentEnrollmentRepository;
use App\Infrastructure\Persistence\Enrollment\EloquentEnrollmentStructureRepository;
use App\Infrastructure\Persistence\Enrollment\EloquentEnrollmentSubjectRepository;
use App\Infrastructure\Persistence\Exams\EloquentExamRepository;
use App\Infrastructure\Persistence\Exams\EloquentExamDisplayNamesReadRepository;
use App\Infrastructure\Persistence\Exams\EloquentExamFormLookupsReadRepository;
use App\Infrastructure\Persistence\Exams\EloquentExamSeatingReadRepository;
use App\Infrastructure\Persistence\Exams\EloquentExamSessionRosterReadRepository;
use App\Infrastructure\Persistence\Exams\EloquentExamTypeRepository;
use App\Infrastructure\Persistence\Exams\EloquentGradeListStudentsReadRepository;
use App\Infrastructure\Persistence\Exams\EloquentGradeEntrySheetReadRepository;
use App\Infrastructure\Persistence\Exams\EloquentStudentGradeReadRepository;
use App\Infrastructure\Persistence\Exams\EloquentStudentGradeRepository;
use App\Infrastructure\Persistence\Finance\EloquentFeeTypeRepository;
use App\Infrastructure\Persistence\Finance\EloquentFinanceTransactionRepository;
use App\Infrastructure\Persistence\Finance\EloquentPaymentRepository;
use App\Infrastructure\Persistence\Finance\EloquentStudentFeeRepository;
use App\Infrastructure\Persistence\Graduation\EloquentGraduationReadRepository;
use App\Infrastructure\Persistence\Graduation\EloquentGraduationWriteRepository;
use App\Infrastructure\Persistence\Hr\EloquentHrRepository;
use App\Infrastructure\Persistence\Idempotency\EloquentIdempotencyStore;
use App\Infrastructure\Persistence\Intelligence\EloquentRecommendationReadRepository;
use App\Infrastructure\Persistence\Organization\EloquentBranchRepository;
use App\Infrastructure\Persistence\Organization\EloquentBranchStructureRepository;
use App\Infrastructure\Persistence\Organization\EloquentDepartmentRepository;
use App\Infrastructure\Persistence\Organization\EloquentDirectorateRepository;
use App\Infrastructure\Persistence\Organization\EloquentOrganizationAppearanceRepository;
use App\Infrastructure\Persistence\Organization\EloquentRoomCatalogueRepository;
use App\Infrastructure\Persistence\Organization\EloquentRoomRepository;
use App\Infrastructure\Persistence\Organization\EloquentSchoolRegistryReadRepository;
use App\Infrastructure\Persistence\Organization\EloquentSchoolRepository;
use App\Infrastructure\Persistence\Outbox\EloquentOutboxRepository;
use App\Infrastructure\Persistence\Portal\EloquentPortalScopeRepository;
use App\Infrastructure\Persistence\Promotion\EloquentPromotionRepository;
use App\Infrastructure\Persistence\Results\EloquentAnnualResultRepository;
use App\Infrastructure\Persistence\Results\EloquentGpaResultRepository;
use App\Infrastructure\Persistence\Results\EloquentRankingSnapshotRepository;
use App\Infrastructure\Persistence\Results\EloquentTermResultRepository;
use App\Infrastructure\Persistence\Results\EloquentTermResultSheetReadRepository;
use App\Infrastructure\Persistence\Exams\EloquentExamTypeWeightVersionRepository;
use App\Infrastructure\Persistence\Exams\EloquentGradeReviewRepository;
use App\Infrastructure\Persistence\Results\EloquentPortalPublishedResultsReadRepository;
use App\Infrastructure\Persistence\Results\EloquentResultPublicationRepository;
use App\Infrastructure\Persistence\Results\EloquentYearResultSheetReadRepository;
use App\Infrastructure\Persistence\Results\EloquentTranscriptRepository;
use App\Infrastructure\Persistence\Student\EloquentStudentDocumentRepository;
use App\Infrastructure\Persistence\Student\EloquentStudentGuardianRepository;
use App\Infrastructure\Persistence\Student\EloquentStudentManagementReadRepository;
use App\Infrastructure\Persistence\Student\EloquentStudentReadRepository;
use App\Infrastructure\Persistence\Student\EloquentStudentCardReadRepository;
use App\Application\Student\Contracts\StudentCardReadInterface;
use App\Infrastructure\Persistence\Student\EloquentStudentRepository;
use App\Infrastructure\Persistence\Teachers\EloquentTeacherRepository;
use App\Infrastructure\Persistence\Teachers\EloquentTeacherRosterReadRepository;
use App\Infrastructure\Persistence\Timetable\EloquentGenerationRunRepository;
use App\Infrastructure\Persistence\Timetable\EloquentPeriodRepository;
use App\Infrastructure\Persistence\Timetable\EloquentScheduleExceptionRepository;
use App\Infrastructure\Persistence\Timetable\EloquentScheduleRepository;
use App\Infrastructure\Persistence\Timetable\EloquentTimetableConfigurationRepository;
use App\Infrastructure\Persistence\Timetable\EloquentTimetableEngineReadRepository;
use App\Infrastructure\Persistence\Timetable\EloquentTimetableVersionRepository;
use App\Infrastructure\Persistence\Timetable\EloquentTimetableWorkspaceReadRepository;
use App\Infrastructure\Persistence\Transfers\EloquentTransferRepository;
use App\Infrastructure\Persistence\Vocational\EloquentVocationalCatalogRepository;
use App\Infrastructure\Persistence\Vocational\EloquentWorkshopEquipmentRepository;
use App\Infrastructure\Persistence\Vocational\EloquentWorkshopRepository;
use App\Infrastructure\Persistence\Workflow\EloquentApprovalFlowRepository;
use App\Infrastructure\Persistence\Workflow\EloquentApprovalRequestRepository;
use App\Infrastructure\Security\EloquentActorSchoolRolesAdapter;
use App\Infrastructure\Student\EloquentStudentEnrollmentPlacementAdapter;
use App\Infrastructure\Teachers\EloquentCurriculumLineCatalogAdapter;
use App\Infrastructure\Teachers\EloquentTeachingPlacementCatalogAdapter;
use App\Infrastructure\Timetable\QueuedTimetableGeneration;
use App\Infrastructure\Workflow\ApprovalEntityCompletionHookAdapter;
use App\Infrastructure\Workflow\TransferApprovalHookAdapter;
use App\Listeners\Enrollment\ApplyCurriculumOnEnrollmentPlacementUpdated;
use App\Listeners\Enrollment\ApplyCurriculumOnStudentEnrolled;
use App\Listeners\Enrollment\RecordEnrollmentCancelledAudit;
use App\Listeners\Enrollment\RecordEnrollmentPlacementUpdatedAudit;
use App\Listeners\Enrollment\RecordStudentEnrolledAudit;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class ArchitectureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(UnitOfWork::class, EloquentUnitOfWork::class);
        $this->app->singleton(OutboxRepository::class, EloquentOutboxRepository::class);
        $this->app->singleton(IdempotencyStore::class, EloquentIdempotencyStore::class);
        $this->app->singleton(\App\Application\Contracts\SafeDeleter::class, \App\Infrastructure\Persistence\SafeDelete\PostgresSafeDeleter::class);

        // «المستخدمون والصلاحيات» (2026-12-09).
        $this->app->bind(\App\Domain\Users\Repositories\UserAccountRepositoryInterface::class, \App\Infrastructure\Users\DbUserAccountRepository::class);
        $this->app->bind(\App\Domain\Users\Repositories\RoleRepositoryInterface::class, \App\Infrastructure\Users\DbRoleRepository::class);
        $this->app->bind(\App\Application\Users\Contracts\UsersReadPort::class, \App\Infrastructure\Users\DbUsersReadAdapter::class);
        $this->app->bind(\App\Application\Users\Contracts\AccountSecurityPort::class, \App\Infrastructure\Users\LaravelAccountSecurity::class);
        $this->app->bind(\App\Application\Users\Contracts\PermissionCatalogPort::class, \App\Infrastructure\Users\LaravelAccountSecurity::class);
        // «اللجنة الامتحانية» (2026-12-09).
        // «الأرقام التعريفية» (2026-12-13).
        $this->app->bind(\App\Domain\IdCodes\Repositories\IdCodeRepositoryInterface::class, \App\Infrastructure\Persistence\IdCodes\PostgresIdCodeRepository::class);
        $this->app->bind(\App\Application\IdCodes\Contracts\IdCodeReadRepositoryInterface::class, \App\Infrastructure\Persistence\IdCodes\PostgresIdCodeReadRepository::class);
        $this->app->bind(\App\Application\IdCodes\Contracts\IdCodeIssueQueue::class, \App\Infrastructure\IdCodes\QueuedIdCodeIssue::class);
        $this->app->bind(\App\Application\IdCodes\Contracts\SchoolScopeRunner::class, \App\Infrastructure\IdCodes\SchoolContextScopeRunner::class);
        $this->app->bind(\App\Domain\Committee\Repositories\CommitteeRepositoryInterface::class, \App\Infrastructure\Committee\DbCommitteeRepository::class);
        $this->app->bind(\App\Application\Committee\Contracts\CommitteeReadPort::class, \App\Infrastructure\Committee\DbCommitteeReadAdapter::class);
        $this->app->bind(\App\Application\Grading\Contracts\EntryDeadlinePort::class, \App\Infrastructure\Committee\DbEntryDeadlineGate::class);
        // «رئيس القسم» (PD-018): his departments' sections in «سجل الدرجات», read only.
        $this->app->bind(\App\Application\Grading\Contracts\DepartmentViewPort::class, \App\Infrastructure\Grading\DbDepartmentView::class);

        $this->app->bind(EnrollmentRepositoryInterface::class, EloquentEnrollmentRepository::class);
        $this->app->bind(AdmissionRepositoryInterface::class, EloquentAdmissionRepository::class);
        $this->app->bind(AdmissionReadRepositoryInterface::class, EloquentAdmissionReadRepository::class);
        $this->app->bind(EnrollmentSubjectRepositoryInterface::class, EloquentEnrollmentSubjectRepository::class);
        $this->app->bind(EnrollmentStructureRepositoryInterface::class, EloquentEnrollmentStructureRepository::class);
        $this->app->bind(PrerequisiteCatalogPort::class, CurriculumPrerequisiteCatalogAdapter::class);
        $this->app->bind(PrerequisitePassEvidencePort::class, EloquentPrerequisitePassEvidenceAdapter::class);
        $this->app->bind(EnrollmentCurriculumPort::class, EloquentEnrollmentCurriculumAdapter::class);
        $this->app->bind(HomeroomTeacherPort::class, TeachersHomeroomTeacherAdapter::class);
        $this->app->bind(StudentEnrollmentPlacementPort::class, EloquentStudentEnrollmentPlacementAdapter::class);
        $this->app->bind(CurriculumApplicationQueue::class, QueuedCurriculumApplication::class);
        $this->app->bind(EnrollmentPlacementRepositoryInterface::class, EloquentEnrollmentPlacementRepository::class);
        $this->app->bind(EnrollmentReadRepositoryInterface::class, EloquentEnrollmentReadRepository::class);
        $this->app->bind(StudentGradeRepositoryInterface::class, EloquentStudentGradeRepository::class);
        $this->app->bind(GradeReviewRepositoryInterface::class, EloquentGradeReviewRepository::class);
        $this->app->bind(QuestionRepositoryInterface::class, EloquentQuestionRepository::class);
        $this->app->bind(QuestionBankReadRepositoryInterface::class, QuestionBankReadRepository::class);
        $this->app->bind(QuestionAuthorScopePort::class, TeachingAssignmentQuestionAuthorScope::class);
        $this->app->bind(StudentGradeReadRepositoryInterface::class, EloquentStudentGradeReadRepository::class);
        $this->app->bind(TermResultRepositoryInterface::class, EloquentTermResultRepository::class);
        $this->app->bind(TermResultSheetReadRepositoryInterface::class, EloquentTermResultSheetReadRepository::class);
        $this->app->bind(YearResultSheetReadRepositoryInterface::class, EloquentYearResultSheetReadRepository::class);
        $this->app->bind(PortalPublishedResultsReadRepositoryInterface::class, EloquentPortalPublishedResultsReadRepository::class);
        $this->app->bind(ResultPublicationRepositoryInterface::class, EloquentResultPublicationRepository::class);
        $this->app->bind(AnnualResultRepositoryInterface::class, EloquentAnnualResultRepository::class);
        $this->app->bind(GpaResultRepositoryInterface::class, EloquentGpaResultRepository::class);
        $this->app->bind(RankingSnapshotRepositoryInterface::class, EloquentRankingSnapshotRepository::class);
        $this->app->bind(TranscriptRepositoryInterface::class, EloquentTranscriptRepository::class);
        $this->app->bind(ScheduleRepositoryInterface::class, EloquentScheduleRepository::class);
        $this->app->bind(ScheduleExceptionRepositoryInterface::class, EloquentScheduleExceptionRepository::class);
        $this->app->bind(PeriodRepositoryInterface::class, EloquentPeriodRepository::class);
        $this->app->bind(TimetableWorkspaceReadRepositoryInterface::class, EloquentTimetableWorkspaceReadRepository::class);
        // Timetable engine (docs/timetable): projection, configuration, runs, versions, solver port, queue dispatch.
        $this->app->bind(TimetableEngineReadRepositoryInterface::class, EloquentTimetableEngineReadRepository::class);
        $this->app->bind(\App\Application\Timetable\Contracts\HolidayCalendarInterface::class, \App\Infrastructure\Timetable\AcademicHolidayCalendar::class);
        $this->app->bind(\App\Domain\Timetable\Repositories\TeacherElsewhereRepositoryInterface::class, \App\Infrastructure\Persistence\Timetable\EloquentTeacherElsewhereRepository::class);
        $this->app->bind(TimetableConfigurationRepositoryInterface::class, EloquentTimetableConfigurationRepository::class);
        $this->app->bind(\App\Domain\Timetable\Repositories\TimetablePlaceRepositoryInterface::class, \App\Infrastructure\Persistence\Timetable\EloquentTimetablePlaceRepository::class);
        $this->app->bind(GenerationRunRepositoryInterface::class, EloquentGenerationRunRepository::class);
        $this->app->bind(TimetableVersionRepositoryInterface::class, EloquentTimetableVersionRepository::class);
        $this->app->bind(TimetableSolverInterface::class, HeuristicTimetableSolver::class);
        $this->app->bind(TimetableGenerationDispatcher::class, QueuedTimetableGeneration::class);
        $this->app->bind(VocationalCatalogRepositoryInterface::class, EloquentVocationalCatalogRepository::class);
        $this->app->bind(WorkshopRepositoryInterface::class, EloquentWorkshopRepository::class);
        $this->app->bind(WorkshopEquipmentRepositoryInterface::class, EloquentWorkshopEquipmentRepository::class);
        $this->app->bind(PortalScopeRepositoryInterface::class, EloquentPortalScopeRepository::class);
        $this->app->bind(TeacherRepositoryInterface::class, EloquentTeacherRepository::class);
        $this->app->bind(TeachingPlacementCatalogPort::class, EloquentTeachingPlacementCatalogAdapter::class);
        $this->app->bind(CurriculumLineCatalogPort::class, EloquentCurriculumLineCatalogAdapter::class);
        $this->app->bind(TeacherRosterReadRepositoryInterface::class, EloquentTeacherRosterReadRepository::class);
        $this->app->bind(AcademicTitleRepositoryInterface::class, EloquentAcademicTitleRepository::class);
        $this->app->bind(PromotionRepositoryInterface::class, EloquentPromotionRepository::class);
        $this->app->bind(TransferRepositoryInterface::class, EloquentTransferRepository::class);
        $this->app->bind(TransferApprovalHookPort::class, TransferApprovalHookAdapter::class);
        $this->app->bind(ApprovalEntityCompletionHookPort::class, ApprovalEntityCompletionHookAdapter::class);
        $this->app->bind(DocumentRepositoryInterface::class, EloquentDocumentRepository::class);
        $this->app->bind(DocumentObjectStoragePort::class, LocalDocumentObjectStorageAdapter::class);
        $this->app->bind(AuditLogRepositoryInterface::class, EloquentAuditLogRepository::class);
        $this->app->bind(LoginHistoryRepositoryInterface::class, EloquentLoginHistoryRepository::class);
        $this->app->bind(FeeTypeRepositoryInterface::class, EloquentFeeTypeRepository::class);
        $this->app->bind(StudentFeeRepositoryInterface::class, EloquentStudentFeeRepository::class);
        $this->app->bind(PaymentRepositoryInterface::class, EloquentPaymentRepository::class);
        $this->app->bind(FinanceTransactionRepositoryInterface::class, EloquentFinanceTransactionRepository::class);
        $this->app->bind(NotificationTemplateRepositoryInterface::class, EloquentNotificationTemplateRepository::class);
        $this->app->bind(MessageRepositoryInterface::class, EloquentMessageRepository::class);
        $this->app->bind(NotificationJobRepositoryInterface::class, EloquentNotificationJobRepository::class);
        $this->app->bind(OutboundMessagePort::class, LocalOutboundMessageAdapter::class);
        $this->app->bind(ApprovalFlowRepositoryInterface::class, EloquentApprovalFlowRepository::class);
        $this->app->bind(ApprovalRequestRepositoryInterface::class, EloquentApprovalRequestRepository::class);
        $this->app->bind(HrRepositoryInterface::class, EloquentHrRepository::class);
        $this->app->bind(PrerequisiteRepositoryInterface::class, EloquentPrerequisiteRepository::class);
        $this->app->bind(SubjectRepositoryInterface::class, EloquentSubjectRepository::class);
        $this->app->bind(CurriculumRepositoryInterface::class, EloquentCurriculumRepository::class);
        $this->app->bind(SpecializationCatalogPort::class, VocationalSpecializationCatalogAdapter::class);
        $this->app->bind(ActorSchoolRolesPort::class, EloquentActorSchoolRolesAdapter::class);
        $this->app->bind(AcademicYearRepositoryInterface::class, EloquentAcademicYearRepository::class);
        $this->app->bind(GradeLevelRepositoryInterface::class, EloquentGradeLevelRepository::class);
        $this->app->bind(TermRepositoryInterface::class, EloquentTermRepository::class);
        $this->app->bind(HolidayRepositoryInterface::class, EloquentHolidayRepository::class);
        $this->app->bind(\App\Domain\Academic\Repositories\YearEventRepositoryInterface::class, \App\Infrastructure\Persistence\Academic\EloquentYearEventRepository::class);
        $this->app->bind(\App\Application\Academic\Contracts\AcademicYearReadRepositoryInterface::class, \App\Infrastructure\Persistence\Academic\AcademicYearReadRepository::class);
        $this->app->bind(ExamRepositoryInterface::class, EloquentExamRepository::class);
        $this->app->bind(ExamAdministrationAuthorityPort::class, PermissionCatalogExamAuthority::class);
        $this->app->bind(GradeEntryScopePort::class, TeachingAssignmentGradeEntryScope::class);
        $this->app->bind(GradeEntrySheetReadRepositoryInterface::class, EloquentGradeEntrySheetReadRepository::class);
        // «النتائج» section sheet: the section's official marks in one exam, and one mark's history (2026-11-30).
        $this->app->bind(
            \App\Application\Results\Contracts\ResultsSheetMarksReadRepositoryInterface::class,
            \App\Infrastructure\Persistence\Results\EloquentResultsSheetMarksReadRepository::class,
        );
        $this->app->bind(ExamSeatingReadRepositoryInterface::class, EloquentExamSeatingReadRepository::class);
        $this->app->bind(ExamDisplayNamesReadRepositoryInterface::class, EloquentExamDisplayNamesReadRepository::class);
        $this->app->bind(ExamFormLookupsReadRepositoryInterface::class, EloquentExamFormLookupsReadRepository::class);
        $this->app->bind(ExamSessionRosterReadRepositoryInterface::class, EloquentExamSessionRosterReadRepository::class);
        $this->app->bind(ExamTypeRepositoryInterface::class, EloquentExamTypeRepository::class);
        // EXAMIS assessment plans (DEC-062..065).
        $this->app->bind(
            \App\Domain\Exams\Repositories\AssessmentPlanRepositoryInterface::class,
            \App\Infrastructure\Persistence\Exams\EloquentAssessmentPlanRepository::class,
        );
        $this->app->bind(
            \App\Application\Exams\Contracts\AssessmentPlanReadRepositoryInterface::class,
            \App\Infrastructure\Persistence\Exams\EloquentAssessmentPlanReadRepository::class,
        );
        // «النتائج» page settings (owner's request, 2026-12-01: stored, no longer page-only).
        $this->app->bind(\App\Application\Results\Contracts\ResultsPageSettingsRepositoryInterface::class, \App\Infrastructure\Persistence\Results\EloquentResultsPageSettingsRepository::class);
        $this->app->bind(\App\Application\Results\Contracts\ResultsSettingsAuthorityPort::class, \App\Infrastructure\Results\PermissionCatalogResultsSettingsAuthority::class);
        // «نظام الدرجات» (ADR-026): one store for the gradebook, decisions and results; reads; authority; assignments.
        $this->app->singleton(\App\Infrastructure\Persistence\Grading\PostgresGradingStore::class);
        $this->app->bind(\App\Application\Grading\Contracts\GradebookStorePort::class, \App\Infrastructure\Persistence\Grading\PostgresGradingStore::class);
        $this->app->bind(\App\Application\Grading\Contracts\DecisionStorePort::class, \App\Infrastructure\Persistence\Grading\PostgresGradingStore::class);
        $this->app->bind(\App\Application\Grading\Contracts\ResultStorePort::class, \App\Infrastructure\Persistence\Grading\PostgresGradingStore::class);
        $this->app->bind(\App\Application\Grading\Contracts\GradingReadPort::class, \App\Infrastructure\Persistence\Grading\EloquentGradingReadRepository::class);
        // «دخول الطلاب وعرض النتائج» (2026-12-07).
        $this->app->bind(\App\Application\Results\Contracts\StudentSignInReadPort::class, \App\Infrastructure\Persistence\Results\EloquentStudentSignInReadRepository::class);
        // «النتائج» entry sheet on the gradebook's source (DEC-077).
        $this->app->bind(\App\Application\Grading\Contracts\SectionEntryReadPort::class, \App\Infrastructure\Persistence\Grading\EloquentSectionEntryReadRepository::class);
        // The teachers' entry window and access rules stored on «النتائج», enforced by the gradebook (DEC-077, phase 2).
        $this->app->bind(\App\Application\Grading\Contracts\ResultsEntryGatePort::class, \App\Infrastructure\Results\StoredResultsEntryGate::class);
        // Publishing «نظام الدرجات» results to the students (DEC-077, phase 4).
        $this->app->bind(\App\Application\Grading\Contracts\GradingPublicationStorePort::class, \App\Infrastructure\Persistence\Grading\PostgresGradingPublicationStore::class);
        $this->app->bind(\App\Application\Grading\Contracts\GradingAuthorityPort::class, \App\Infrastructure\Grading\PermissionCatalogGradingAuthority::class);
        $this->app->bind(\App\Application\Grading\Contracts\GradingJobDispatcher::class, \App\Infrastructure\Grading\QueuedGradingJobs::class);
        $this->app->bind(\App\Application\Grading\Contracts\GradingStatusStore::class, \App\Infrastructure\Grading\CacheGradingStatusStore::class);
        $this->app->bind(\App\Application\Grading\Contracts\SchemeTemplateStorePort::class, \App\Infrastructure\Persistence\Grading\EloquentSchemeTemplateStore::class);
        $this->app->bind(\App\Application\Grading\Contracts\GradingSettingsStorePort::class, \App\Infrastructure\Persistence\Grading\EloquentGradingSettingsStore::class);
        $this->app->bind(\App\Application\Grading\Contracts\GradingItemTypeStorePort::class, \App\Infrastructure\Persistence\Grading\EloquentGradingItemTypeStore::class);
        $this->app->bind(\App\Application\Grading\Contracts\TeachingAssignmentsPort::class, \App\Infrastructure\Grading\TeachingAssignmentsReader::class);
        $this->app->bind(\App\Application\Grading\Contracts\StudentResultReadPort::class, \App\Infrastructure\Persistence\Grading\EloquentStudentResultReader::class);
        $this->app->bind(\App\Application\Grading\Contracts\StudentProfileReadPort::class, \App\Infrastructure\Persistence\Grading\EloquentStudentProfileReader::class);
        $this->app->bind(ExamTypeWeightVersionRepositoryInterface::class, EloquentExamTypeWeightVersionRepository::class);
        $this->app->bind(GradeListStudentsReadRepositoryInterface::class, EloquentGradeListStudentsReadRepository::class);
        $this->app->bind(StudentRepositoryInterface::class, EloquentStudentRepository::class);
        $this->app->bind(StudentDocumentRepositoryInterface::class, EloquentStudentDocumentRepository::class);
        $this->app->bind(StudentGuardianRepositoryInterface::class, EloquentStudentGuardianRepository::class);
        $this->app->bind(RoomRepositoryInterface::class, EloquentRoomRepository::class);
        $this->app->bind(RoomCatalogueRepositoryInterface::class, EloquentRoomCatalogueRepository::class);
        $this->app->bind(TimetableTestMarkRepositoryInterface::class, EloquentTimetableTestMarkRepository::class);
        // «استيراد Excel»: the engine, its spreadsheet adapter and queue, and the profiles of the owning contexts.
        $this->app->bind(ImportBatchRepositoryInterface::class, EloquentImportBatchRepository::class);
        $this->app->bind(SpreadsheetPort::class, SimpleSpreadsheet::class);
        $this->app->bind(ImportJobDispatcher::class, QueuedImportJobs::class);
        $this->app->bind(ImportProfileRegistry::class, fn ($app): ImportProfileRegistry => new ImportProfileRegistry([
            $app->make(TeacherImportProfile::class),
            $app->make(StructureImportProfile::class),
            $app->make(SubjectImportProfile::class),
            $app->make(StudentImportProfile::class),
        ]));
        $this->app->bind(OrganizationAppearanceRepositoryInterface::class, EloquentOrganizationAppearanceRepository::class);
        // «ترويسة الصفحات»: scoped — the heading is read once per request (shared prop + any page), never across requests.
        $this->app->scoped(\App\Application\Organization\Contracts\PageHeadingStorePort::class, \App\Infrastructure\Persistence\Organization\EloquentPageHeadingStore::class);
        $this->app->bind(\App\Application\Organization\Contracts\PageHeadingAuthorityPort::class, \App\Infrastructure\Organization\PermissionPageHeadingAuthority::class);
        // «البوابات الأكاديمية» (PD-038): settings scoped (read once per request), the registry and devices plain.
        $this->app->scoped(\App\Application\Portal\Contracts\PortalSettingsStorePort::class, \App\Infrastructure\Persistence\Portal\PagePortalSettingsStore::class);
        $this->app->bind(\App\Application\Portal\Contracts\PortalDirectoryPort::class, \App\Infrastructure\Persistence\Portal\PostgresPortalDirectory::class);
        $this->app->bind(\App\Application\Portal\Contracts\PortalDeviceStorePort::class, \App\Infrastructure\Persistence\Portal\PostgresPortalDeviceStore::class);
        // DEC-088: «as the committee's chair» on the committee desk (grading.committee_members, read each time).
        $this->app->bind(\App\Application\Grading\Contracts\CommitteeChairPort::class, \App\Infrastructure\Committee\DbCommitteeChairGate::class);
        $this->app->bind(BranchRepositoryInterface::class, EloquentBranchRepository::class);
        $this->app->bind(BranchStructureRepositoryInterface::class, EloquentBranchStructureRepository::class);
        $this->app->bind(DepartmentRepositoryInterface::class, EloquentDepartmentRepository::class);
        $this->app->bind(SchoolRepositoryInterface::class, EloquentSchoolRepository::class);
        $this->app->bind(DirectorateRepositoryInterface::class, EloquentDirectorateRepository::class);
        $this->app->bind(SchoolRegistryReadRepositoryInterface::class, EloquentSchoolRegistryReadRepository::class);
        $this->app->bind(SchoolMembershipPort::class, EloquentSchoolMembershipAdapter::class);
        $this->app->bind(StudentReadRepositoryInterface::class, EloquentStudentReadRepository::class);
        $this->app->bind(StudentCardReadInterface::class, EloquentStudentCardReadRepository::class);
        $this->app->bind(StudentManagementReadRepositoryInterface::class, EloquentStudentManagementReadRepository::class);
        $this->app->bind(HttpWorkloadReadRepositoryInterface::class, EloquentHttpWorkloadReadRepository::class);
        $this->app->bind(DatabaseHealthPort::class, EloquentDatabaseHealthAdapter::class);
        $this->app->bind(RecommendationReadRepositoryInterface::class, EloquentRecommendationReadRepository::class);
        $this->app->bind(RecommendationCommandPort::class, RecommendationCommandAdapter::class);
        $this->app->bind(DatabaseMonitoringPort::class, PgStatDatabaseMonitoringAdapter::class);
        $this->app->bind(GraduationWriteRepositoryInterface::class, EloquentGraduationWriteRepository::class);
        $this->app->bind(GraduationReadRepositoryInterface::class, EloquentGraduationReadRepository::class);
        $this->app->bind(GraduationAuthorityPort::class, FailClosedGraduationAuthority::class);
        $this->app->bind(AttendanceWriteRepositoryInterface::class, EloquentAttendanceWriteRepository::class);
        $this->app->bind(AttendanceReadRepositoryInterface::class, EloquentAttendanceReadRepository::class);
    }

    public function boot(): void
    {
        // «دخول الطلاب وعرض النتائج» (2026-12-07): every web sign-in (and a known account's failure) in the security audit.
        Event::listen(\Illuminate\Auth\Events\Login::class, [\App\Listeners\Security\RecordSignInAudit::class, 'handleLogin']);
        Event::listen(\Illuminate\Auth\Events\Failed::class, [\App\Listeners\Security\RecordSignInAudit::class, 'handleFailed']);
        Event::listen(StudentEnrolledBridgeEvent::class, RecordStudentEnrolledAudit::class);
        Event::listen(StudentEnrolledBridgeEvent::class, ApplyCurriculumOnStudentEnrolled::class);
        Event::listen(EnrollmentCancelledBridgeEvent::class, RecordEnrollmentCancelledAudit::class);
        Event::listen(EnrollmentPlacementUpdatedBridgeEvent::class, RecordEnrollmentPlacementUpdatedAudit::class);
        Event::listen(EnrollmentPlacementUpdatedBridgeEvent::class, ApplyCurriculumOnEnrollmentPlacementUpdated::class);
    }
}
