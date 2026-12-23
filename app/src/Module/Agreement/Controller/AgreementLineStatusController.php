<?php

namespace App\Module\Agreement\Controller;

use App\Entity\AgreementLine;
use App\Module\Agreement\Command\ChangeAgreementLineStatusCommand;
use App\Module\Agreement\Exception\StatusTransitionNotAllowedException;
use App\Module\Agreement\Service\AvailableStatusTransitions;
use App\Module\Agreement\ValueObject\StatusTransition;
use App\System\CommandBus;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class AgreementLineStatusController extends AbstractController
{
    public function __construct(
        private readonly CommandBus $commandBus,
        private readonly TranslatorInterface $translator,
        private readonly AvailableStatusTransitions $availableStatusTransitions,
    ) {
    }

    #[Route(
        '/agreement-line/{id}/status',
        name: 'agreement_line_status_show',
        requirements: ['id' => '\d+'],
        options: ['expose' => true],
        methods: ['GET'],
    )]
    #[IsGranted('production.panel')]
    #[IsGranted('ASSIGNED_CUSTOMER', subject: 'agreementLine')]
    public function show(AgreementLine $agreementLine): JsonResponse
    {
        return $this->json([
            'status' => $agreementLine->getStatus(),
            'availableStatusTransitions' => $this->availableStatusTransitions->forEntity($agreementLine),
        ]);
    }

    #[Route(
        '/agreement-line/{id}/status',
        name: 'agreement_line_status_change',
        requirements: ['id' => '\d+'],
        options: ['expose' => true],
        methods: ['POST'],
    )]
    #[IsGranted('ASSIGNED_CUSTOMER', subject: 'agreementLine')]
    public function change(AgreementLine $agreementLine, Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);
        $transition = StatusTransition::tryFrom((string) ($payload['transition'] ?? ''));

        return $this->apply($agreementLine, $transition);
    }

    private function apply(AgreementLine $line, ?StatusTransition $transition): JsonResponse
    {
        if ($transition === null || $transition === StatusTransition::START_PRODUCTION) {
            return $this->json(
                ['error' => $this->translator->trans('Nieznana zmiana statusu.', [], 'agreements')],
                Response::HTTP_BAD_REQUEST,
            );
        }

        $this->denyAccessUnlessGranted($transition->grant());

        try {
            $this->commandBus->dispatch(new ChangeAgreementLineStatusCommand($line->getId(), $transition));
        } catch (HandlerFailedException $e) {
            $nested = $e->getNestedExceptions()[0] ?? null;
            if ($nested instanceof StatusTransitionNotAllowedException) {
                return $this->json(
                    ['error' => $this->translator->trans(
                        'Ta zmiana statusu nie jest dozwolona dla tego zamówienia.',
                        [],
                        'agreements',
                    )],
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }
            throw $e;
        }

        return $this->json([]);
    }
}
