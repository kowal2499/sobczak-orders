<?php

namespace App\Module\Agreement\ValueObject;

use App\Entity\AgreementLine;
use App\Entity\Production;
use App\Module\Agreement\ReadModel\AgreementLineRM;
use App\Module\Agreement\ReadModel\ProductionRM;

final class AgreementLineStatusContext
{
    /**
     * $status is null for legacy lines stored without a status or with a value outside the enum.
     */
    public function __construct(
        public readonly ?AgreementLineStatus $status,
        public readonly bool $hasRealProduction,
        public readonly bool $isProductionCompleted,
    ) {
    }

    public static function fromEntity(AgreementLine $line): self
    {
        return new self(
            self::statusOf($line->getStatus()),
            $line->getProductions()->exists(fn ($key, Production $p) => !$p->isGhost()),
            null !== $line->getProductionCompletionDate(),
        );
    }

    public static function fromReadModel(AgreementLineRM $model): self
    {
        $real = array_filter($model->getProductions(), fn (ProductionRM $p) => !$p->isGhost());

        return new self(
            self::statusOf($model->getStatus()),
            [] !== $real,
            null !== $model->getProductionEndDate(),
        );
    }

    /**
     * For read model rows hydrated as arrays, where productions are plain JSON arrays.
     *
     * @param array<string, mixed> $row
     */
    public static function fromReadModelRow(array $row): self
    {
        $real = array_filter($row['productions'] ?? [], fn (array $p) => !($p['isGhost'] ?? false));

        return new self(
            self::statusOf($row['status'] ?? null),
            [] !== $real,
            null !== ($row['productionEndDate'] ?? null),
        );
    }

    private static function statusOf(?int $value): ?AgreementLineStatus
    {
        return null === $value ? null : AgreementLineStatus::tryFrom($value);
    }
}
