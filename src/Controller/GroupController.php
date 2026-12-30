<?php

namespace App\Controller;

use App\Entity\Group;
use App\Form\GroupFormType;
use App\Repository\GroupRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class GroupController extends AbstractProtectedController
{
    public function __construct(
        private GroupRepository $groupRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/groups', name: 'group_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('group/index.html.twig', [
            'groups' => $this->groupRepository->all(),
            'active' => 'clown',
        ]);
    }

    #[Route('/groups/new', name: 'group_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $this->adminOnly();

        $group = new Group();
        $form = $this->createForm(GroupFormType::class, $group, ['method' => 'POST']);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $clown = $form->getData();

            $this->entityManager->persist($group);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Gruppe wurde erfolgreich angelegt.'));

            return $this->redirectToRoute('group_index');
        } elseif ($form->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Gruppe konnte nicht angelegt werden.'));
        }

        return $this->render('group/new.html.twig', [
            'form' => $form,
            'active' => 'clown',
        ]);
    }

    #[Route('/groups/{id}', name: 'group_edit', methods: ['GET', 'PUT'])]
    public function edit(
        int $id,
        Request $request,
    ): Response {
        $group = $this->groupRepository->find($id);
        if (is_null($group)) {
            throw $this->createNotFoundException();

        }
        $this->adminOnly();

        $form = $this->createForm(GroupFormType::class, $group, ['method' => 'PUT']);
        $deleteForm = $this->createDeleteForm();

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $this->addFlash('success', $this->translateMessage('Gruppe wurde erfolgreich gespeichert.'));

            return $this->redirectToRoute('group_index');
        } elseif ($form->isSubmitted()) {
            $this->addFlash('warning', $this->translateMessage('Gruppe konnte nicht gespeichert werden.'));
        }

        return $this->render('group/edit.html.twig', [
            'clown' => $group,
            'form' => $form,
            'delete_form' => $deleteForm,
            'active' => 'clown',
        ]);
    }
}
