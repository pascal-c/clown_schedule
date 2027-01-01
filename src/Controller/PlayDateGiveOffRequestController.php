<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\PlayDate;
use App\Entity\PlayDateChangeRequest;
use App\Form\PlayDateChangeRequestCancelFormType;
use App\Form\PlayDateGiveOffRequestAcceptFormType;
use App\Form\PlayDateGiveOffRequestCreateFormType;
use App\Mailer\PlayDateGiveOffRequestMailer;
use App\Repository\ClownRepository;
use App\Service\PlayDateChangeRequestCloseInvalidService;
use App\Service\PlayDateChangeService;
use App\Service\TimeService;
use App\Value\PlayDateChangeRequestType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PlayDateGiveOffRequestController extends AbstractProtectedController
{
    public function __construct(
        private ClownRepository $clownRepository,
        private TimeService $timeService,
        private PlayDateChangeService $playDateChangeService,
        private PlayDateChangeRequestCloseInvalidService $playDateChangeRequestCloseInvalidService,
        private EntityManagerInterface $entityManager,
        private PlayDateGiveOffRequestMailer $mailer,
    ) {
    }

    #[Route('/play_date/{id}/give-off_request/new', name: 'play_date_new_give-off_request', methods: ['GET', 'POST'])]
    public function new(Request $request, PlayDate $playDate): Response
    {
        $this->checkAuthorization($playDate->getPlayingClowns()->contains($this->getCurrentClown()));

        $form = $this->createForm(PlayDateGiveOffRequestCreateFormType::class, null, [
            'playDateToGiveOff' => $playDate,
        ]);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $formData = $form->getData();
            $requestedToList = match($formData['requestedTo']) {
                'all' => [null],
                'team' => $playDate->getVenue()->getTeam()->toArray(),
                default => [$this->clownRepository->find((int) $formData['requestedTo'])],
            };

            $playDateChangeRequests = [];
            foreach ($requestedToList as $requestedTo) {
                $playDateChangeRequest = (new PlayDateChangeRequest())
                    ->setPlayDateToGiveOff($playDate)
                    ->setRequestedBy($this->getCurrentClown())
                    ->setRequestedTo($requestedTo)
                    ->setRequestedAt($this->timeService->now())
                    ->setType(PlayDateChangeRequestType::GIVE_OFF);

                $this->entityManager->persist($playDateChangeRequest);
                $playDateChangeRequests[] = $playDateChangeRequest;
            }

            $this->entityManager->flush();

            foreach ($playDateChangeRequests as $playDateChangeRequest) {
                $this->mailer->sendGiveOffRequestMail($playDateChangeRequest, $formData['comment']);
            }

            $this->addFlash('success', $this->translateMessage('Deine Abgabe-Anfrage wurde erfolgreich gestellt. Alle angefragten Personen bekommen ein Email. Bestimmt wird sich eine:r finden!'));

            return $this->redirectToRoute('play_date_show', ['id' => $playDate->getId()]);
        } elseif ($form->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Irgendwie hat das nicht geklappt. Tut mir leid!'));
        }

        return $this->render('play_date_change_request/new_give-off_request.html.twig', [
            'playDate' => $playDate,
            'form' => $form,
        ]);
    }

    #[Route('/play_date_give-off_request/{id}/accept', name: 'play_date_give-off_request_accept', methods: ['GET', 'POST'])]
    public function accept(Request $request, PlayDateChangeRequest $playDateChangeRequest): Response
    {
        $this->checkAuthorization($playDateChangeRequest->canAccept($this->getCurrentClown()));

        $this->playDateChangeRequestCloseInvalidService->closeIfInvalid($playDateChangeRequest);

        if (!$playDateChangeRequest->isWaiting()) {
            $this->entityManager->flush();
            $this->addFlash('warning', $this->translateMessage('Das hat leider nicht geklappt. Wahrscheinlich ist Dir jemensch zuvorgekommen. Schade!'));

            return $this->redirectToRoute('play_date_show', ['id' => $playDateChangeRequest->getPlayDateToGiveOff()->getId()]);
        }

        $form = $this->createForm(PlayDateGiveOffRequestAcceptFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->playDateChangeService->accept($playDateChangeRequest, $this->getCurrentClown());
            $this->entityManager->flush();

            $this->mailer->sendAcceptGiveOffRequestMail($playDateChangeRequest, $form->getData()['comment']);
            $this->mailer->sendInformPartnersAboutChangeMail($playDateChangeRequest);

            $this->addFlash('success', $this->translateMessage('Super! Du hast den Spieltermin übernommen, Danke! Die anfragende Person wird per Email informiert.'));

            return $this->redirectToRoute('play_date_show', ['id' => $playDateChangeRequest->getPlayDateToGiveOff()->getId()]);
        }

        return $this->render('play_date_change_request/accept_give-off_request.html.twig', [
            'playDateToGiveOff' => $playDateChangeRequest->getPlayDateToGiveOff(),
            'requestedBy' => $playDateChangeRequest->getRequestedBy(),
            'form' => $form,
        ]);
    }

    #[Route('/play_date_give-off_request/{id}/cancel', name: 'play_date_give-off_request_cancel', methods: ['GET', 'POST'])]
    public function cancel(Request $request, PlayDateChangeRequest $playDateChangeRequest): Response
    {
        $this->checkAuthorization($playDateChangeRequest->canCancel($this->getCurrentClown()));

        $this->playDateChangeRequestCloseInvalidService->closeIfInvalid($playDateChangeRequest);

        if (!$playDateChangeRequest->isWaiting()) {
            $this->entityManager->flush();
            $this->addFlash('warning', $this->translateMessage('Das hat leider nicht geklappt. Die Anfrage ist bereits geschlossen worden.'));

            return $this->redirectToRoute('play_date_show', ['id' => $playDateChangeRequest->getPlayDateToGiveOff()->getId()]);
        }

        $form = $this->createForm(PlayDateChangeRequestCancelFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->playDateChangeService->close($playDateChangeRequest);
            $this->entityManager->flush();

            $this->mailer->sendCancelGiveOffRequestMail($playDateChangeRequest, $form->getData()['comment']);

            $this->addFlash('success', $this->translateMessage('Ok! Anfrage wurde erfolgreich geschlossen! Die angefragte Person wird per Email informiert.'));

            return $this->redirectToRoute('play_date_show', ['id' => $playDateChangeRequest->getPlayDateToGiveOff()->getId()]);
        }

        return $this->render('play_date_change_request/cancel_give-off_request.html.twig', [
            'playDateToGiveOff' => $playDateChangeRequest->getPlayDateToGiveOff(),
            'requestedTo' => $playDateChangeRequest->getRequestedTo(),
            'form' => $form,
        ]);
    }

    protected function render(string $view, array $parameters = [], ?Response $response = null): Response
    {
        return parent::render($view, array_merge($parameters, ['active' => 'play_date']), $response);
    }
}
