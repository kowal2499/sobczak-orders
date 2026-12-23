<?php

namespace App\Module\Agreement\Service;

use App\Module\Agreement\Exception\StatusTransitionNotAllowedException;
use App\Module\Agreement\ValueObject\AgreementLineStatus as S;
use App\Module\Agreement\ValueObject\AgreementLineStatusContext;
use App\Module\Agreement\ValueObject\StatusTransition as T;

/**
 * Single source of the AgreementLine status rules, see spec/agreement-line-status.md.
 * Grants are deliberately not checked here - only whether the line itself permits the move.
 */
class AgreementLineStatusPolicy
{
    /**
     * @return T[]
     */
    public function availableTransitions(AgreementLineStatusContext $ctx): array
    {
        return array_values(array_filter(
            T::cases(),
            fn (T $transition) => $this->isAllowed($ctx, $transition)
        ));
    }

    public function assertAllowed(AgreementLineStatusContext $ctx, T $transition): void
    {
        if (!$this->isAllowed($ctx, $transition)) {
            throw new StatusTransitionNotAllowedException($ctx->status, $transition);
        }
    }

    public function restoreTarget(AgreementLineStatusContext $ctx): S
    {
        $this->assertAllowed($ctx, T::RESTORE);

        return $ctx->hasRealProduction ? S::MANUFACTURING : S::WAITING;
    }

    private function isAllowed(AgreementLineStatusContext $ctx, T $transition): bool
    {
        // legacy lines without a status behave as waiting, which is what the UI has always assumed
        $status = $ctx->status ?? S::WAITING;

        return match ($transition) {
            T::START_PRODUCTION => $status === S::WAITING && !$ctx->hasRealProduction,
            T::TO_WAREHOUSE => $status === S::ARCHIVED
                || ($status === S::MANUFACTURING && $ctx->isProductionCompleted),
            T::TO_ARCHIVE => $status === S::WAREHOUSE
                || ($status === S::MANUFACTURING && $ctx->isProductionCompleted),
            T::TO_TRASH => $status !== S::DELETED,
            T::RESTORE => $status === S::DELETED,
        };
    }
}
