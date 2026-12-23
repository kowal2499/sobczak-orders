<?php

namespace App\Module\Agreement\Exception;

use App\Module\Agreement\ValueObject\AgreementLineStatus;
use App\Module\Agreement\ValueObject\StatusTransition;

class StatusTransitionNotAllowedException extends \DomainException
{
    public function __construct(
        public readonly ?AgreementLineStatus $from,
        public readonly StatusTransition $transition,
    ) {
        parent::__construct(sprintf(
            'Transition "%s" is not allowed from status %s.',
            $transition->value,
            $from?->name ?? 'none',
        ));
    }
}
