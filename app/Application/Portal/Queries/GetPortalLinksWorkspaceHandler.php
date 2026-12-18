<?php

namespace App\Application\Portal\Queries;

use App\Application\Contracts\Query;
use App\Application\Contracts\QueryHandler;
use App\Application\Portal\Contracts\PortalDeviceStorePort;
use App\Application\Portal\Contracts\PortalDirectoryPort;
use App\Application\Portal\Contracts\PortalSettingsStorePort;
use App\Domain\Portal\ValueObjects\PortalKind;
use App\Domain\Portal\ValueObjects\PortalScope;

/**
 * «البوابات الأكاديمية»: the school's portal settings and counts, and (PD-040) the year's placement filters, the counts
 * of the filtered group per portal (holders with an active code under every filter), and one page of the list. Indexed
 * reads, bounded by the school and the year; the links themselves are built by the controller (they are URLs).
 *
 * @implements QueryHandler<GetPortalLinksWorkspaceQuery, array<string, mixed>>
 */
final class GetPortalLinksWorkspaceHandler implements QueryHandler
{
    public function __construct(
        private readonly PortalDirectoryPort $directory,
        private readonly PortalDeviceStorePort $devices,
        private readonly PortalSettingsStorePort $settings,
    ) {}

    /** @return array<string, mixed> */
    public function handle(Query $query): array
    {
        assert($query instanceof GetPortalLinksWorkspaceQuery);
        $scope = $query->scope ?? PortalScope::none();
        $yearId = $this->directory->currentYearId();
        $filters = ['scope' => $scope] + $query->filters;
        $grouped = [];
        $list = ['rows' => [], 'total' => 0];
        if ($yearId !== null) {
            foreach ([PortalKind::Student, PortalKind::Teacher] as $kind) {
                // The card: holders of the group with an active code (the ones the link can admit), under every filter.
                $grouped[$kind->slug()] = $this->directory->people($query->schoolId, $kind, $yearId, ['code' => 'active'] + $filters, 1, 1)['total'];
            }
            $list = $this->directory->people($query->schoolId, $query->listKind, $yearId, $filters, max(1, $query->page), $query->perPage);
        }

        return [
            'school' => $this->directory->school($query->schoolId),
            'settings' => $this->settings->get($query->schoolId)->toArray(),
            'codes' => $this->directory->activeCodeCounts($query->schoolId),
            'devices' => $this->devices->openCounts($query->schoolId),
            // «تجهيز المدرسين للإدخال» (DEC-086): how many coded teachers can enter marks from their portal.
            'teachers' => $this->directory->teacherReadiness($query->schoolId),
            'year_id' => $yearId,
            'lookups' => $yearId === null ? ['branches' => [], 'departments' => [], 'classes' => [], 'sections' => []] : $this->directory->linkFilters($query->schoolId, $yearId),
            'scope_label' => $this->directory->scopeLabel($query->schoolId, $scope),
            'grouped' => $grouped,
            'committee_members' => $yearId === null ? 0 : $this->directory->committeeMemberCount($query->schoolId, $yearId),
            'list' => $list,
        ];
    }
}
