<?php

namespace App\Tests\End2End\Modules\Agreement;

use App\Entity\AgreementLine;
use App\Entity\Production;
use App\Module\ActivityLog\Repository\ActivityLogRepository;
use App\Module\Agreement\ActivityLog\AgreementActivityLogType;
use App\Module\Agreement\ReadModel\AgreementLineRM;
use App\Module\Agreement\ValueObject\AgreementLineStatus;
use App\System\Test\ApiTestCase;
use App\Tests\Utilities\Factory\AgreementLineChainFactory;
use App\Tests\Utilities\Factory\EntityFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

class ChangeAgreementLineStatusTest extends ApiTestCase
{
    private AgreementLineChainFactory $chainFactory;
    private ActivityLogRepository $activityLogRepository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->getManager()->beginTransaction();
        $this->chainFactory = new AgreementLineChainFactory(new EntityFactory($this->getManager()));
        $this->activityLogRepository = $this->get(ActivityLogRepository::class);
    }

    protected function tearDown(): void
    {
        $this->getManager()->rollback();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{AgreementLineStatus, bool, bool, string, AgreementLineStatus, AgreementActivityLogType}>
     */
    public static function allowedTransitions(): iterable
    {
        yield 'manufacturing -> warehouse' => [
            AgreementLineStatus::MANUFACTURING, true, true, 'to_warehouse',
            AgreementLineStatus::WAREHOUSE, AgreementActivityLogType::AGREEMENT_LINE_SENT_TO_WAREHOUSE,
        ];
        yield 'manufacturing -> archive' => [
            AgreementLineStatus::MANUFACTURING, true, true, 'to_archive',
            AgreementLineStatus::ARCHIVED, AgreementActivityLogType::AGREEMENT_LINE_ARCHIVED,
        ];
        yield 'warehouse -> archive' => [
            AgreementLineStatus::WAREHOUSE, true, true, 'to_archive',
            AgreementLineStatus::ARCHIVED, AgreementActivityLogType::AGREEMENT_LINE_ARCHIVED,
        ];
        yield 'archive -> warehouse' => [
            AgreementLineStatus::ARCHIVED, true, true, 'to_warehouse',
            AgreementLineStatus::WAREHOUSE, AgreementActivityLogType::AGREEMENT_LINE_SENT_TO_WAREHOUSE,
        ];
        yield 'waiting -> trash' => [
            AgreementLineStatus::WAITING, false, false, 'to_trash',
            AgreementLineStatus::DELETED, AgreementActivityLogType::AGREEMENT_LINE_DELETED,
        ];
        yield 'trash -> restore with production' => [
            AgreementLineStatus::DELETED, true, false, 'restore',
            AgreementLineStatus::MANUFACTURING, AgreementActivityLogType::AGREEMENT_LINE_RESTORED,
        ];
        yield 'trash -> restore without production' => [
            AgreementLineStatus::DELETED, false, false, 'restore',
            AgreementLineStatus::WAITING, AgreementActivityLogType::AGREEMENT_LINE_RESTORED,
        ];
    }

    #[DataProvider('allowedTransitions')]
    public function testShouldChangeStatusLogItAndRefreshReadModel(
        AgreementLineStatus $from,
        bool $hasProduction,
        bool $completed,
        string $transition,
        AgreementLineStatus $expected,
        AgreementActivityLogType $expectedLog,
    ): void {
        // Given
        $user = $this->createUser([], [], ['order.status:' . $this->optionOf($transition)]);
        $client = $this->login($user);
        $lineId = $this->makeLine($from, $hasProduction, $completed);

        // When
        $this->requestTransition($client, $lineId, $transition);

        // Then
        $this->assertSame(200, $client->getResponse()->getStatusCode(), $client->getResponse()->getContent());
        $this->getManager()->clear();

        $line = $this->getManager()->find(AgreementLine::class, $lineId);
        $this->assertSame($expected->value, $line->getStatus());

        $model = $this->getManager()->find(AgreementLineRM::class, $lineId);
        $this->assertSame($expected->value, $model?->getStatus(), 'Read model should follow the new status');

        $logs = $this->activityLogRepository->findBy(['type' => $expectedLog->value]);
        $this->assertCount(1, $logs);
        $this->assertSame($user->getId(), $logs[0]->getUser()?->getId());
    }

    public function testShouldRejectTransitionTheLineDoesNotAllow(): void
    {
        // Given - production is not finished yet
        $client = $this->login($this->createUser([], [], ['order.status:warehouse']));
        $lineId = $this->makeLine(AgreementLineStatus::MANUFACTURING, true, false);

        // When
        $this->requestTransition($client, $lineId, 'to_warehouse');

        // Then
        $this->assertSame(422, $client->getResponse()->getStatusCode());
        $this->getManager()->clear();
        $this->assertSame(
            AgreementLineStatus::MANUFACTURING->value,
            $this->getManager()->find(AgreementLine::class, $lineId)->getStatus(),
        );
        $this->assertCount(0, $this->activityLogRepository->findBy([
            'type' => AgreementActivityLogType::AGREEMENT_LINE_SENT_TO_WAREHOUSE->value,
        ]));
    }

    public function testShouldDenyTransitionWithoutItsGrant(): void
    {
        // Given - the legacy role alone no longer opens the action
        $client = $this->login($this->createUser([], [], ['order.status:archive'], ['ROLE_PRODUCTION']));
        $lineId = $this->makeLine(AgreementLineStatus::MANUFACTURING, true, true);

        // When
        $this->requestTransition($client, $lineId, 'to_warehouse');

        // Then
        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidTransitions(): iterable
    {
        yield 'unknown action' => ['to_moon'];
        yield 'production start goes through its own endpoint' => ['start_production'];
        yield 'missing action' => [null];
    }

    #[DataProvider('invalidTransitions')]
    public function testShouldRejectInvalidTransition(mixed $transition): void
    {
        // Given
        $client = $this->login($this->createUser([], [], ['authorization.admin']));
        $lineId = $this->makeLine(AgreementLineStatus::WAITING, false, false);

        // When
        $this->requestTransition($client, $lineId, $transition);

        // Then
        $this->assertSame(400, $client->getResponse()->getStatusCode());
    }

    /**
     * @return iterable<string, array{int, AgreementLineStatus, bool, bool, AgreementLineStatus}>
     */
    public static function legacyStatusIds(): iterable
    {
        yield 'warehouse' => [15, AgreementLineStatus::MANUFACTURING, true, true, AgreementLineStatus::WAREHOUSE];
        yield 'archive' => [20, AgreementLineStatus::WAREHOUSE, true, true, AgreementLineStatus::ARCHIVED];
        yield 'trash' => [25, AgreementLineStatus::WAITING, false, false, AgreementLineStatus::DELETED];
        yield 'restore sent as waiting' => [5, AgreementLineStatus::DELETED, false, false, AgreementLineStatus::WAITING];
        yield 'restore sent as manufacturing' => [
            10, AgreementLineStatus::DELETED, true, false, AgreementLineStatus::MANUFACTURING,
        ];
    }

    #[DataProvider('legacyStatusIds')]
    public function testLegacyEndpointDelegatesToThePolicy(
        int $statusId,
        AgreementLineStatus $from,
        bool $hasProduction,
        bool $completed,
        AgreementLineStatus $expected,
    ): void {
        // Given
        $client = $this->login($this->createUser([], [], ['authorization.admin']));
        $lineId = $this->makeLine($from, $hasProduction, $completed);

        // When
        $client->request('POST', '/agreement_line/archive/' . $lineId . '/' . $statusId);

        // Then
        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->getManager()->clear();
        $this->assertSame($expected->value, $this->getManager()->find(AgreementLine::class, $lineId)->getStatus());
    }

    public function testLegacyEndpointRejectsStatusOutsideTheTable(): void
    {
        // Given
        $client = $this->login($this->createUser([], [], ['authorization.admin']));
        $lineId = $this->makeLine(AgreementLineStatus::WAITING, false, false);

        // When
        $client->request('POST', '/agreement_line/archive/' . $lineId . '/7');

        // Then
        $this->assertSame(400, $client->getResponse()->getStatusCode());
        $this->getManager()->clear();
        $this->assertSame(
            AgreementLineStatus::WAITING->value,
            $this->getManager()->find(AgreementLine::class, $lineId)->getStatus(),
        );
    }

    public function testLegacyEndpointRejectsTransitionTheLineDoesNotAllow(): void
    {
        // Given - a waiting line cannot go straight to the archive
        $client = $this->login($this->createUser([], [], ['authorization.admin']));
        $lineId = $this->makeLine(AgreementLineStatus::WAITING, false, false);

        // When
        $client->request('POST', '/agreement_line/archive/' . $lineId . '/' . AgreementLineStatus::ARCHIVED->value);

        // Then
        $this->assertSame(422, $client->getResponse()->getStatusCode());
    }

    private function makeLine(AgreementLineStatus $status, bool $hasProduction, bool $completed): int
    {
        $line = $this->chainFactory->make([], [
            'status' => $status->value,
            'productionCompletionDate' => $completed ? new \DateTime('-1 day') : null,
        ]);

        if ($hasProduction) {
            $production = (new Production())
                ->setAgreementLine($line)
                ->setDepartmentSlug('dpt01')
                ->setTitle('Klejenie')
                ->setIsGhost(false)
                ->setStatus($completed ? '3' : '0')
                ->setCreatedAt(new \DateTime())
                ->setUpdatedAt(new \DateTime());
            $this->getManager()->persist($production);
            $this->getManager()->flush();
        }

        $lineId = $line->getId();
        $this->getManager()->clear();

        return $lineId;
    }

    private function requestTransition(KernelBrowser $client, int $lineId, mixed $transition): void
    {
        $client->request(
            'POST',
            '/agreement-line/' . $lineId . '/status',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(null === $transition ? [] : ['transition' => $transition]),
        );
    }

    private function optionOf(string $transition): string
    {
        return match ($transition) {
            'to_warehouse' => 'warehouse',
            'to_archive' => 'archive',
            'to_trash' => 'trash',
            'restore' => 'restore',
        };
    }
}
