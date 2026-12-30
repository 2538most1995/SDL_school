<?php

namespace App\Domain\Students\Repositories;

use App\Domain\Students\Models\NnetRosterEntry;

interface NnetRosterRepository
{
    /** @return list<NnetRosterEntry> All levels from the district's latest successful batch. */
    public function nnetReportRoster(int $districtId): array;
}
