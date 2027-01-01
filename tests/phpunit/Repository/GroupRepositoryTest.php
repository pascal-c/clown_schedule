<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\Group;
use App\Factory\ClownFactory;
use App\Repository\GroupRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class GroupRepositoryTest extends KernelTestCase
{
    private GroupRepository $repository;
    private ClownFactory $clownFactory;
    private int $groupId;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = static::getContainer();
        $entityManager = $container->get('doctrine.orm.default_entity_manager');
        $this->repository = $container->get(GroupRepository::class);

        $group = new Group();
        $group->name = 'Supergruppe';

        $this->clownFactory = $container->get(ClownFactory::class);
        $this->clownFactory->create('Emil', isActive: true);
        $this->clownFactory->create('Alter Hut', isActive: false);
        $entityManager->persist($group);
        $entityManager->flush();

        $this->groupId = $group->id;
    }

    public function testFind(): void
    {
        // return null if id does not exist
        $result = $this->repository->find(77);
        $this->assertNull($result);

        // return custom group
        $result = $this->repository->find($this->groupId);
        $this->assertSame('Supergruppe', $result->name);
        $this->assertCount(0, $result->users);

        // return predefined group "active" with automatically associated users
        $result = $this->repository->find(2);
        $this->assertSame('Aktive', $result->name);
        $this->assertCount(1, $result->users);
    }

    public function testAll(): void
    {
        $result = $this->repository->all();
        $this->assertCount(3, $result);

        // return predefined group "all" with automatically associated users
        $this->assertSame('Alle', $result[1]->name);
        $this->assertCount(2, $result[1]->users);
    }
}
