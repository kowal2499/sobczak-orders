<?php

namespace App\Tests\Unit\Module\Agreement\ValueObject;

use App\Entity\AgreementLine;
use App\Entity\Production;
use App\Module\Agreement\ReadModel\AgreementLineRM;
use App\Module\Agreement\ReadModel\ProductionRM;
use App\Module\Agreement\ValueObject\AgreementLineStatus;
use App\Module\Agreement\ValueObject\AgreementLineStatusContext;
use PHPUnit\Framework\TestCase;

class AgreementLineStatusContextTest extends TestCase
{
    public function testEntityWithOnlyGhostProductionsHasNoRealProduction(): void
    {
        $line = (new AgreementLine())->setStatus(AgreementLineStatus::WAITING->value);
        $line->addProduction((new Production())->setDepartmentSlug('dpt01')->setIsGhost(true));

        $ctx = AgreementLineStatusContext::fromEntity($line);

        $this->assertSame(AgreementLineStatus::WAITING, $ctx->status);
        $this->assertFalse($ctx->hasRealProduction);
        $this->assertFalse($ctx->isProductionCompleted);
    }

    public function testEntityWithRealProductionAndCompletionDate(): void
    {
        $line = (new AgreementLine())
            ->setStatus(AgreementLineStatus::MANUFACTURING->value)
            ->setProductionCompletionDate(new \DateTime('2026-12-01'));
        $line->addProduction((new Production())->setDepartmentSlug('dpt01')->setIsGhost(true));
        $line->addProduction((new Production())->setDepartmentSlug('dpt02')->setIsGhost(false));

        $ctx = AgreementLineStatusContext::fromEntity($line);

        $this->assertSame(AgreementLineStatus::MANUFACTURING, $ctx->status);
        $this->assertTrue($ctx->hasRealProduction);
        $this->assertTrue($ctx->isProductionCompleted);
    }

    public function testEntityWithoutStatusKeepsNull(): void
    {
        $ctx = AgreementLineStatusContext::fromEntity(new AgreementLine());

        $this->assertNull($ctx->status);
    }

    public function testUnknownStoredValueIsTreatedAsNoStatus(): void
    {
        $ctx = AgreementLineStatusContext::fromEntity((new AgreementLine())->setStatus(0));

        $this->assertNull($ctx->status);
    }

    public function testReadModelWithOnlyGhostProductionsHasNoRealProduction(): void
    {
        $model = new AgreementLineRM(1);
        $model->setStatus(AgreementLineStatus::WAITING->value);
        $model->setProductionEndDate(null);
        $model->setProductions([new ProductionRM('dpt01', isGhost: true)]);

        $ctx = AgreementLineStatusContext::fromReadModel($model);

        $this->assertSame(AgreementLineStatus::WAITING, $ctx->status);
        $this->assertFalse($ctx->hasRealProduction);
        $this->assertFalse($ctx->isProductionCompleted);
    }

    public function testReadModelWithRealProductionAndEndDate(): void
    {
        $model = new AgreementLineRM(1);
        $model->setStatus(AgreementLineStatus::ARCHIVED->value);
        $model->setProductionEndDate(new \DateTime('2026-12-01'));
        $model->setProductions([new ProductionRM('dpt01', id: 7, isGhost: false)]);

        $ctx = AgreementLineStatusContext::fromReadModel($model);

        $this->assertSame(AgreementLineStatus::ARCHIVED, $ctx->status);
        $this->assertTrue($ctx->hasRealProduction);
        $this->assertTrue($ctx->isProductionCompleted);
    }

    public function testArrayRowWithOnlyGhostProductionsHasNoRealProduction(): void
    {
        $ctx = AgreementLineStatusContext::fromReadModelRow([
            'status' => AgreementLineStatus::WAITING->value,
            'productionEndDate' => null,
            'productions' => [['departmentSlug' => 'dpt01', 'isGhost' => true]],
        ]);

        $this->assertSame(AgreementLineStatus::WAITING, $ctx->status);
        $this->assertFalse($ctx->hasRealProduction);
        $this->assertFalse($ctx->isProductionCompleted);
    }

    public function testArrayRowWithRealProductionAndEndDate(): void
    {
        $ctx = AgreementLineStatusContext::fromReadModelRow([
            'status' => AgreementLineStatus::MANUFACTURING->value,
            'productionEndDate' => new \DateTime('2026-12-01'),
            'productions' => [
                ['departmentSlug' => 'dpt01', 'isGhost' => true],
                ['departmentSlug' => 'dpt02', 'isGhost' => false],
            ],
        ]);

        $this->assertSame(AgreementLineStatus::MANUFACTURING, $ctx->status);
        $this->assertTrue($ctx->hasRealProduction);
        $this->assertTrue($ctx->isProductionCompleted);
    }

    public function testArrayRowWithMissingKeysIsAWaitingLineWithoutProduction(): void
    {
        $ctx = AgreementLineStatusContext::fromReadModelRow([]);

        $this->assertNull($ctx->status);
        $this->assertFalse($ctx->hasRealProduction);
        $this->assertFalse($ctx->isProductionCompleted);
    }
}
