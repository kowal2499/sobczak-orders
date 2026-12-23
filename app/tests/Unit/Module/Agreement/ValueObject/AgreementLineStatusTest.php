<?php

namespace App\Tests\Unit\Module\Agreement\ValueObject;

use App\Entity\AgreementLine;
use App\Module\Agreement\ValueObject\AgreementLineStatus;
use PHPUnit\Framework\TestCase;

class AgreementLineStatusTest extends TestCase
{
    public function testValuesMatchStoredIntegers(): void
    {
        $this->assertSame(5, AgreementLineStatus::WAITING->value);
        $this->assertSame(10, AgreementLineStatus::MANUFACTURING->value);
        $this->assertSame(15, AgreementLineStatus::WAREHOUSE->value);
        $this->assertSame(20, AgreementLineStatus::ARCHIVED->value);
        $this->assertSame(25, AgreementLineStatus::DELETED->value);
    }

    public function testEntityConstantsAliasTheEnum(): void
    {
        $this->assertSame(AgreementLineStatus::WAITING->value, AgreementLine::STATUS_WAITING);
        $this->assertSame(AgreementLineStatus::MANUFACTURING->value, AgreementLine::STATUS_MANUFACTURING);
        $this->assertSame(AgreementLineStatus::WAREHOUSE->value, AgreementLine::STATUS_WAREHOUSE);
        $this->assertSame(AgreementLineStatus::ARCHIVED->value, AgreementLine::STATUS_ARCHIVED);
        $this->assertSame(AgreementLineStatus::DELETED->value, AgreementLine::STATUS_DELETED);
    }

    public function testLabelsMatchLegacyStatusList(): void
    {
        $this->assertSame([
            5 => 'Oczekujące',
            10 => 'W realizacji',
            15 => 'Magazyn',
            20 => 'Archiwum',
            25 => 'Kosz',
        ], AgreementLine::getStatuses());

        foreach (AgreementLineStatus::cases() as $status) {
            $this->assertSame(AgreementLine::getStatuses()[$status->value], $status->label());
        }
    }

    public function testActiveStatusesAreWaitingAndManufacturing(): void
    {
        $this->assertSame([5, 10], AgreementLineStatus::activeValues());
    }

    public function testArchiveFilterHidesWarehouseArchivedAndDeleted(): void
    {
        $this->assertSame([25, 20, 15], AgreementLineStatus::hiddenByArchiveFilterValues());
    }

    public function testOnlyWarehouseAndArchivedAreFinished(): void
    {
        $finished = array_filter(AgreementLineStatus::cases(), fn (AgreementLineStatus $s) => $s->isFinished());

        $this->assertSame(
            [AgreementLineStatus::WAREHOUSE, AgreementLineStatus::ARCHIVED],
            array_values($finished)
        );
    }
}
