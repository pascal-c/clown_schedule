<?php

namespace App\Entity;

use App\Value\CalendarType;
use App\Value\Preference;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use DateTimeImmutable;

#[ORM\Entity]
#[UniqueEntity('name')]
class Clown
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(
        min: 3,
        max: 100,
        minMessage: 'Your name must be at least {{ limit }} characters long',
        maxMessage: 'Your name cannot be longer than {{ limit }} characters',
    )]
    private ?string $name = null;

    #[ORM\ManyToMany(targetEntity: Venue::class, mappedBy: 'responsibleClowns')]
    private Collection $venue_responsibilities;

    #[ORM\ManyToMany(targetEntity: PlayDate::class, mappedBy: 'playingClowns')]
    private Collection $playDates;

    #[ORM\OneToMany(mappedBy: 'clown', targetEntity: ClownAvailability::class, orphanRemoval: true)]
    private Collection $clownAvailabilities;

    #[ORM\Column(length: 7)]
    private ?string $gender = null;

    #[ORM\OneToMany(mappedBy: 'substitutionClown', targetEntity: Substitution::class)]
    private Collection $substitutionTimeSlots;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\NotBlank]
    #[Assert\Email(message: 'Das ist keine gültige Email')]
    private ?string $email = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $password = null;

    #[ORM\Column]
    private bool $isAdmin = false;

    #[ORM\Column]
    private bool $isActive = true;

    #[ORM\ManyToMany(targetEntity: Venue::class, mappedBy: 'blockedClowns')]
    private Collection $blockedVenues;

    #[ORM\Column(options: ['default' => false])]
    private ?bool $privacyPolicyAccepted = false;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $privacyPolicyDateTime = null;

    /**
     * @var Collection<int, ClownVenuePreference>
     */
    #[ORM\OneToMany(targetEntity: ClownVenuePreference::class, mappedBy: 'clown', orphanRemoval: true, cascade: ['persist'])]
    private Collection $clownVenuePreferences;

    /**
     * @var Collection<int, self>
     */
    #[ORM\ManyToMany(targetEntity: self::class, inversedBy: 'blockedBy')]
    private Collection $blockedClowns;

    /**
     * @var Collection<int, self>
     */
    #[ORM\ManyToMany(targetEntity: self::class, mappedBy: 'blockedClowns')]
    private Collection $blockedBy;

    /**
     * @var Collection<int, Calendar>
     */
    #[ORM\OneToMany(targetEntity: Calendar::class, mappedBy: 'clown', orphanRemoval: true)]
    private Collection $calendars;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $phone = null;

    /**
     * @var Collection<int, Invoice>
     */
    #[ORM\OneToMany(targetEntity: Invoice::class, mappedBy: 'clown', cascade: ['persist'])]
    private Collection $invoices;

    #[ORM\OneToOne(mappedBy: 'clown', cascade: ['persist', 'remove'])]
    private ?UserSettings $settings = null;

    /**
     * @var Collection<int, Group>
     */
    #[ORM\ManyToMany(targetEntity: Group::class, mappedBy: 'users')]
    private Collection $groups;

    public function __construct()
    {
        $this->venue_responsibilities = new ArrayCollection();
        $this->playDates = new ArrayCollection();
        $this->substitutionTimeSlots = new ArrayCollection();
        $this->clownAvailabilities = new ArrayCollection();
        $this->blockedVenues = new ArrayCollection();
        $this->clownVenuePreferences = new ArrayCollection();
        $this->blockedClowns = new ArrayCollection();
        $this->blockedBy = new ArrayCollection();
        $this->calendars = new ArrayCollection();
        $this->invoices = new ArrayCollection();
        $this->groups = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(int $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getLabelFor(?PlayDate $playDate, string $responsibleLabel): string
    {
        $label = $this->getName();

        if ($playDate?->getVenue() && $playDate->getVenue()->getResponsibleClowns()->contains($this)) {
            $label .= ' ('.$responsibleLabel.')';
        }
        if ($playDate?->getVenue()) {
            $preference = $this->getVenuePreferenceFor($playDate->getVenue());
            $label .= ' ('.$preference->short().')';
        }

        return $label;
    }

    /**
     * @return Collection<int, Venue>
     */
    public function getVenueResponsibilities(): Collection
    {
        return $this->venue_responsibilities;
    }

    public function addVenueResponsibility(Venue $venueResponsibility): self
    {
        if (!$this->venue_responsibilities->contains($venueResponsibility)) {
            $this->venue_responsibilities->add($venueResponsibility);
            $venueResponsibility->addResponsibleClown($this);
        }

        return $this;
    }

    public function removeVenueResponsibility(Venue $venueResponsibility): self
    {
        if ($this->venue_responsibilities->removeElement($venueResponsibility)) {
            $venueResponsibility->removeResponsibleClown($this);
        }

        return $this;
    }

    /**
     * @return Collection<int, PlayDate>
     */
    public function getPlayDates(): Collection
    {
        return $this->playDates;
    }

    public function addPlayDate(PlayDate $playDate): self
    {
        if (!$this->playDates->contains($playDate)) {
            $this->playDates->add($playDate);
            $playDate->addPlayingClown($this);
        }

        return $this;
    }

    public function removePlayDate(PlayDate $playDate): self
    {
        if ($this->playDates->removeElement($playDate)) {
            $playDate->removePlayingClown($this);
        }

        return $this;
    }

    /**
     * @return Collection<int, ClownAvailability>
     */
    public function getClownAvailabilities(): Collection
    {
        return $this->clownAvailabilities;
    }

    public function addClownAvailability(ClownAvailability $clownAvailability): self
    {
        $this->clownAvailabilities->add($clownAvailability);

        return $this;
    }

    public function hasAvailabilityFor(Month $month): bool
    {
        foreach ($this->clownAvailabilities as $availability) {
            if ($availability->getMonth() == $month) {
                return true;
            }
        }

        return false;
    }

    public function getAvailabilityFor(Month $month): ?ClownAvailability
    {
        foreach ($this->clownAvailabilities as $availability) {
            if ($availability->getMonth() == $month) {
                return $availability;
            }
        }

        return null;
    }

    public function getGender(): ?string
    {
        return $this->gender;
    }

    public function setGender(string $gender): self
    {
        $this->gender = $gender;

        return $this;
    }

    /**
     * @return Collection<int, Substitution>
     */
    public function getSubstitutionTimeSlots(): Collection
    {
        return $this->substitutionTimeSlots;
    }

    public function addSubstitutionTimeSlot(Substitution $substitutionTimeSlot): self
    {
        if (!$this->substitutionTimeSlots->contains($substitutionTimeSlot)) {
            $this->substitutionTimeSlots->add($substitutionTimeSlot);
            $substitutionTimeSlot->setSubstitutionClown($this);
        }

        return $this;
    }

    public function removeSubstitutionTimeSlot(Substitution $substitutionTimeSlot): self
    {
        if ($this->substitutionTimeSlots->removeElement($substitutionTimeSlot)) {
            // set the owning side to null (unless already changed)
            if ($substitutionTimeSlot->getSubstitutionClown() === $this) {
                $substitutionTimeSlot->setSubstitutionClown(null);
            }
        }

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): self
    {
        $this->email = $email;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(?string $password): self
    {
        $this->password = $password;

        return $this;
    }

    public function hasNoPassword(): bool
    {
        return is_null($this->password);
    }

    public function isAdmin(): bool
    {
        return $this->isAdmin;
    }

    public function setIsAdmin(bool $isAdmin): self
    {
        $this->isAdmin = $isAdmin;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): self
    {
        $this->isActive = $isActive;

        return $this;
    }

    /**
     * @return Collection<int, Venue>
     */
    public function getBlockedVenues(): Collection
    {
        return $this->blockedVenues;
    }

    public function addBlockedVenue(Venue $blockedVenue): static
    {
        if (!$this->blockedVenues->contains($blockedVenue)) {
            $this->blockedVenues->add($blockedVenue);
            $blockedVenue->addBlockedClown($this);
        }

        return $this;
    }

    public function removeBlockedVenue(Venue $blockedVenue): static
    {
        if ($this->blockedVenues->removeElement($blockedVenue)) {
            $blockedVenue->removeBlockedClown($this);
        }

        return $this;
    }

    public function isPrivacyPolicyAccepted(): bool
    {
        return $this->privacyPolicyAccepted;
    }

    public function setPrivacyPolicyAccepted(bool $privacyPolicyAccepted): static
    {
        $this->privacyPolicyAccepted = $privacyPolicyAccepted;

        return $this;
    }

    public function getPrivacyPolicyDateTime(): ?DateTimeImmutable
    {
        return $this->privacyPolicyDateTime;
    }

    public function setPrivacyPolicyDateTime(?DateTimeImmutable $privacyPolicyDateTime): static
    {
        $this->privacyPolicyDateTime = $privacyPolicyDateTime;

        return $this;
    }

    /**
     * @return Collection<int, ClownVenuePreference>
     */
    public function getClownVenuePreferences(): Collection
    {
        return $this->clownVenuePreferences;
    }

    public function getClownVenuePreferenceFor(Venue $venue): ?ClownVenuePreference
    {
        foreach ($this->clownVenuePreferences as $clownVenuePreference) {
            if ($clownVenuePreference->getVenue() === $venue) {
                return $clownVenuePreference;
            }
        }

        return  null;
    }

    public function addClownVenuePreference(ClownVenuePreference $clownVenuePreference): static
    {
        if (!$this->clownVenuePreferences->contains($clownVenuePreference)) {
            $this->clownVenuePreferences->add($clownVenuePreference);
            $clownVenuePreference->setClown($this);
        }

        return $this;
    }

    public function getVenuePreferenceFor(Venue $venue): Preference
    {
        $clownVenuePreference = $this->getClownVenuePreferenceFor($venue);

        return $clownVenuePreference ? $clownVenuePreference->getPreference() : Preference::OK;
    }

    /**
     * @return Collection<int, self>
     */
    public function getBlockedClowns(): Collection
    {
        return $this->blockedClowns;
    }

    public function addBlockedClown(self $blockedClown): static
    {
        if (!$this->blockedClowns->contains($blockedClown)) {
            $this->blockedClowns->add($blockedClown);
        }

        return $this;
    }

    public function removeBlockedClown(self $blockedClown): static
    {
        $this->blockedClowns->removeElement($blockedClown);

        return $this;
    }

    /**
     * @return Collection<int, self>
     */
    public function getBlockedBy(): Collection
    {
        return $this->blockedBy;
    }

    public function getCalendar(CalendarType $type): ?Calendar
    {
        foreach ($this->calendars as $calendar) {
            if ($type === $calendar->getType()) {
                return $calendar;
            }
        }

        return null;
    }

    /**
     * @return Collection<int, Calendar>
     */
    public function getCalendars(): Collection
    {
        return $this->calendars;
    }

    public function addCalendar(Calendar $calendar): static
    {
        if (!$this->calendars->contains($calendar)) {
            $this->calendars->add($calendar);
            $calendar->setClown($this);
        }

        return $this;
    }

    public function removeCalendar(Calendar $calendar): static
    {
        if ($this->calendars->removeElement($calendar)) {
            // set the owning side to null (unless already changed)
            if ($calendar->getClown() === $this) {
                $calendar->setClown(null);
            }
        }

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = $phone;

        return $this;
    }

    /**
     * @return Collection<int, Invoice>
     */
    public function getInvoices(): Collection
    {
        return $this->invoices;
    }

    public function getInvoiceFor(Month $month): ?Invoice
    {
        foreach ($this->invoices as $invoice) {
            if ($invoice->getMonth() == $month) {
                return $invoice;
            }
        }

        return null;
    }

    public function addInvoice(Invoice $invoice): static
    {
        if (!$this->invoices->contains($invoice) && !$this->invoices->exists(
            fn ($_key, Invoice $existingInvoice) => $existingInvoice->getMonth() == $invoice->getMonth()
        )
        ) {
            $this->invoices->add($invoice);
            $invoice->setClown($this);
        }

        return $this;
    }

    public function getSettings(): ?UserSettings
    {
        if (is_null($this->settings)) {
            $this->settings = new UserSettings();
            $this->settings->clown = $this;
        }

        return $this->settings;
    }

    public function setSettings(UserSettings $settings): static
    {
        // set the owning side of the relation if necessary
        if ($settings->clown !== $this) {
            $settings->clown = $this;
        }

        $this->settings = $settings;

        return $this;
    }

    /**
     * @return Collection<int, Group>
     */
    public function getGroups(): Collection
    {
        return $this->groups;
    }

    public function addGroup(Group $group): static
    {
        if (!$this->groups->contains($group)) {
            $this->groups->add($group);
            $group->addUser($this);
        }

        return $this;
    }

    public function removeGroup(Group $group): static
    {
        if ($this->groups->removeElement($group)) {
            $group->removeUser($this);
        }

        return $this;
    }
}
