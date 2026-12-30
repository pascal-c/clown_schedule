<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;

#[ORM\Entity]
#[ORM\Table(name: '`group`')]
class Group
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 255)]
    public ?string $name = null;

    /**
     * @var Collection<int, Clown>
     */
    #[ORM\ManyToMany(targetEntity: Clown::class, inversedBy: 'groups')]
    #[ORM\OrderBy(['name' => SortDirection::Ascending])]
    public Collection $users;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $description = null;

    public function __construct()
    {
        $this->users = new ArrayCollection();
    }

    public function addUser(Clown $user): static
    {
        if (!$this->users->contains($user)) {
            $this->users->add($user);
        }

        return $this;
    }

    public function removeUser(Clown $user): static
    {
        $this->users->removeElement($user);

        return $this;
    }
}
