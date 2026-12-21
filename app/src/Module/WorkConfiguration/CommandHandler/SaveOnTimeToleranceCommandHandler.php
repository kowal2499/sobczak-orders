<?php

namespace App\Module\WorkConfiguration\CommandHandler;

use App\Module\ActivityLog\Command\AddActivityLogCommand;
use App\Module\WorkConfiguration\Command\SaveOnTimeToleranceCommand;
use App\Module\WorkConfiguration\Entity\OnTimeTolerance;
use App\Module\WorkConfiguration\Repository\OnTimeToleranceRepository;
use App\Module\WorkConfiguration\Service\OnTimeToleranceProvider;
use App\System\CommandBus;

class SaveOnTimeToleranceCommandHandler
{
    public function __construct(
        private readonly OnTimeToleranceRepository $repository,
        private readonly OnTimeToleranceProvider $provider,
        private readonly CommandBus $commandBus,
    ) {
    }

    public function __invoke(SaveOnTimeToleranceCommand $command): void
    {
        $previous = $this->provider->current();
        if ($previous === $command->toleranceDays) {
            return;
        }

        $tolerance = $this->repository->findCurrent();
        if (null === $tolerance) {
            $tolerance = new OnTimeTolerance($command->toleranceDays);
        } else {
            $tolerance->setToleranceDays($command->toleranceDays);
        }
        $this->repository->save($tolerance);

        $this->commandBus->dispatch(new AddActivityLogCommand(
            message: 'activity_log.work_configuration.on_time_tolerance.changed',
            type: 'work_configuration.on_time_tolerance.changed',
            contentParams: [
                'valueBefore' => $previous,
                'valueAfter' => $command->toleranceDays,
            ],
        ));
    }
}
