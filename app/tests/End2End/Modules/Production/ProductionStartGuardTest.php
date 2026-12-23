<?php

namespace App\Tests\End2End\Modules\Production;

use App\Entity\AgreementLine;
use App\Entity\Production;
use App\Module\Agreement\ValueObject\AgreementLineStatus;
use App\System\Test\ApiTestCase;
use App\Tests\Utilities\Factory\AgreementLineChainFactory;
use App\Tests\Utilities\Factory\EntityFactory;
use PHPUnit\Framework\Attributes\DataProvider;

class ProductionStartGuardTest extends ApiTestCase
{
    private AgreementLineChainFactory $chainFactory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->getManager()->beginTransaction();
        $this->chainFactory = new AgreementLineChainFactory(new EntityFactory($this->getManager()));
    }

    protected function tearDown(): void
    {
        $this->getManager()->rollback();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{AgreementLineStatus}>
     */
    public static function closedStatuses(): iterable
    {
        yield 'trash' => [AgreementLineStatus::DELETED];
        yield 'archive' => [AgreementLineStatus::ARCHIVED];
        yield 'warehouse' => [AgreementLineStatus::WAREHOUSE];
    }

    #[DataProvider('closedStatuses')]
    public function testShouldNotStartProductionOfClosedLine(AgreementLineStatus $status): void
    {
        // Given
        $client = $this->login($this->createUser([], [], ['production.start']));
        $lineId = $this->chainFactory->make([], ['status' => $status->value])->getId();
        $this->getManager()->clear();

        // When
        $client->request('POST', '/production/start/' . $lineId);

        // Then
        $this->assertSame(422, $client->getResponse()->getStatusCode());
        $this->getManager()->clear();
        $line = $this->getManager()->find(AgreementLine::class, $lineId);
        $this->assertSame($status->value, $line->getStatus());
        $this->assertCount(0, $line->getProductions());
    }

    public function testShouldStillStartProductionOfLineWithOnlyGhosts(): void
    {
        // Given
        $client = $this->login($this->createUser([], [], ['production.start']));
        $line = $this->chainFactory->make([], ['status' => AgreementLineStatus::WAITING->value]);
        $ghost = (new Production())
            ->setAgreementLine($line)
            ->setDepartmentSlug('dpt01')
            ->setTitle('Klejenie')
            ->setIsGhost(true)
            ->setStatus('0')
            ->setCreatedAt(new \DateTime())
            ->setUpdatedAt(new \DateTime());
        $this->getManager()->persist($ghost);
        $this->getManager()->flush();
        $lineId = $line->getId();
        $this->getManager()->clear();

        // When
        $client->request('POST', '/production/start/' . $lineId);

        // Then
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->getManager()->clear();
        $this->assertSame(
            AgreementLineStatus::MANUFACTURING->value,
            $this->getManager()->find(AgreementLine::class, $lineId)->getStatus(),
        );
    }

    public function testShouldRequireProductionStartGrant(): void
    {
        // Given - the legacy role alone no longer opens production start
        $client = $this->login($this->createUser([], [], [], ['ROLE_PRODUCTION']));
        $lineId = $this->chainFactory->make([], ['status' => AgreementLineStatus::WAITING->value])->getId();
        $this->getManager()->clear();

        // When
        $client->request('POST', '/production/start/' . $lineId);

        // Then
        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }
}
