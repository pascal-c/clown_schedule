<?php

namespace App\Repository;

use App\Entity\Group;
use Doctrine\Common\Collections\ArrayCollection;

class GroupRepository extends AbstractRepository
{
    protected function getEntityName(): string
    {
        return Group::class;
    }

    public function __construct(private ClownRepository $clownRepository)
    {
    }

    public function all(): array
    {
        $groups = $this->doctrineRepository->findBy(
            [],
            ['name' => 'ASC']
        );
        $this->setUsersForAll(array_find($groups, fn (Group $group) => 1 === $group->id));
        $this->setUsersForActive(array_find($groups, fn (Group $group) => 2 === $group->id));

        return $groups;
    }

    public function find(int $id): ?Group
    {
        $group = $this->doctrineRepository->find($id);
        if (1 === $group?->id) {
            $this->setUsersForAll($group);
        } elseif (2 === $group?->id) {
            $this->setUsersForActive($group);
        }

        return $group;
    }

    private function setUsersForAll(Group $group): void
    {
        $group->users = new ArrayCollection($this->clownRepository->all());
    }

    private function setUsersForActive(Group $group): void
    {
        $group->users = new ArrayCollection($this->clownRepository->allActive());
    }
}
