<?php

namespace App\Module\WorkConfiguration\Command;

use App\Module\WorkConfiguration\Service\OnTimeToleranceProvider;
use Symfony\Component\Validator\Constraints as Assert;

class SaveOnTimeToleranceCommand
{
    public function __construct(
        #[Assert\NotNull]
        #[Assert\Range(min: 0, max: OnTimeToleranceProvider::MAX_TOLERANCE_DAYS)]
        public readonly int $toleranceDays,
    ) {
    }
}
