<?php

namespace App\Component;

use App\Entity\Clown;
use App\Entity\Month;
use App\Entity\Substitution;
use App\Repository\ScheduleRepository;
use App\Repository\SubstitutionRepository;
use App\Service\AuthService;
use App\Service\ConfigService;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;
use DateTimeImmutable;

#[AsTwigComponent('show_substitution_clown')]
final class ShowSubstitutionClownComponent
{
    public ?Substitution $substitution;
    public ?Clown $currentClown;
    public bool $showIt = true;
    public bool $showSubstitutionClownWarning = false;

    public function __construct(
        private SubstitutionRepository $substitutionRepository,
        private ScheduleRepository $scheduleRepository,
        private AuthService $authService,
        private ConfigService $configService,
    ) {
    }

    public function mount(DateTimeImmutable $date, string $daytime, Month $month): void
    {
        $this->substitution = $this->substitutionRepository->find($date, $daytime);
        if (is_null($this->substitution)) {
            $this->substitution = new Substitution();
            $this->substitution->setDate($date)->setDaytime($daytime);
        }

        $this->currentClown = $this->authService->getCurrentClown();

        $schedule = $this->scheduleRepository->find($month);
        $this->showSubstitutionClownWarning = $this->configService->showWarningForMissingSubstitutions
            && $schedule->isStarted()
            && !$this->substitution->getSubstitutionClown();
        $this->showIt = $this->currentClown->isAdmin() || $schedule->isCompleted();
    }
}
