<?php

namespace App\Tests\End2End\Modules\AgreementLine;

use App\Entity\AgreementLine;
use App\Entity\Production;
use App\Module\Agreement\ValueObject\AgreementLineStatus;
use App\System\Test\ApiTestCase;
use App\Tests\Utilities\Factory\AgreementLineChainFactory;
use App\Tests\Utilities\Factory\EntityFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The order panel keeps the line it loaded, so "Save" after starting production elsewhere
 * sends the productions as they were before the start.
 */
class StalePanelSaveTest extends ApiTestCase
{
    private const DEPARTMENTS = ['dpt01', 'dpt02', 'dpt03', 'dpt04', 'dpt05'];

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

    public function testStaleSaveShouldKeepScheduleOfLineStartedFromGhosts(): void
    {
        // Given - a waiting line with forecast productions, open in the panel
        $client = $this->givenClient();
        $line = $this->chainFactory->make([], ['status' => AgreementLineStatus::WAITING->value]);
        foreach (self::DEPARTMENTS as $slug) {
            $this->factory->make(Production::class, [
                'agreementLine' => $line,
                'departmentSlug' => $slug,
                'title' => $slug,
                'status' => '0',
                'isGhost' => true,
                'dateStart' => new \DateTime('2026-04-01 08:00:00'),
                'dateEnd' => new \DateTime('2026-04-05 16:00:00'),
            ]);
        }
        $this->getManager()->flush();
        $lineId = $line->getId();
        $this->getManager()->clear();
        $panel = $this->loadPanel($client, $lineId);

        // When - production is started, then the panel saves what it loaded
        $this->startProduction($client, $lineId);
        $client->jsonRequest('PUT', '/agreement_line/update/' . $lineId, $this->panelSavePayload($panel));

        // Then
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertScheduleKept($lineId);
    }

    public function testStaleSaveShouldKeepProductionsOfLineStartedWithoutGhosts(): void
    {
        // Given - a waiting line without any productions, open in the panel
        $client = $this->givenClient();
        $line = $this->chainFactory->make([], ['status' => AgreementLineStatus::WAITING->value]);
        $this->getManager()->flush();
        $lineId = $line->getId();
        $this->getManager()->clear();
        $panel = $this->loadPanel($client, $lineId);

        // When
        $this->startProduction($client, $lineId);
        $client->jsonRequest('PUT', '/agreement_line/update/' . $lineId, $this->panelSavePayload($panel));

        // Then
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertScheduleKept($lineId);
    }

    private function givenClient(): KernelBrowser
    {
        return $this->login($this->createUser([], [], ['production.start'], ['ROLE_PRODUCTION']));
    }

    /**
     * @return array<string, mixed>
     */
    private function loadPanel(KernelBrowser $client, int $lineId): array
    {
        $client->jsonRequest('POST', '/api/agreement-line/fetch', ['search' => ['agreementLineId' => $lineId]]);
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $data = json_decode($client->getResponse()->getContent(), true)['data'];
        $this->assertCount(1, $data);

        return $data[0];
    }

    private function startProduction(KernelBrowser $client, int $lineId): void
    {
        $schedule = array_map(fn (string $slug) => [
            'department' => $slug,
            'dateStart' => '2026-05-10 08:00:00',
            'dateEnd' => '2026-05-15 16:00:00',
        ], self::DEPARTMENTS);

        $client->jsonRequest('POST', '/production/start/' . $lineId, ['schedule' => $schedule]);
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->getManager()->clear();
    }

    /**
     * Mirrors SingleOrder.save().
     *
     * @param array<string, mixed> $panel
     * @return array<string, mixed>
     */
    private function panelSavePayload(array $panel): array
    {
        $productions = array_values(array_filter(
            $panel['productions'],
            fn (array $task) => $task['departmentSlug'] !== 'custom_task'
        ));

        return [
            'status' => $panel['status'],
            'confirmedDate' => $panel['confirmedDate'],
            'description' => $panel['description'],
            'factor' => $panel['factor'],
            'productions' => array_map(fn (array $task) => [
                ...$task,
                'statusLogs' => array_map(
                    fn (array $log) => [...$log, 'user' => $log['user']['id'] ?? null],
                    $task['statusLogs'] ?? []
                ),
            ], $productions),
            'tags' => array_map(fn (array $tag) => $tag['tagDefinition']['slug'], $panel['tags'] ?? []),
        ];
    }

    private function assertScheduleKept(int $lineId): void
    {
        $this->getManager()->clear();
        $line = $this->getManager()->find(AgreementLine::class, $lineId);
        $productions = [];
        foreach ($line->getProductions() as $production) {
            if (in_array($production->getDepartmentSlug(), self::DEPARTMENTS, true)) {
                $productions[$production->getDepartmentSlug()] = $production;
            }
        }

        $this->assertCount(count(self::DEPARTMENTS), $productions);
        foreach ($productions as $slug => $production) {
            $this->assertFalse($production->isGhost(), $slug);
            $this->assertSame('2026-05-10 08:00:00', $production->getDateStart()->format('Y-m-d H:i:s'), $slug);
            $this->assertSame('2026-05-15 16:00:00', $production->getDateEnd()->format('Y-m-d H:i:s'), $slug);
        }
        $this->assertSame(AgreementLineStatus::MANUFACTURING->value, $line->getStatus());
    }
}
