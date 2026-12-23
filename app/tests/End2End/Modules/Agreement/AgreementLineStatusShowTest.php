<?php

namespace App\Tests\End2End\Modules\Agreement;

use App\Entity\Production;
use App\Module\Agreement\ValueObject\AgreementLineStatus;
use App\Module\Production\ValueObject\DepartmentEnum;
use App\System\Test\ApiTestCase;
use App\Tests\Utilities\Factory\AgreementLineChainFactory;
use App\Tests\Utilities\Factory\EntityFactory;
use PHPUnit\Framework\Attributes\DataProvider;

class AgreementLineStatusShowTest extends ApiTestCase
{
    private EntityFactory $factory;
    private AgreementLineChainFactory $chainFactory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->getManager()->beginTransaction();
        $this->factory = new EntityFactory($this->getManager());
        $this->chainFactory = new AgreementLineChainFactory($this->factory);
    }

    protected function tearDown(): void
    {
        $this->getManager()->rollback();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{AgreementLineStatus, ?bool, bool, string[]}>
     */
    public static function lines(): iterable
    {
        yield 'waiting with ghosts' => [AgreementLineStatus::WAITING, true, false, ['start_production', 'to_trash']];
        yield 'manufacturing in progress' => [AgreementLineStatus::MANUFACTURING, false, false, ['to_trash']];
        yield 'manufacturing completed' => [
            AgreementLineStatus::MANUFACTURING,
            false,
            true,
            ['to_warehouse', 'to_archive', 'to_trash'],
        ];
        yield 'trash' => [AgreementLineStatus::DELETED, false, true, ['restore']];
    }

    /**
     * @param string[] $expected
     */
    #[DataProvider('lines')]
    public function testShouldReturnStatusAndAvailableTransitions(
        AgreementLineStatus $status,
        ?bool $ghost,
        bool $completed,
        array $expected,
    ): void {
        // Given
        $client = $this->login($this->createUser([], [], ['production.panel']));
        $lineId = $this->makeLine($status, $ghost, $completed);

        // When
        $client->request('GET', '/agreement-line/' . $lineId . '/status');

        // Then
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $body = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame($status->value, $body['status']);
        $this->assertEqualsCanonicalizing($expected, $body['availableStatusTransitions']);
    }

    public function testShouldRequireProductionPanelGrant(): void
    {
        // Given
        $client = $this->login($this->createUser([], [], [], ['ROLE_PRODUCTION']));
        $lineId = $this->makeLine(AgreementLineStatus::MANUFACTURING, false, false);

        // When
        $client->request('GET', '/agreement-line/' . $lineId . '/status');

        // Then
        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    private function makeLine(AgreementLineStatus $status, ?bool $ghost, bool $completed): int
    {
        $line = $this->chainFactory->make([], [
            'status' => $status->value,
            'productionCompletionDate' => $completed ? new \DateTime('-1 day') : null,
        ]);
        if ($ghost !== null) {
            foreach (DepartmentEnum::getProductionDepartments() as $dept) {
                $this->factory->make(Production::class, [
                    'agreementLine' => $line,
                    'departmentSlug' => $dept->value,
                    'isGhost' => $ghost,
                ]);
            }
        }
        $this->factory->flush();
        $lineId = $line->getId();
        $this->getManager()->clear();

        return $lineId;
    }
}
