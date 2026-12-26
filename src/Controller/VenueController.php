<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Venue;
use App\Form\VenueBlockedClownsFormType;
use App\Form\VenueFormType;
use App\Form\VenueResponsibleClownsFormType;
use App\Form\VenueTeamFormType;
use App\Repository\ConfigRepository;
use App\Repository\VenueRepository;
use App\Service\TimeService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class VenueController extends AbstractProtectedController
{
    private EntityManagerInterface $entityManager;

    public function __construct(
        ManagerRegistry $doctrine,
        private VenueRepository $venueRepository,
        private TimeService $timeService,
        private ConfigRepository $configRepository,
    ) {
        $this->entityManager = $doctrine->getManager();
    }

    #[Route('/venues', name: 'venue_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = $request->query->get('status', default: 'active');

        return $this->render('venue/index.html.twig', [
            'venues' => ('archived' === $status) ? $this->venueRepository->archived() : $this->venueRepository->active(),
            'active' => 'venue',
            'status' => $status,
            'showBlockedClowns' => $this->configRepository->isFeatureCalculationActive(),
            'showResponsibleClowns' => $this->configRepository->isFeatureCalculationActive() && $this->configRepository->isFeatureAssignResponsibleClownAsFirstClownActive(),
            'showTeam' => $this->configRepository->isFeatureTeamsActive(),
        ]);
    }

    #[Route('/venues/new', name: 'venue_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $this->adminOnly();

        $venue = new Venue();
        $config = $this->configRepository->find();
        $venue->setAssignResponsibleClownAsFirstClown($config->useCalculation() && $config->isFeatureAssignResponsibleClownAsFirstClownActive());

        $form = $this->createForm(VenueFormType::class, $venue);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $venue = $form->getData();

            $this->entityManager->persist($venue);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Spielort wurde angelegt. Phantastisch!'));

            return $this->redirectToRoute('venue_show', ['id' => $venue->getId()]);
        } elseif ($form->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Spielort konnte nicht angelegt werden.'));
        }

        return $this->render('venue/new.html.twig', [
            'form' => $form,
            'active' => 'venue',
        ]);
    }

    #[Route('/venues/{id}/edit', name: 'venue_edit', methods: ['GET', 'PUT'])]
    public function edit(Venue $venue, Request $request): Response
    {
        $this->adminOnly();

        $editForm = $this->createForm(VenueFormType::class, $venue, ['method' => 'PUT']);
        $deleteForm = $this->createFormBuilder($venue)
            ->add(
                'delete',
                SubmitType::class,
                ['label' => 'Spielort löschen', 'attr' => ['onclick' => 'return confirm("Spielort endgültig löschen?")']]
            )
            ->setMethod('DELETE')
            ->setAction($this->generateUrl('venue_delete', ['id' => $venue->getId()]))
            ->getForm();
        $archiveForm = $this->getArchiveForm($venue);

        $editForm->handleRequest($request);
        if ($editForm->isSubmitted() && $editForm->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Spielort wurde aktualisiert. Super!'));

            return $this->redirectToRoute('venue_show', ['id' => $venue->getId()]);
        } elseif ($editForm->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Oh! Spielort konnte nicht aktualisiert werden.'));
        }

        return $this->render('venue/edit.html.twig', [
            'venue' => $venue,
            'form' => $editForm,
            'delete_form' => $deleteForm,
            'archive_form' => $archiveForm,
            'active' => 'venue',
        ]);
    }

    #[Route('/venues/{id}/edit-responsible-clowns', name: 'venue_edit_responsible_clowns', methods: ['GET', 'PUT'])]
    public function editResponsibleClowns(Request $request, Venue $venue): Response
    {
        $this->adminOnly();

        $editForm = $this->createForm(VenueResponsibleClownsFormType::class, $venue, ['method' => 'PUT']);
        $editForm->handleRequest($request);
        if ($editForm->isSubmitted() && $editForm->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Spielort wurde aktualisiert. Super!'));

            return $this->redirectToRoute('venue_show', ['id' => $venue->getId()]);
        } elseif ($editForm->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Oh! Spielort konnte nicht aktualisiert werden.'));
        }

        return $this->render('venue/edit_clowns.html.twig', [
            'venue' => $venue,
            'form' => $editForm,
            'title' => 'Verantwortliche Clowns bearbeiten',
            'active' => 'venue',
        ]);
    }

    #[Route('/venues/{id}/edit-blocked-clowns', name: 'venue_edit_blocked_clowns', methods: ['GET', 'PUT'])]
    public function editBlockedClowns(Request $request, Venue $venue): Response
    {
        $this->adminOnly();

        $editForm = $this->createForm(VenueBlockedClownsFormType::class, $venue, ['method' => 'PUT']);
        $editForm->handleRequest($request);
        if ($editForm->isSubmitted() && $editForm->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Spielort wurde aktualisiert. Super!'));

            return $this->redirectToRoute('venue_show', ['id' => $venue->getId()]);
        } elseif ($editForm->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Oh! Spielort konnte nicht aktualisiert werden.'));
        }

        return $this->render('venue/edit_clowns.html.twig', [
            'venue' => $venue,
            'form' => $editForm,
            'title' => 'Gesperrte Personen bearbeiten',
            'active' => 'venue',
        ]);
    }

    #[Route('/venues/{id}/edit-team', name: 'venue_edit_team', methods: ['GET', 'PUT'])]
    public function editTeam(Request $request, Venue $venue): Response
    {
        $this->adminOnly();

        $editForm = $this->createForm(VenueTeamFormType::class, $venue, ['method' => 'PUT']);
        $editForm->handleRequest($request);
        if ($editForm->isSubmitted() && $editForm->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Spielort wurde aktualisiert. Super!'));

            return $this->redirectToRoute('venue_show', ['id' => $venue->getId()]);
        } elseif ($editForm->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Oh! Spielort konnte nicht aktualisiert werden.'));
        }

        return $this->render('venue/edit_clowns.html.twig', [
            'venue' => $venue,
            'form' => $editForm,
            'title' => 'Clownsteam bearbeiten',
            'active' => 'venue',
        ]);
    }

    #[Route('/venues/{id}/archive', name: 'venue_archive', methods: ['DELETE'])]
    public function archive(Request $request, int $id): Response
    {
        $this->adminOnly();

        $venue = $this->venueRepository->find($id);

        $archiveForm = $this->getArchiveForm($venue);
        $archiveForm->handleRequest($request);

        if ($archiveForm->isSubmitted() && $archiveForm->isValid()) {
            $venue->setArchived(true);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Ok! Spielort %venue% wurde archiviert. Du kannst ihn jederzeit wiederherstellen!', ['%venue%' => $venue->getName()]));

            return $this->redirectToRoute('venue_index');
        }

        $this->addFlash('warning', $this->translateMessage('Achtung! Spielort konnte nicht archiviert werden.'));

        return $this->redirectToRoute('venue_edit', ['id' => $venue->getId()]);
    }

    #[Route('/venues/{id}/restore', name: 'venue_restore', methods: ['POST'])]
    public function restore(Request $request, int $id): Response
    {
        $this->adminOnly();

        $venue = $this->venueRepository->find($id);

        $archiveForm = $this->getArchiveForm($venue);
        $archiveForm->handleRequest($request);

        if ($archiveForm->isSubmitted() && $archiveForm->isValid()) {
            $venue->setArchived(false);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Super! %venue% ist wieder da!', ['%venue%' => $venue->getName()]));

            return $this->redirectToRoute('venue_index');
        }

        $this->addFlash('warning', $this->translateMessage('Achtung! Spielort konnte nicht wiederhergestellt werden.'));

        return $this->redirectToRoute('venue_edit', ['id' => $venue->getId()]);
    }

    #[Route('/venues/{id}', name: 'venue_delete', methods: ['DELETE'])]
    public function delete(Request $request, int $id): Response
    {
        $this->adminOnly();

        $venue = $this->venueRepository->find($id);

        $deleteForm = $this->createFormBuilder($venue)
            ->add('delete', SubmitType::class, ['label' => 'Spielort löschen'])
            ->setMethod('DELETE')
            ->getForm();
        $deleteForm->handleRequest($request);

        if ($deleteForm->isSubmitted() && $deleteForm->isValid()) {
            $this->entityManager->remove($venue);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Spielort %venue% wurde gelöscht. Danke fürs Aufräumen!', ['%venue%' => $venue->getName()]));

            return $this->redirectToRoute('venue_index');
        }

        $this->addFlash('warning', $this->translateMessage('Achtung! Spielort konnte nicht gelöscht werden.'));

        return $this->redirectToRoute('venue_edit', ['id' => $venue->getId()]);
    }

    #[Route('/venues/{id}', name: 'venue_show', methods: ['GET'])]
    public function show(Venue $venue): Response
    {
        return $this->render('venue/show.html.twig', [
            'venue' => $venue,
            'active' => 'venue',
            'showBlockedClowns' => $this->configRepository->isFeatureCalculationActive(),
            'showResponsibleClowns' => $this->configRepository->isFeatureCalculationActive() && $this->configRepository->isFeatureAssignResponsibleClownAsFirstClownActive(),
            'showTeam' => $this->configRepository->isFeatureTeamsActive(),
        ]);
    }

    private function getArchiveForm(Venue $venue): FormInterface
    {
        if ($venue->isArchived()) {
            return $this->createFormBuilder($venue)
                ->add(
                    'restore',
                    SubmitType::class,
                    ['label' => 'Spielort wiederherstellen']
                )
                ->setMethod('POST')
                ->setAction($this->generateUrl('venue_restore', ['id' => $venue->getId()]))
                ->getForm();
        }

        return $this->createFormBuilder($venue)
            ->add(
                'archive',
                SubmitType::class,
                ['label' => 'Spielort archivieren', 'attr' => ['title' => 'archivierte Spielorte können wiederhergestellt werden']]
            )
            ->setMethod('DELETE')
            ->setAction($this->generateUrl('venue_archive', ['id' => $venue->getId()]))
            ->getForm();
    }
}
