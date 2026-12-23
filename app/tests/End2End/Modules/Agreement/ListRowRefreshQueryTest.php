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
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The lists refresh one row by repeating their query narrowed to agreementLineId: an empty answer
 * means the line has left the list.
 */
class ListRowRefreshQueryTest extends ApiTestCase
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
     * @return iterable<string, array{string, string}>
     */
    public static function lists(): iterable
    {
        yield 'orders' => ['/agreement-line/rm/orders', 'id'];
        yield 'production' => ['/agreement-line/rm/search', 'agreementLineId'];
    }

    #[DataProvider('lists')]
    public function testShouldReturnOnlyTheLineThatStillMatches(string $url, string $idKey): void
    {
        // Given
        $client = $this->clientForProduction();
        $lineId = $this->makeLine(AgreementLine::STATUS_MANUFACTURING);
        $this->makeLine(AgreementLine::STATUS_MANUFACTURING);

        // When
        $rows = $this->query($client, $url, ['hideArchive' => true, 'agreementLineId' => $lineId]);

        // Then
        $this->assertCount(1, $rows);
        $this->assertSame($lineId, $rows[0][$idKey]);
        $this->assertArrayHasKey('availableStatusTransitions', $rows[0]);
    }

    #[DataProvider('lists')]
    public function testShouldReturnNothingForLineThatLeftTheList(string $url): void
    {
        // Given - archived while the list hides the archive
        $client = $this->clientForProduction();
        $lineId = $this->makeLine(AgreementLine::STATUS_ARCHIVED);

        // When
        $rows = $this->query($client, $url, ['hideArchive' => true, 'agreementLineId' => $lineId]);

        // Then
        $this->assertSame([], $rows);
    }

    public function testShouldRespectStatusScopeOfOrdersPage(): void
    {
        // Given - the trash page, a line restored from it
        $client = $this->clientForProduction();
        $lineId = $this->makeLine(AgreementLine::STATUS_MANUFACTURING);

        // When
        $rows = $this->query($client, '/agreement-line/rm/orders', [
            'status' => AgreementLine::STATUS_DELETED,
            'agreementLineId' => $lineId,
        ]);

        // Then
        $this->assertSame([], $rows);
    }

    private function clientForProduction(): KernelBrowser
    {
        $client = $this->login($this->createUser([], [], [], ['ROLE_PRODUCTION']));
        $client->disableReboot();

        return $client;
    }

    private function makeLine(int $status): int
    {
        $line = $this->chainFactory->make([], ['status' => $status]);
        foreach (DepartmentEnum::getProductionDepartments() as $dept) {
            $this->factory->make(Production::class, [
                'agreementLine' => $line,
                'departmentSlug' => $dept->value,
                'isGhost' => false,
            ]);
        }
        $this->factory->flush();
        $lineId = $line->getId();
        $this->getManager()->clear();

        $this->get(CommandBus::class)->dispatch(new UpdateAgreementLineRM($lineId));
        $this->getManager()->clear();

        return $lineId;
    }

    /**
     * @param array<string, mixed> $search
     * @return array<int, array<string, mixed>>
     */
    private function query(KernelBrowser $client, string $url, array $search): array
    {
        $client->jsonRequest('POST', $url, ['search' => $search]);
        $this->assertSame(200, $client->getResponse()->getStatusCode());

        return json_decode($client->getResponse()->getContent(), true)['data'];
    }
}
