<?php

namespace App\Tests\End2End\Modules\WorkConfiguration;

use App\Module\ActivityLog\Entity\ActivityLog;
use App\Module\WorkConfiguration\Entity\OnTimeTolerance;
use App\Module\WorkConfiguration\Service\OnTimeToleranceProvider;
use App\System\Test\ApiTestCase;

class OnTimeToleranceControllerTest extends ApiTestCase
{
    private const URL = '/work-configuration/on-time-tolerance';
    private const GRANT = 'work-configuration.on-time-tolerance';

    protected function setUp(): void
    {
        parent::setUp();
        $this->getManager()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->getManager()->rollback();
        parent::tearDown();
    }

    public function testShouldReturnDefaultWhenNothingSaved(): void
    {
        // Given
        $client = $this->login($this->createUser());

        // When
        $client->request('GET', self::URL);

        // Then
        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $body = $this->responseBody($client);
        $this->assertSame(OnTimeToleranceProvider::DEFAULT_TOLERANCE_DAYS, $body['toleranceDays']);
        $this->assertSame(OnTimeToleranceProvider::DEFAULT_TOLERANCE_DAYS, $body['defaultToleranceDays']);
        $this->assertSame(OnTimeToleranceProvider::MAX_TOLERANCE_DAYS, $body['maxToleranceDays']);
    }

    public function testShouldSaveToleranceAndLogTheChange(): void
    {
        // Given
        $client = $this->login($this->createUser([], [], [self::GRANT]));

        // When
        $this->put($client, ['toleranceDays' => 0]);

        // Then
        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSame(0, $this->responseBody($client)['toleranceDays']);

        $this->getManager()->clear();
        $saved = $this->getManager()->getRepository(OnTimeTolerance::class)->findAll();
        $this->assertCount(1, $saved);
        $this->assertSame(0, $saved[0]->getToleranceDays());

        $logs = $this->logs();
        $this->assertCount(1, $logs);
        $this->assertSame(
            ['valueBefore' => OnTimeToleranceProvider::DEFAULT_TOLERANCE_DAYS, 'valueAfter' => 0],
            $logs[0]->getContentParams()
        );
    }

    public function testShouldUpdateExistingRowInsteadOfAddingAnother(): void
    {
        // Given
        $client = $this->login($this->createUser([], [], [self::GRANT]));
        $this->getManager()->persist(new OnTimeTolerance(3));
        $this->getManager()->flush();

        // When
        $this->put($client, ['toleranceDays' => 7]);

        // Then
        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->getManager()->clear();
        $saved = $this->getManager()->getRepository(OnTimeTolerance::class)->findAll();
        $this->assertCount(1, $saved);
        $this->assertSame(7, $saved[0]->getToleranceDays());
    }

    public function testShouldNotLogWhenValueDidNotChange(): void
    {
        // Given
        $client = $this->login($this->createUser([], [], [self::GRANT]));

        // When
        $this->put($client, ['toleranceDays' => OnTimeToleranceProvider::DEFAULT_TOLERANCE_DAYS]);

        // Then
        $this->assertEquals(200, $client->getResponse()->getStatusCode());
        $this->assertSame([], $this->logs());
    }

    public function testShouldRejectValueAboveMaximum(): void
    {
        // Given
        $client = $this->login($this->createUser([], [], [self::GRANT]));

        // When
        $this->put($client, ['toleranceDays' => OnTimeToleranceProvider::MAX_TOLERANCE_DAYS + 1]);

        // Then
        $this->assertEquals(422, $client->getResponse()->getStatusCode());
    }

    public function testShouldRejectNonIntegerValue(): void
    {
        // Given
        $client = $this->login($this->createUser([], [], [self::GRANT]));

        // When
        $this->put($client, ['toleranceDays' => 'abc']);

        // Then
        $this->assertEquals(400, $client->getResponse()->getStatusCode());
    }

    public function testShouldRejectSavingWithoutGrant(): void
    {
        // Given
        $client = $this->login($this->createUser());

        // When
        $this->put($client, ['toleranceDays' => 0]);

        // Then
        $this->assertEquals(403, $client->getResponse()->getStatusCode());
    }

    private function put($client, array $payload): void
    {
        $client->request('PUT', self::URL, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload));
    }

    private function responseBody($client): array
    {
        return json_decode($client->getResponse()->getContent(), true);
    }

    /**
     * @return ActivityLog[]
     */
    private function logs(): array
    {
        return $this->getManager()->getRepository(ActivityLog::class)
            ->findBy(['type' => 'work_configuration.on_time_tolerance.changed']);
    }
}
