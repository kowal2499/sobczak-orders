<?php

namespace App\Tests\Unit\Module\Agreement\Service;

use App\Module\Agreement\Exception\StatusTransitionNotAllowedException;
use App\Module\Agreement\Service\AgreementLineStatusPolicy;
use App\Module\Agreement\ValueObject\AgreementLineStatus as S;
use App\Module\Agreement\ValueObject\AgreementLineStatusContext;
use App\Module\Agreement\ValueObject\StatusTransition as T;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AgreementLineStatusPolicyTest extends TestCase
{
    private AgreementLineStatusPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new AgreementLineStatusPolicy();
    }

    /**
     * Full table from spec/agreement-line-status.md, chapter 5. Every combination of status,
     * real production and production completion is listed explicitly.
     *
     * @return iterable<string, array{?S, bool, bool, T[]}>
     */
    public static function transitionTable(): iterable
    {
        yield 'null status, no production' => [null, false, false, [T::START_PRODUCTION, T::TO_TRASH]];
        yield 'null status, production' => [null, true, false, [T::TO_TRASH]];
        yield 'null status, production completed' => [null, true, true, [T::TO_TRASH]];

        yield 'waiting, no production' => [S::WAITING, false, false, [T::START_PRODUCTION, T::TO_TRASH]];
        yield 'waiting, production' => [S::WAITING, true, false, [T::TO_TRASH]];
        yield 'waiting, production completed' => [S::WAITING, true, true, [T::TO_TRASH]];

        yield 'manufacturing, no production' => [S::MANUFACTURING, false, false, [T::TO_TRASH]];
        yield 'manufacturing, production' => [S::MANUFACTURING, true, false, [T::TO_TRASH]];
        yield 'manufacturing, production completed' => [
            S::MANUFACTURING, true, true, [T::TO_WAREHOUSE, T::TO_ARCHIVE, T::TO_TRASH],
        ];

        yield 'warehouse, no production' => [S::WAREHOUSE, false, false, [T::TO_ARCHIVE, T::TO_TRASH]];
        yield 'warehouse, production' => [S::WAREHOUSE, true, false, [T::TO_ARCHIVE, T::TO_TRASH]];
        yield 'warehouse, production completed' => [S::WAREHOUSE, true, true, [T::TO_ARCHIVE, T::TO_TRASH]];

        yield 'archived, no production' => [S::ARCHIVED, false, false, [T::TO_WAREHOUSE, T::TO_TRASH]];
        yield 'archived, production' => [S::ARCHIVED, true, false, [T::TO_WAREHOUSE, T::TO_TRASH]];
        yield 'archived, production completed' => [S::ARCHIVED, true, true, [T::TO_WAREHOUSE, T::TO_TRASH]];

        yield 'deleted, no production' => [S::DELETED, false, false, [T::RESTORE]];
        yield 'deleted, production' => [S::DELETED, true, false, [T::RESTORE]];
        yield 'deleted, production completed' => [S::DELETED, true, true, [T::RESTORE]];
    }

    /**
     * @param T[] $expected
     */
    #[DataProvider('transitionTable')]
    public function testAvailableTransitionsFollowTheTable(
        ?S $status,
        bool $hasProduction,
        bool $completed,
        array $expected,
    ): void {
        $ctx = new AgreementLineStatusContext($status, $hasProduction, $completed);

        $this->assertSame($expected, $this->policy->availableTransitions($ctx));
    }

    /**
     * @param T[] $expected
     */
    #[DataProvider('transitionTable')]
    public function testAssertAllowedAgreesWithAvailableTransitions(
        ?S $status,
        bool $hasProduction,
        bool $completed,
        array $expected,
    ): void {
        $ctx = new AgreementLineStatusContext($status, $hasProduction, $completed);

        foreach (T::cases() as $transition) {
            $allowed = in_array($transition, $expected, true);
            try {
                $this->policy->assertAllowed($ctx, $transition);
                $this->assertTrue($allowed, sprintf('%s should be rejected', $transition->value));
            } catch (StatusTransitionNotAllowedException $e) {
                $this->assertFalse($allowed, sprintf('%s should be allowed', $transition->value));
                $this->assertSame($transition, $e->transition);
                $this->assertSame($status, $e->from);
            }
        }
    }

    public function testRestoreGoesToManufacturingWhenLineHasProduction(): void
    {
        $ctx = new AgreementLineStatusContext(S::DELETED, true, false);

        $this->assertSame(S::MANUFACTURING, $this->policy->restoreTarget($ctx));
    }

    public function testRestoreGoesToWaitingWhenLineHasNoProduction(): void
    {
        $ctx = new AgreementLineStatusContext(S::DELETED, false, false);

        $this->assertSame(S::WAITING, $this->policy->restoreTarget($ctx));
    }

    public function testRestoreTargetIsRejectedOutsideTrash(): void
    {
        $this->expectException(StatusTransitionNotAllowedException::class);

        $this->policy->restoreTarget(new AgreementLineStatusContext(S::ARCHIVED, true, true));
    }

    public function testTargetOfDirectTransitions(): void
    {
        $this->assertSame(S::WAREHOUSE, T::TO_WAREHOUSE->target());
        $this->assertSame(S::ARCHIVED, T::TO_ARCHIVE->target());
        $this->assertSame(S::DELETED, T::TO_TRASH->target());
        $this->assertSame(S::MANUFACTURING, T::START_PRODUCTION->target());
        $this->assertNull(T::RESTORE->target());
    }

    public function testEveryTransitionIsGuardedByItsOwnGrant(): void
    {
        $this->assertSame('order.status:warehouse', T::TO_WAREHOUSE->grant());
        $this->assertSame('order.status:archive', T::TO_ARCHIVE->grant());
        $this->assertSame('order.status:trash', T::TO_TRASH->grant());
        $this->assertSame('order.status:restore', T::RESTORE->grant());
        $this->assertSame('production.start', T::START_PRODUCTION->grant());
    }

    public function testLegacyStatusIdsMapToTransitions(): void
    {
        $this->assertSame(T::TO_WAREHOUSE, T::fromLegacyStatusId(15));
        $this->assertSame(T::TO_ARCHIVE, T::fromLegacyStatusId(20));
        $this->assertSame(T::TO_TRASH, T::fromLegacyStatusId(25));
        $this->assertSame(T::RESTORE, T::fromLegacyStatusId(5));
        $this->assertSame(T::RESTORE, T::fromLegacyStatusId(10));
        $this->assertNull(T::fromLegacyStatusId(7));
    }
}
