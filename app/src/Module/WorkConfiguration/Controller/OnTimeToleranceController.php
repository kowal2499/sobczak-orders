<?php

namespace App\Module\WorkConfiguration\Controller;

use App\Controller\BaseController;
use App\Module\WorkConfiguration\Command\SaveOnTimeToleranceCommand;
use App\Module\WorkConfiguration\Service\OnTimeToleranceProvider;
use App\System\CommandBus;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\IsGranted;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\ValidationFailedException;
use Symfony\Component\Routing\Annotation\Route;

#[Route(path: '/on-time-tolerance', name: 'work_configuration_on_time_tolerance_')]
class OnTimeToleranceController extends BaseController
{
    public function __construct(
        private readonly OnTimeToleranceProvider $provider,
        private readonly CommandBus $commandBus,
    ) {
    }

    // bez grantu: pulpit potrzebuje obowiązującej wartości dla każdego, kto widzi kafel
    #[Route(path: '', name: 'show', methods: ['GET'])]
    public function show(): JsonResponse
    {
        return $this->json($this->payload());
    }

    #[Route(path: '', name: 'save', methods: ['PUT'])]
    #[IsGranted('work-configuration.on-time-tolerance')]
    public function save(Request $request): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        $value = is_array($body) ? ($body['toleranceDays'] ?? null) : null;

        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            return $this->json(
                ['error' => 'toleranceDays musi być liczbą całkowitą'],
                Response::HTTP_BAD_REQUEST
            );
        }

        try {
            $this->commandBus->dispatch(new SaveOnTimeToleranceCommand((int) $value));
        } catch (ValidationFailedException $e) {
            $violations = $e->getViolations();

            return $this->json(
                ['error' => count($violations) ? (string) $violations->get(0)->getMessage() : 'Nieprawidłowe dane'],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        return $this->json($this->payload());
    }

    /**
     * @return array<string, int>
     */
    private function payload(): array
    {
        return [
            'toleranceDays' => $this->provider->current(),
            'defaultToleranceDays' => OnTimeToleranceProvider::DEFAULT_TOLERANCE_DAYS,
            'maxToleranceDays' => OnTimeToleranceProvider::MAX_TOLERANCE_DAYS,
        ];
    }
}
