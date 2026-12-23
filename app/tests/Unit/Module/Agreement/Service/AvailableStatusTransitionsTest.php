<?php

namespace App\Tests\Unit\Module\Agreement\Service;

use App\Entity\AgreementLine;
use App\Entity\Production;
use App\Module\Agreement\Service\AgreementLineStatusPolicy;
use App\Module\Agreement\Service\AvailableStatusTransitions;
use App\Module\Agreement\ValueObject\AgreementLineStatus as S;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AvailableStatusTransitionsTest extends TestCase
{
    /**
     * @return iterable<string, array{S, ?bool, bool, string[]}>
     */
    public static function lines(): iterable
    {
        yield 'waiting, no productions' => [S::WAITING, null, false, ['start_production', 'to_trash']];
        yield 'waiting, ghosts only' => [S::WAITING, true, false, ['start_production', 'to_trash']];
        yield 'manufacturing, in progress' => [S::MANUFACTURING, false, false, ['to_trash']];
        yield 'manufacturing, completed' => [S::MANUFACTURING, false, true, ['to_warehouse', 'to_archive', 'to_trash']];
        yield 'warehouse' => [S::WAREHOUSE, false, true, ['to_archive', 'to_trash']];
        yield 'trash' => [S::DELETED, false, true, ['restore']];
    }

    /**
     * @param string[] $expected
     */
    #[DataProvider('lines')]
    public function testEntityGivesTheSameTransitionsAsReadModelRow(
        S $status,
        ?bool $ghost,
        bool $completed,
        array $expected,
    ): void {
        $service = new AvailableStatusTransitions(new AgreementLineStatusPolicy());

        $line = (new AgreementLine())
            ->setStatus($status->value)
            ->setProductionCompletionDate($completed ? new \DateTime('-1 day') : null);
        $row = [
            'status' => $status->value,
            'productions' => [],
            'productionEndDate' => $completed ? '2026-12-01 10:00:00' : null,
        ];
        if ($ghost !== null) {
            $line->addProduction((new Production())->setDepartmentSlug('dpt01')->setIsGhost($ghost));
            $row['productions'][] = ['departmentSlug' => 'dpt01', 'isGhost' => $ghost];
        }

        $this->assertEqualsCanonicalizing($expected, $service->forEntity($line));
        $this->assertEqualsCanonicalizing($service->forReadModelRow($row), $service->forEntity($line));
    }
}
