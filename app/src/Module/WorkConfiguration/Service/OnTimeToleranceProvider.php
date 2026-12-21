<?php

namespace App\Module\WorkConfiguration\Service;

use App\Module\WorkConfiguration\Repository\OnTimeToleranceRepository;

/**
 * Jedyne źródło widełek terminowości obowiązujących dla rozliczeń: miernik pulpitu, historia
 * mierników i rozliczenie premii biorą wartość stąd. Suwak na pulpicie nadpisuje ją tylko na podgląd.
 */
class OnTimeToleranceProvider
{
    public const DEFAULT_TOLERANCE_DAYS = 5;
    public const MAX_TOLERANCE_DAYS = 30;

    public function __construct(
        private readonly OnTimeToleranceRepository $repository,
    ) {
    }

    public function current(): int
    {
        return $this->repository->findCurrent()?->getToleranceDays() ?? self::DEFAULT_TOLERANCE_DAYS;
    }
}
