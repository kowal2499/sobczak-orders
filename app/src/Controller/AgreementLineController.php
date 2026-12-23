<?php

namespace App\Controller;

use App\Entity\AgreementLine;
use App\Entity\Production;
use App\Entity\User;
use App\Form\AgreementLineType;
use App\Message\Task\UpdateStatusCommand;
use App\Module\Agreement\ActivityLog\AgreementActivityLogType;
use App\Module\Agreement\Command\LogAgreementLineActivityCommand;
use App\Module\Agreement\Command\LogProductionDateChangedCommand;
use App\Module\Agreement\Event\AgreementLineWasUpdatedEvent;
use App\Module\Tag\Command\AssignTagsCommand;
use App\Repository\AgreementLineRepository;
use App\System\CommandBus;
use App\System\EventBus;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Knp\Component\Pager\PaginatorInterface;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\IsGranted;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Contracts\Translation\TranslatorInterface;


class AgreementLineController extends BaseController
{
    /**
     * @param Request $request
     * @param AgreementLineRepository $repository
     * @param PaginatorInterface $paginator
     * @return JsonResponse
     */
    #[Route(path: '/api/agreement-line/fetch', options: ['expose' => true], methods: ['POST'])]
    #[IsGranted('ROLE_PRODUCTION_VIEW')]
    public function fetch(Request $request, AgreementLineRepository $repository, PaginatorInterface $paginator): JsonResponse
    {
        $search = $request->request->all();

        if ($this->isGranted('ROLE_CUSTOMER')) {
            $search['search']['ownedBy'] = $this->getUser();
        }

        $agreements = $paginator->paginate(
            $repository->getFiltered($search),
            $search['search']['page'] ?? 1,
            20
        );

        $paginationMeta = ($agreements->getPaginationData());

        return $this->json([
            'data' => $agreements,
            'meta' => [
                'current' => $paginationMeta['current'],
                'pages' => $paginationMeta['pageCount'],
                'totalCount' => $paginationMeta['totalCount'],
                'pageSize' => $paginationMeta['numItemsPerPage']
            ],
        ], Response::HTTP_OK, [], [
            AbstractNormalizer::GROUPS => ['_main', '_linePanel'],
            DateTimeNormalizer::FORMAT_KEY => 'Y-m-d H:i:s',
        ]);
    }

    /**
     * @param int $id
     * @param Request $request
     * @param AgreementLineRepository $repository
     * @return JsonResponse
     */
    #[Route(path: '/api/agreement-line/fetch-single/{id}', methods: ['GET'])]
    #[IsGranted('ROLE_PRODUCTION_VIEW')]
    public function fetchSingle(int $id, AgreementLineRepository $repository): JsonResponse
    {
        $result = $repository->getAllFiltered([
            'search' => [
                'agreementLineId' => $id
            ]
        ]);

        if (empty($result)) {
            return $this->json(null, Response::HTTP_NOT_FOUND);
        }
        $this->denyAccessUnlessGranted('ASSIGNED_CUSTOMER', $result[0]);

        return $this->json(
            $result[0], Response::HTTP_OK, [], [
            AbstractNormalizer::GROUPS => ['_main', '_linePanel'],
            DateTimeNormalizer::FORMAT_KEY => 'Y-m-d H:i:s',
        ]);
    }

    /**
     * @param Request $request
     * @param AgreementLine $agreementLine
     * @param EntityManagerInterface $em
     * @param MessageBusInterface $messageBus
     * @param AgreementLineRepository $agreementLineRepository
     * @param EventBus $eventBus
     * @return JsonResponse
     */
    #[Route(path: '/agreement_line/update/{id}', name: 'agreement_line_update', options: ['expose' => true], methods: ['PUT'])]
    #[IsGranted('ROLE_PRODUCTION')]
    #[IsGranted('ASSIGNED_CUSTOMER', subject: 'agreementLine')]
    public function update(
        Request $request,
        AgreementLine $agreementLine,
        EntityManagerInterface $em,
        MessageBusInterface $messageBus,
        AgreementLineRepository $agreementLineRepository,
        EventBus $eventBus,
        TranslatorInterface $translator,
        CommandBus $commandBus,
    ): JsonResponse
    {
        $oldProductionDates = $this->snapshotProductionDates($agreementLine);
        $form = $this->createForm(AgreementLineType::class, $agreementLine);

        /** @var User $user */
        $user = $this->getUser();

        try {
            $this->processForm($request, $form);
            /** @var AgreementLine $agreementLine */
            $agreementLine = $form->getData();

            $payload = json_decode($request->getContent(), true) ?? [];
            $records = $this->currentProductionRecords($agreementLine, $payload['productions'] ?? []);

            foreach ($records as [$production, $record]) {
                $statusChanged = isset($record['status'])
                    && (string) $record['status'] !== $production->getStatus();
                if ($production->isGhost() && $statusChanged) {
                    throw new \LogicException($translator->trans(
                        'Nie można zmieniać statusów zadań w trybie prognozy. Najpierw zleć produkcję.',
                        [],
                        'agreements',
                    ));
                }
                $this->applyProductionRecord($production, $record);
            }

            $em->persist($agreementLine);
            $em->flush();

            $this->logProductionDateChanges($agreementLine, $oldProductionDates, $commandBus);

            foreach ($records as [$production, $record]) {
                if (!isset($record['status'])) {
                    continue;
                }
                $messageBus->dispatch(new UpdateStatusCommand(
                    $production->getId(),
                    $record['status']
                ));
            }

            $tags = $payload['tags'] ?? [];
            $messageBus->dispatch(new AssignTagsCommand(
                $tags,
                $agreementLine->getId(),
                'agreement-line',
                $user->getId()
            ));

            $eventBus->dispatch(new AgreementLineWasUpdatedEvent($agreementLine->getId()));

        } catch (Exception $e) {
            return $this->composeErrorResponse($e);
        }

        return $this->json($agreementLineRepository->find($agreementLine->getId()), Response::HTTP_OK, [], [
            ObjectNormalizer::GROUPS => ['_linePanel'],
            DateTimeNormalizer::FORMAT_KEY => 'Y-m-d H:i:s',
        ]);
    }

    /**
     * The panel sends the productions it loaded, which may predate a production start made
     * elsewhere. Records are matched by department and never add or remove productions; one whose
     * forecast flag no longer matches the database is stale and skipped.
     *
     * @param array<int, array<string, mixed>> $records
     * @return array<int, array{0: Production, 1: array<string, mixed>}>
     */
    private function currentProductionRecords(AgreementLine $agreementLine, array $records): array
    {
        $productionsBySlug = [];
        foreach ($agreementLine->getProductions() as $production) {
            $productionsBySlug[$production->getDepartmentSlug()] = $production;
        }

        $current = [];
        foreach ($records as $record) {
            $production = $productionsBySlug[$record['departmentSlug'] ?? null] ?? null;
            if ($production === null) {
                continue;
            }
            if (isset($record['isGhost']) && (bool) $record['isGhost'] !== $production->isGhost()) {
                continue;
            }
            $current[] = [$production, $record];
        }

        return $current;
    }

    /**
     * @param array<string, mixed> $record
     */
    private function applyProductionRecord(Production $production, array $record): void
    {
        if (array_key_exists('dateStart', $record)) {
            $production->setDateStart($this->parseProductionDate($record['dateStart']));
        }
        if (array_key_exists('dateEnd', $record)) {
            $production->setDateEnd($this->parseProductionDate($record['dateEnd']));
        }
        if (array_key_exists('title', $record)) {
            $production->setTitle($record['title']);
        }
        if (array_key_exists('description', $record)) {
            $production->setDescription($record['description']);
        }
    }

    private function parseProductionDate(mixed $value): ?\DateTime
    {
        if ($value === null || $value === '') {
            return null;
        }
        $date = is_string($value) ? \DateTime::createFromFormat('Y-m-d H:i:s', $value) : false;
        if ($date === false) {
            throw new \InvalidArgumentException('Invalid production date: ' . json_encode($value));
        }

        return $date;
    }

    /**
     * Captures dateStart/dateEnd of each existing production keyed by production id,
     * so date changes applied by the form can be detected after flush.
     *
     * @return array<int, array{start: ?string, end: ?string}>
     */
    private function snapshotProductionDates(AgreementLine $agreementLine): array
    {
        $snapshot = [];
        foreach ($agreementLine->getProductions() as $production) {
            $snapshot[$production->getId()] = [
                'start' => $production->getDateStart()?->format('Y-m-d'),
                'end' => $production->getDateEnd()?->format('Y-m-d'),
            ];
        }
        return $snapshot;
    }

    /**
     * Emits a separate log per changed date (start / end), carrying the old and new value.
     * Both changed → two logs.
     *
     * @param array<int, array{start: ?string, end: ?string}> $oldDates
     */
    private function logProductionDateChanges(
        AgreementLine $agreementLine,
        array $oldDates,
        CommandBus $commandBus,
    ): void {
        foreach ($agreementLine->getProductions() as $production) {
            $old = $oldDates[$production->getId()] ?? null;
            if ($old === null) {
                continue; // newly added production - not a date change
            }

            $newStart = $production->getDateStart()?->format('Y-m-d');
            $newEnd = $production->getDateEnd()?->format('Y-m-d');

            if ($old['start'] !== $newStart) {
                $commandBus->dispatch(new LogProductionDateChangedCommand(
                    $production->getId(),
                    AgreementActivityLogType::AGREEMENT_LINE_PRODUCTION_DATE_START_CHANGED,
                    $old['start'],
                    $newStart,
                ));
            }

            if ($old['end'] !== $newEnd) {
                $commandBus->dispatch(new LogProductionDateChangedCommand(
                    $production->getId(),
                    AgreementActivityLogType::AGREEMENT_LINE_PRODUCTION_DATE_END_CHANGED,
                    $old['end'],
                    $newEnd,
                ));
            }
        }
    }

    /**
     * @param AgreementLine $agreementLine
     * @param EntityManagerInterface $em
     * @param EventBus $eventBus
     * @return JsonResponse
     */
    #[Route(path: '/agreement_line/delete/{agreementLine}', name: 'agreement_line_delete', options: ['expose' => true], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    #[IsGranted('ASSIGNED_CUSTOMER', subject: 'agreementLine')]
    public function delete(
        AgreementLine $agreementLine,
        EntityManagerInterface $em,
        EventBus $eventBus,
        CommandBus $commandBus,
    ): JsonResponse
    {
        $agreementLine->setDeleted(true);
        $em->flush();
        $eventBus->dispatch(new AgreementLineWasUpdatedEvent($agreementLine->getId()));
        $commandBus->dispatch(new LogAgreementLineActivityCommand(
            $agreementLine->getId(),
            AgreementActivityLogType::AGREEMENT_LINE_DELETED,
        ));
        return new JsonResponse();
    }
}
