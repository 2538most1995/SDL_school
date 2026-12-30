<?php

namespace App\Domain\Students\Models;

/** Only identity and group fields are needed to read a historical score. */
final readonly class NnetRosterEntry
{
    public function __construct(
        public string $code,
        public int $districtId,
        public int $level,
        public string $groupCode,
        public string $groupName,
        public ?string $citizenId,
        public bool $current,
    ) {}
}
