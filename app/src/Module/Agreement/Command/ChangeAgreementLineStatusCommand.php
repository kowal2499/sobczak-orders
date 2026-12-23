<?php

namespace App\Module\Agreement\Command;

use App\Module\Agreement\ValueObject\StatusTransition;
use Symfony\Component\Validator\Constraints as Assert;

final class ChangeAgreementLineStatusCommand
{
    public function __construct(
        #[Assert\Positive]
        public readonly int $agreementLineId,
        public readonly StatusTransition $transition,
    ) {
    }
}
