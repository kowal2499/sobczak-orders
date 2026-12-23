<?php

namespace App\Module\Agreement\Service;

use App\Entity\AgreementLine;
use App\Module\Agreement\ValueObject\AgreementLineStatusContext;
use App\Module\Agreement\ValueObject\StatusTransition;

/**
 * Lets the lists and the order panel show only the status actions the line permits, without the
 * front repeating the rules. Grants are checked by the front separately, as they are by the endpoint.
 */
class AvailableStatusTransitions
{
    public function __construct(private readonly AgreementLineStatusPolicy $policy)
    {
    }

    /**
     * @param array<string, mixed> $row
     * @return string[]
     */
    public function forReadModelRow(array $row): array
    {
        return $this->values(AgreementLineStatusContext::fromReadModelRow($row));
    }

    /**
     * @return string[]
     */
    public function forEntity(AgreementLine $line): array
    {
        return $this->values(AgreementLineStatusContext::fromEntity($line));
    }

    /**
     * @return string[]
     */
    private function values(AgreementLineStatusContext $context): array
    {
        return array_map(
            fn (StatusTransition $transition) => $transition->value,
            $this->policy->availableTransitions($context)
        );
    }
}
