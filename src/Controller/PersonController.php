<?php

namespace App\Controller;

use App\Entity\Clown;
use App\Form\ClownFormType;
use App\Form\ClownBlockedClownsFormType;
use App\Form\Me\LanguageFormType;
use App\Form\Me\PersonalDataFormType;
use App\Form\Me\NotificationsFormType;
use App\Mailer\AuthenticationMailer;
use App\Repository\ClownRepository;
use App\Value\MeSubnavigationElement;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PersonController extends AbstractProtectedController
{
    private EntityManagerInterface $entityManager;

    public function __construct(ManagerRegistry $doctrine, private ClownRepository $clownRepository, private AuthenticationMailer $mailer)
    {
        $this->entityManager = $doctrine->getManager();
    }

    #[Route('/clowns', name: 'clown_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('person/index.html.twig', [
            'clowns' => $this->clownRepository->all(),
            'active' => 'clown',
        ]);
    }

    #[Route('/clowns/new', name: 'clown_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $this->adminOnly();

        $clown = new Clown();
        $form = $this->createForm(ClownFormType::class, $clown, ['method' => 'POST']);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $clown = $form->getData();

            $this->entityManager->persist($clown);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Person wurde erfolgreich angelegt.'));
            if ($form['send_invitation_email']->getData()) {
                $this->mailer->sendInvitationMail($clown, $this->getCurrentClown());
                $this->addFlash('success', $this->translateMessage('Ich habe auch eine Einladungsemail an die Person geschickt.'));
            }

            return $this->redirectToRoute('clown_index');
        } elseif ($form->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Person konnte nicht angelegt werden.'));
        }

        return $this->render('person/new.html.twig', [
            'form' => $form,
            'active' => 'clown',
        ]);
    }

    #[Route('/clowns/{id}/send_invitation_email', name: 'clown_send_invitation_email', methods: ['POST'])]
    public function sendInvitationEmail(Clown $clown): Response
    {
        $this->adminOnly();
        $this->mailer->sendInvitationMail($clown, $this->getCurrentClown());
        $this->addFlash('success', $this->translateMessage('Alles klar! Ich habe eine Einladungsemail an %name% geschickt.', ['%name%' => $clown->getName()]));

        return $this->redirectToRoute('clown_index');
    }

    #[Route(
        '/clowns/me/{subnavigationElement}',
        name: 'me',
        methods: ['GET', 'PUT'],
    )]
    public function me(Request $request, MeSubnavigationElement $subnavigationElement): Response
    {
        $form = match($subnavigationElement) {
            $subnavigationElement::PERSONAL_DATA => $this->createForm(
                PersonalDataFormType::class,
                $this->getCurrentClown(),
                options: ['method' => 'PUT']
            ),
            $subnavigationElement::NOTIFICATIONS => $this->createForm(
                NotificationsFormType::class,
                $this->getCurrentClown()->getSettings(),
                options: ['method' => 'PUT']
            ),
            $subnavigationElement::LANGUAGE => $this->createForm(
                LanguageFormType::class,
                $this->getCurrentClown()->getSettings(),
                options: ['method' => 'PUT']
            ),
        };

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Deine Daten wurden erfolgreich gespeichert.'));

            return $this->redirectToRoute('me', ['subnavigationElement' => $subnavigationElement->value]);
        } elseif ($form->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Uuups, da ist etwas schiefgelaufen. Deine Daten konnten nicht gespeichert werden.'));
        }

        return $this->render('person/me.html.twig', [
            'clown' => $this->getCurrentClown(),
            'form' => $form,
            'active' => 'clown',
            'subnavigationElement' => $subnavigationElement,
        ]);
    }

    #[Route('/clowns/{id}', name: 'clown_edit', methods: ['GET', 'PUT'])]
    public function edit(Clown $clown, Request $request): Response
    {
        $this->adminOnly();

        $form = $this->createForm(ClownFormType::class, $clown, ['method' => 'PUT']);
        $deleteForm = $this->createFormBuilder($clown)
            ->add(
                'delete',
                SubmitType::class,
                ['label' => 'Person löschen', 'attr' => ['onclick' => 'return confirm("Person endgültig löschen?")']]
            )
            ->setMethod('DELETE')
            ->getForm();
        $sendInvitationForm = $this->createFormBuilder($clown)
            ->add(
                'send_invitation_email',
                SubmitType::class,
                ['label' => 'Einladungsemail senden', 'attr' => ['onclick' => 'return confirm("Jetzt Email senden?")']]
            )
            ->setAction($this->generateUrl('clown_send_invitation_email', ['id' => $clown->getId()]))
            ->getForm();

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Person wurde erfolgreich gespeichert.'));

            return $this->redirectToRoute('clown_index');
        } elseif ($form->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Person konnte nicht gespeichert werden.'));
        }

        return $this->render('person/edit.html.twig', [
            'clown' => $clown,
            'form' => $form,
            'delete_form' => $deleteForm,
            'send_invitation_form' => $clown->hasNoPassword() ? $sendInvitationForm : null,
            'active' => 'clown',
        ]);
    }

    #[Route('/clowns/{id}/blocked-clowns', name: 'clown_edit_blocked_clowns', methods: ['GET', 'PUT'])]
    public function editBlockedClowns(Clown $clown, Request $request): Response
    {
        $this->adminOnly();

        $form = $this->createForm(ClownBlockedClownsFormType::class, $clown, ['method' => 'PUT']);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Gesperrte Personen für %name% wurden erfolgreich gespeichert.', ['%name%' => $clown->getName()]));

            return $this->redirectToRoute('clown_index');
        } elseif ($form->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Gesperrte Personen konnten nicht gespeichert werden.'));
        }

        return $this->render('person/edit_blocked_clowns.html.twig', [
            'clown' => $clown,
            'form' => $form,
            'active' => 'clown',
        ]);
    }

    #[Route('/clowns/{id}', name: 'clown_delete', methods: ['DELETE'])]
    public function delete(Request $request, int $id): Response
    {
        $this->adminOnly();

        $clown = $this->clownRepository->find($id);

        $deleteForm = $this->createFormBuilder($clown)
            ->add('delete', SubmitType::class, ['label' => 'Person löschen'])
            ->setMethod('DELETE')
            ->getForm();
        $deleteForm->handleRequest($request);

        if ($deleteForm->isSubmitted() && $deleteForm->isValid()) {
            $this->entityManager->remove($clown);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Person wurde erfolgreich gelöscht.'));

            return $this->redirectToRoute('clown_index');
        }

        $this->addFlash('warning', $this->translateMessage('Person konnte nicht gelöscht werden.'));

        return $this->redirectToRoute('clown_edit', ['id' => $clown->getId()]);
    }
}
