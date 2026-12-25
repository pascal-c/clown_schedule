<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\PlayDate;
use App\Entity\PlayDateBundle;
use App\Entity\Venue;
use App\Form\PlayDate\AssignClownsFormType;
use App\Form\PlayDate\BundleFormType;
use App\Form\PlayDate\CancelFormType;
use App\Form\PlayDate\FilterFormType;
use App\Form\PlayDate\MoveFormType;
use App\Form\PlayDate\OtherDateFormType;
use App\Form\PlayDate\RegularPlayDateFormType;
use App\Form\PlayDate\SpecialPlayDateFormType;
use App\Form\PlayDate\TrainingFormType;
use App\Guard\PlayDateGuard;
use App\Repository\PlayDateRepository;
use App\Repository\VenueRepository;
use App\Service\ConfigService;
use App\Service\SpreadsheetExporter;
use App\Service\PlayDateService;
use App\Service\RecurringDateService;
use App\Service\Scheduler\TrainingAssigner;
use App\Service\TimeService;
use App\Value\PlayDateFilter;
use App\Value\PlayDateType;
use App\ViewController\PlayDateViewController;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Ods;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PlayDateController extends AbstractProtectedController
{
    private EntityManagerInterface $entityManager;

    public function __construct(
        ManagerRegistry $doctrine,
        private PlayDateRepository $playDateRepository,
        private TimeService $timeService,
        private TrainingAssigner $trainingAssigner,
        private PlayDateViewController $playDateViewController,
        private ConfigService $configService,
        private RecurringDateService $recurringDateService,
        private PlayDateGuard $playDateGuard,
        private PlayDateService $playDateService,
        private SpreadsheetExporter $playDateExporter,
    ) {
        $this->entityManager = $doctrine->getManager();
    }

    #[Route('/play_dates/by_year/{year}', name: 'play_date_index', methods: ['GET'])]
    public function index(Request $request, ?string $year = null): Response
    {
        $year ??= $this->timeService->currentYear();
        $years = range($this->playDateRepository->minYear(), $this->playDateRepository->maxYear());

        $filter = new PlayDateFilter($year);
        $filterForm = $this->createForm(FilterFormType::class, $filter);
        $filterForm->handleRequest($request);
        $downloadForm = $this->createFormBuilder()
            ->add('download', SubmitType::class, [
                'label' => 'Tabelle herunterladen',
                'attr' => ['class' => 'btn-link btn'],
            ])
            ->getForm();

        return $this->render('play_date/index.html.twig', [
            'play_dates'    => $this->playDateRepository->byFilter($filter),
            'activeYear'    => $year,
            'years'         => $years,
            'downloadForm'  => $downloadForm,
            'filterForm'    => $filterForm,
            'filter'        => $filter->toArray(),
        ]);
    }

    #[Route('/play_dates/by_year/{year}', name: 'play_date_download', methods: ['POST'])]
    public function downloadOds(Request $request, ?string $year = null): Response
    {
        $year ??= $this->timeService->currentYear();
        $filter = new PlayDateFilter($year);
        $filterForm = $this->createForm(FilterFormType::class, $filter);
        $request->setMethod('GET');
        $filterForm->handleRequest($request);
        $request->setMethod('POST');
        $downloadForm = $this->createFormBuilder()
            ->add('download', SubmitType::class, ['label' => 'Download'])
            ->getForm();
        $downloadForm->handleRequest($request);

        if (!$downloadForm->isValid()) {
            $this->addFlash('warning', $this->translateMessage('Das hat irgendwie nicht geklappt.'));

            return $this->redirectToRoute('play_date_index');
        }

        $playDates = $this->playDateRepository->byFilter($filter);
        $writer = IOFactory::createWriter(
            $this->playDateExporter->export($playDates),
            Ods::class,
        );
        $response = new StreamedResponse(fn () => $writer->save('php://output'));
        $response->headers->set('Content-Type', 'application/vnd.oasis.opendocument.spreadsheet');
        $disposition = HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $this->translateMessage('Spieltermine').$year.'.ods'
        );
        $response->headers->set('Content-Disposition', $disposition);

        return $response;
    }

    #[Route('/play_dates/new', name: 'play_date_new', methods: ['GET', 'POST'])]
    public function new(Request $request, VenueRepository $venueRepository): Response
    {
        $this->adminOnly();

        $playDate = new PlayDate();
        $venueId = $request->query->get('venue_id');
        if (isset($venueId)) {
            $venue = $venueRepository->find(intval($venueId));
            $playDate->setVenue($venue);
            $playDate->setIsSuper($venue->isSuper());
            $playDate->setDaytime($venue->getDaytimeDefault());
        } else {
            $venue = null;
        }

        $type = PlayDateType::from($request->query->get('type', PlayDateType::REGULAR->value));
        $playDate->setType($type);
        $formType = match($type) {
            PlayDateType::REGULAR => RegularPlayDateFormType::class,
            PlayDateType::SPECIAL => SpecialPlayDateFormType::class,
            PlayDateType::TRAINING => TrainingFormType::class,
            PlayDateType::OTHER => OtherDateFormType::class,
        };
        $form = $this->createForm($formType, $playDate);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->playDateService->create($playDate);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('%type% wurde erfolgreich angelegt.', ['%type%' => $this->translateMessage($playDate->getType()->value)]));

            return $this->redirectAfterSuccess($playDate, $venue);
        } elseif ($form->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Termin konnte nicht angelegt werden.'));
        }

        return $this->render('play_date/new.html.twig', [
            'playDate' => $playDate,
            'form' => $form,
        ]);
    }

    #[Route('/play_dates/{id}', name: 'play_date_show', methods: ['GET'])]
    public function show(PlayDate $playDate, Request $request): Response
    {
        if ($playDate->getPlayingClowns()->contains($this->getCurrentClown())) {
            $trainingForm = $this->createFormBuilder($playDate)
                ->add(
                    'unregister',
                    SubmitType::class,
                    ['label' => 'abmelden', 'attr' => ['class' => 'btn-danger']]
                )
                ->setAction($this->generateUrl('training_unregister', ['id' => $playDate->getId()]))
                ->getForm();
        } else {
            $trainingForm = $this->createFormBuilder($playDate)
                ->add(
                    'register',
                    SubmitType::class,
                    ['label' => 'Zum diesem Termin anmelden'],
                )
                ->setAction($this->generateUrl('training_register', ['id' => $playDate->getId()]))
                ->getForm();
        }
        $deleteFromUrlParams = array_filter(['id' => $playDate->getId(), 'venue_id' => $request->query->get('venue_id')]);
        $deleteForm = $this->createDeleteForm(
            $this->generateUrl('play_date_delete', $deleteFromUrlParams),
            'Diesen Spieltermin löschen',
        );
        $deleteRecurringForm = $this->createDeleteForm(
            $this->generateUrl('play_date_delete_recurring', $deleteFromUrlParams),
            'Diesen Termin und alle künftigen Wiederholungen löschen',
        );
        $cancelForm = $this->createForm(CancelFormType::class, $playDate);
        $moveForm = $this->createForm(MoveFormType::class, $playDate);
        $moveForm['daytime']->setData($playDate->getDaytime());
        $moveForm['meetingTime']->setData($playDate->getMeetingTime());
        $moveForm['playTimeFrom']->setData($playDate->getPlayTimeFrom());
        $moveForm['playTimeTo']->setData($playDate->getPlayTimeTo());

        return $this->render('play_date/show.html.twig', [
            'playDate' => $this->playDateViewController->getPlayDateViewModel($playDate, $this->getCurrentClown()),
            'trainingForm' => $trainingForm,
            'config' => $this->configService,
            'can_assign' => $this->playDateGuard->canAssign($playDate),
            'can_edit' => $this->playDateGuard->canEdit($playDate),
            'can_delete' => $this->playDateGuard->canDelete($playDate),
            'can_cancel' => $this->playDateGuard->canCancel($playDate),
            'can_move' => $this->playDateGuard->canMove($playDate),
            'can_bundle' => $this->playDateGuard->canBundle($playDate),
            'should_not_delete' => $this->playDateGuard->shouldNotDelete($playDate),
            'delete_form' => $deleteForm,
            'delete_recurring_form' => $deleteRecurringForm,
            'cancel_form' => $cancelForm,
            'move_form' => $moveForm,
        ]);
    }

    #[Route('/play_dates/{id}/bundle', name: 'play_date_bundle', methods: ['GET', 'PUT'])]
    public function bundle(PlayDate $playDate, Request $request): Response
    {
        $this->checkAuthorization($this->playDateGuard->canBundle($playDate));

        $bundle = $playDate->getBundle() ?? (new PlayDateBundle()->addPlayDate($playDate));
        $form = $this->createForm(BundleFormType::class, $bundle, [
            'playDateChoices' => array_filter(
                $this->playDateRepository->confirmedByMonth($playDate->getMonth()),
                fn (PlayDate $pd) => $pd->isPaid() && (!$pd->hasBundle() || $pd->getBundle() === $bundle),
            ),
        ]);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->has('remove') && $form->get('remove')->isClicked()) {
            $this->entityManager->remove($bundle);
            $this->entityManager->flush();
            $this->addFlash('success', $this->translateMessage('Das Bündel wurde aufgelöst. Tabula rasa!'));

            return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
        } elseif ($form->isSubmitted() && $form->has('cancel') && $form->get('cancel')->isClicked()) {
            $this->addFlash('success', $this->translateMessage('Bündelung abgebrochen. Besser so!'));

            return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', $this->translateMessage('Die Spieltermine wurden gebündelt. Gut gemacht!'));

            return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
        } elseif ($form->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Da ist was schiefgegangen, tut mir leid!'));
        }

        return $this->render('play_date/bundle.html.twig', [
            'playDate' => $playDate,
            'form' => $form,
        ]);
    }

    #[Route('/play_dates/{id}/cancel', name: 'play_date_cancel', methods: ['PUT'])]
    public function cancel(PlayDate $playDate, Request $request): Response
    {
        $this->checkAuthorization($this->playDateGuard->canCancel($playDate));
        $cancelForm = $this->createForm(CancelFormType::class, $playDate);
        $cancelForm->handleRequest($request);
        if ($cancelForm->isSubmitted() && $cancelForm->isValid()) {
            $this->playDateService->cancel($playDate);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Der Spieltermin wurde abgesagt. Schade!'));

            return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
        }
        $this->addFlash('danger', $this->translateMessage('Da ist was schiefgegangen, tut mir leid!'));


        return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
    }

    #[Route('/play_dates/{id}/move', name: 'play_date_move', methods: ['PUT'])]
    public function move(PlayDate $playDate, Request $request): Response
    {
        $this->checkAuthorization($this->playDateGuard->canMove($playDate));
        $moveForm = $this->createForm(MoveFormType::class, $playDate);
        $moveForm->handleRequest($request);
        if ($moveForm->isSubmitted() && $moveForm->isValid()) {
            $this->playDateService->move($playDate, $moveForm);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Der Spieltermin wurde verschoben.'));

            return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
        }
        $this->addFlash('danger', $this->translateMessage('Da ist was schiefgegangen, tut mir leid!'));


        return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
    }

    #[Route('/play_dates/{id}/register', name: 'training_register', methods: ['POST'])]
    public function registerPlayingClown(PlayDate $playDate, Request $request): Response
    {
        $this->checkAuthorization($this->playDateViewController->mayRegisterForTraining($playDate));

        $trainingForm = $this->createFormBuilder($playDate)
            ->add('register', SubmitType::class)
            ->getForm();
        $trainingForm->handleRequest($request);
        if ($trainingForm->isSubmitted() && $trainingForm->isValid()) {
            $this->trainingAssigner->assignOne($playDate, $this->getCurrentClown());
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Du bist jetzt für dieses Training / Team-Treffen angemeldet. Schön, dass Du dabei bist!'));

            return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
        }
        $this->addFlash('danger', $this->translateMessage('Da ist was schiefgegangen, tut mir leid!'));


        return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
    }

    #[Route('/play_dates/{id}/unregister', name: 'training_unregister', methods: ['POST'])]
    public function unregisterPlayingClown(PlayDate $playDate, Request $request): Response
    {
        $this->checkAuthorization($this->playDateViewController->mayRegisterForTraining($playDate));

        $trainingForm = $this->createFormBuilder($playDate)
            ->add('unregister', SubmitType::class)
            ->getForm();
        $trainingForm->handleRequest($request);
        if ($trainingForm->isSubmitted() && $trainingForm->isValid()) {
            $this->trainingAssigner->unassignOne($playDate, $this->getCurrentClown());
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Du bist jetzt für das Training / Team-Treffen abgemeldet. Schade, dass Du nicht dabei sein kannst!'));

            return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
        }
        $this->addFlash('danger', $this->translateMessage('Da ist was schiefgegangen, tut mir leid!'));


        return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
    }

    #[Route('/play_dates/{id}/edit', name: 'play_date_edit', methods: ['GET', 'PUT'])]
    public function edit(Request $request, PlayDate $playDate): Response
    {
        $this->checkAuthorization($this->playDateGuard->canEdit($playDate));

        $editFormType = match($playDate->getType()) {
            PlayDateType::REGULAR => RegularPlayDateFormType::class,
            PlayDateType::SPECIAL => SpecialPlayDateFormType::class,
            PlayDateType::TRAINING => TrainingFormType::class,
            PlayDateType::OTHER => OtherDateFormType::class,
        };
        $editForm = $this->createForm($editFormType, $playDate, ['method' => 'PUT']);

        $editForm->handleRequest($request);
        if ($editForm->isSubmitted() && $editForm->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('%type% wurde aktualisiert. Sehr gut!', ['%type%' => $this->translateMessage($playDate->getType()->value)]));

            return $this->redirectAfterSuccess($playDate, $request->query->get('venue_id') ? $playDate->getVenue() : null);
        } elseif ($editForm->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Hach! Termin konnte irgendwie nicht aktualisiert werden.'));
        }

        if ($this->playDateGuard->shouldNotEdit($playDate)) {
            $this->addFlash('warning', $this->translateMessage('Achtung! Der Spieltermin liegt in der Vergangenheit bzw. die Spielplanerstellung ist schon abgeschlossen! Bei Terminverschiebungen wäre es eventuell sinnvoller, die "Verschieben"-Funktion in der Detailansicht zu nutzen, um Änderungen für die Clowns transparent zu machen.'));
        }

        return $this->render('play_date/edit.html.twig', [
            'playDate' => $playDate,
            'form' => $editForm,
        ]);
    }

    #[Route('/play_dates/{id}/assign_clowns', name: 'play_date_assign_clowns', methods: ['GET', 'PUT'])]
    public function assignClowns(Request $request, PlayDate $playDate): Response
    {
        $this->checkAuthorization($this->playDateGuard->canAssign($playDate));

        $form = $this->createForm(AssignClownsFormType::class, $playDate, ['method' => 'PUT']);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->playDateService->assign($playDate, $form->get('playingClowns')->getData()->toArray());
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Clowns wurden zugeordnet. Tip top!'));

            return $this->redirectToRoute('schedule');
        } elseif ($form->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Mist, das hat nicht geklappt!'));
        }

        return $this->render('play_date/assign_clowns.html.twig', [
            'playDate' => $playDate,
            'form' => $form,
        ]);
    }

    #[Route('/play_dates/{id}', name: 'play_date_delete', methods: ['DELETE'])]
    public function delete(Request $request, PlayDate $playDate): Response
    {
        $this->checkAuthorization($this->playDateGuard->canDelete($playDate));

        $deleteForm = $this->createDeleteForm()->handleRequest($request);

        if ($deleteForm->isSubmitted() && $deleteForm->isValid()) {
            $this->entityManager->remove($playDate);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Spieltermin wurde gelöscht. Das ist gut!'));

            if ($request->query->get('venue_id')) {
                return $this->redirectToRoute('venue_play_date_index', ['id' => $playDate->getVenue()->getId()]);
            }

            return $this->redirectToRoute('schedule');
        }

        $this->addFlash('warning', $this->translateMessage('Achtung! Spieltermin konnte nicht gelöscht werden.'));

        return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
    }

    #[Route('/play_dates/{id}/recurring', name: 'play_date_delete_recurring', methods: ['DELETE'])]
    public function deleteRecurring(Request $request, PlayDate $playDate): Response
    {
        $this->checkAuthorization($this->playDateGuard->canDelete($playDate));

        $deleteForm = $this->createDeleteForm()->handleRequest($request);

        if ($deleteForm->isSubmitted() && $deleteForm->isValid()) {
            $deletedCount = $this->recurringDateService->deletePlayDatesSince($playDate->getRecurringDate(), $playDate->getDate());

            $this->addFlash('success', $this->translateMessage('Es wurden %count% Spieltermine gelöscht. Gut gemacht!', ['%count%' => $deletedCount]));

            if ($request->query->get('venue_id')) {
                return $this->redirectToRoute('venue_play_date_index', ['id' => $playDate->getVenue()->getId()]);
            }

            return $this->redirectToRoute('schedule');
        }

        $this->addFlash('warning', $this->translateMessage('Achtung! Spieltermine konnten nicht gelöscht werden.'));

        return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
    }

    private function redirectAfterSuccess(PlayDate $playDate, ?Venue $venue)
    {
        if ($this->configService->hasFeatureInvoiceManagementClowns() && $playDate->isSpecial() && !$playDate->getPlayDateFee()) {
            return $this->redirectToRoute('play_date_fee_edit', ['id' => $playDate->getId()]);
        } elseif (isset($venue)) {
            return $this->redirectToRoute('venue_play_date_index', ['id' => $venue->getId()]);
        }

        return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
    }

    protected function render(string $view, array $parameters = [], ?Response $response = null): Response
    {
        return parent::render($view, array_merge($parameters, ['active' => 'play_date']), $response);
    }
}
