<?php

namespace App\Module\Agreement\CommandHandler;

use App\Entity\AgreementLine;
use App\Module\Agreement\ActivityLog\AgreementActivityLogType;
use App\Module\Agreement\Command\ChangeAgreementLineStatusCommand;
use App\Module\Agreement\Command\LogAgreementLineActivityCommand;
use App\Module\Agreement\Event\AgreementLineWasUpdatedEvent;
use App\Module\Agreement\Service\AgreementLineStatusPolicy;
use App\Module\Agreement\ValueObject\AgreementLineStatus;
use App\Module\Agreement\ValueObject\AgreementLineStatusContext;
use App\Module\Agreement\ValueObject\StatusTransition;
use App\Repository\AgreementLineRepository;
use App\System\CommandBus;
use App\System\EventBus;
use Doctrine\ORM\EntityManagerInterface;

class ChangeAgreementLineStatusCommandHandler
{
    public function __construct(
        private readonly AgreementLineRepository $agreementLineRepository,
        private readonly AgreementLineStatusPolicy $policy,
        private readonly EntityManagerInterface $em,
        private readonly CommandBus $commandBus,
        private readonly EventBus $eventBus,
    ) {
    }

    public function __invoke(ChangeAgreementLineStatusCommand $command): void
    {
        if ($command->transition === StatusTransition::START_PRODUCTION) {
            throw new \InvalidArgumentException('Production is started through its own endpoint.');
        }

        $line = $this->agreementLineRepository->find($command->agreementLineId);
        if (!$line instanceof AgreementLine) {
            throw new \InvalidArgumentException('AgreementLine not found');
        }

        $this->em->beginTransaction();
        try {
            $line->setStatus($this->resolveTarget($line, $command->transition)->value);
            $this->em->flush();
            $this->log($line, $command->transition);
            $this->em->commit();
        } catch (\Throwable $e) {
            $this->em->rollback();
            throw $e;
        }

        $this->eventBus->dispatch(new AgreementLineWasUpdatedEvent($line->getId()));
    }

    private function resolveTarget(AgreementLine $line, StatusTransition $transition): AgreementLineStatus
    {
        $ctx = AgreementLineStatusContext::fromEntity($line);

        if ($transition === StatusTransition::RESTORE) {
            return $this->policy->restoreTarget($ctx);
        }

        $this->policy->assertAllowed($ctx, $transition);

        return $transition->target();
    }

    private function log(AgreementLine $line, StatusTransition $transition): void
    {
        $this->commandBus->dispatch(new LogAgreementLineActivityCommand(
            $line->getId(),
            AgreementActivityLogType::forTransition($transition),
        ));
    }
}
