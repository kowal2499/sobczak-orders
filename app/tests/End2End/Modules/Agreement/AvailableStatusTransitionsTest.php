<?php

namespace App\Tests\End2End\Modules\Agreement;

use App\Entity\AgreementLine;
use App\Entity\Production;
use App\Module\Agreement\Command\UpdateAgreementLineRM;
use App\Module\Production\ValueObject\DepartmentEnum;
use App\System\CommandBus;
use App\System\Test\ApiTestCase;
use App\Tests\Utilities\Factory\AgreementLineChainFactory;
use App\Tests\Utilities\Factory\EntityFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

class AvailableStatusTransitionsTest extends ApiTestCase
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

    public function testWaitingLineWithGhostsCanStartProductionOrGoToTrash(): void
    {
        // Given
        $client = $this->clientForProduction();
        [$lineId, $orderNumber] = $this->makeLine(AgreementLine::STATUS_WAITING, ghost: true, completed: false);

        // When
        $row = $this->findRow($client, '/agreement-line/rm/orders', $lineId, $orderNumber, 'id');

        // Then
        $this->assertEqualsCanonicalizing(['start_production', 'to_trash'], $row['availableStatusTransitions']);
    }

    public function testCompletedManufacturingLineOffersWarehouseAndArchiveOnBothLists(): void
    {
        // Given
        $client = $this->clientForProduction();
        [$lineId, $orderNumber] = $this->makeLine(AgreementLine::STATUS_MANUFACTURING, ghost: false, completed: true);
        $expected = ['to_warehouse', 'to_archive', 'to_trash'];

        // When
        $ordersRow = $this->findRow($client, '/agreement-line/rm/orders', $lineId, $orderNumber, 'id');
        $productionRow = $this->findRow($client, '/agreement-line/rm/search', $lineId, $orderNumber, 'agreementLineId');

        // Then
        $this->assertEqualsCanonicalizing($expected, $ordersRow['availableStatusTransitions']);
        $this->assertEqualsCanonicalizing($expected, $productionRow['availableStatusTransitions']);
    }

    public function testManufacturingLineInProgressCanOnlyGoToTrash(): void
    {
        // Given
        $client = $this->clientForProduction();
        [$lineId, $orderNumber] = $this->makeLine(AgreementLine::STATUS_MANUFACTURING, ghost: false, completed: false);

        // When
        $row = $this->findRow($client, '/agreement-line/rm/search', $lineId, $orderNumber, 'agreementLineId');

        // Then
        $this->assertSame(['to_trash'], $row['availableStatusTransitions']);
    }

    public function testTrashedLineCanOnlyBeRestored(): void
    {
        // Given
        $client = $this->clientForProduction();
        [$lineId, $orderNumber] = $this->makeLine(AgreementLine::STATUS_DELETED, ghost: false, completed: true);

        // When
        $row = $this->findRow($client, '/agreement-line/rm/orders', $lineId, $orderNumber, 'id', [
            'status' => AgreementLine::STATUS_DELETED,
        ]);

        // Then
        $this->assertSame(['restore'], $row['availableStatusTransitions']);
    }

    private function clientForProduction(): KernelBrowser
    {
        $client = $this->login($this->createUser([], [], [], ['ROLE_PRODUCTION']));
        $client->disableReboot();

        return $client;
    }

    /**
     * @return array{int, string} line id and order number
     */
    private function makeLine(int $status, bool $ghost, bool $completed): array
    {
        $line = $this->chainFactory->make([], [
            'status' => $status,
            'productionCompletionDate' => $completed ? new \DateTime('-1 day') : null,
        ]);

        foreach (DepartmentEnum::getProductionDepartments() as $dept) {
            $this->factory->make(Production::class, [
                'agreementLine' => $line,
                'departmentSlug' => $dept->value,
                'isGhost' => $ghost,
            ]);
        }
        $this->factory->flush();
        $lineId = $line->getId();
        $orderNumber = (string) $line->getAgreement()->getOrderNumber();
        $this->getManager()->clear();

        $this->get(CommandBus::class)->dispatch(new UpdateAgreementLineRM($lineId));
        $this->getManager()->clear();

        return [$lineId, $orderNumber];
    }

    private function findRow(
        KernelBrowser $client,
        string $url,
        int $lineId,
        string $orderNumber,
        string $idKey,
        array $search = [],
    ): array {
        $client->request(
            'POST',
            $url,
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['search' => $search + ['q' => $orderNumber, 'hideArchive' => false]]),
        );
        $this->assertSame(200, $client->getResponse()->getStatusCode());

        $rows = json_decode($client->getResponse()->getContent(), true)['data'];
        foreach ($rows as $row) {
            if ($row[$idKey] === $lineId) {
                return $row;
            }
        }

        $this->fail("Line $lineId not found on $url");
    }
}
