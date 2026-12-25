<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\ClownAvailability;
use App\Entity\Month;
use App\Entity\PlayDate;
use App\Entity\Week;
use App\Factory\ClownFactory;
use App\Factory\PlayDateFactory;
use App\Factory\VenueFactory;
use App\Repository\PlayDateRepository;
use App\Service\TimeService;
use App\Value\PlayDateFilter;
use App\Value\PlayDateType;
use App\Value\TimeSlotPeriod;
use App\Value\TimeSlotPeriodInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use DateTimeImmutable;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;

#[\PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations]
final class PlayDateRepositoryTest extends KernelTestCase
{
    private PlayDateRepository $repository;
    private PlayDateFactory $playDateFactory;
    private ClownFactory $clownFactory;
    private VenueFactory $venueFactory;
    private TimeService|MockObject $timeService;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = static::getContainer();
        $this->timeService = $this->createMock(TimeService::class);
        $container->set(TimeService::class, $this->timeService);
        $this->repository = $container->get(PlayDateRepository::class);

        $this->playDateFactory = $container->get(PlayDateFactory::class);
        $this->clownFactory = $container->get(ClownFactory::class);
        $this->venueFactory = $container->get(VenueFactory::class);
    }

    public function testCountByClownAvailabilityAndWeek(): void
    {
        $date = new DateTimeImmutable('2024-02-13'); // this is a tuesday
        $week = new Week($date);
        $clown = $this->clownFactory->create();
        $wrongClown = $this->clownFactory->create();

        // we have 2 Plays for this clown for this week
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-11'), playingClowns: [$clown]); // wrong week (this is Sunday before)
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-12'), playingClowns: [$wrongClown]); // wrong clown
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-12'), playingClowns: [$clown]); // correct!
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-18'), playingClowns: [$clown]); // correct!
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-19'), playingClowns: [$clown]); // wrong week (this is next Monday)

        $clownAvailability = (new ClownAvailability())
            ->setMonth(new Month($date))
            ->setClown($clown);

        $result = $this->repository->countByClownAvailabilityAndWeek($clownAvailability, $week);
        $this->assertSame(2, $result);
    }

    public function testMinMaxYear(): void
    {
        // it returns the current year if there is no playDate
        $this->timeService->method('currentYear')->willReturn('2001');
        $this->assertSame('2001', $this->repository->minYear());
        $this->assertSame('2001', $this->repository->maxYear());

        // it returns the minimum/maximum otherwise
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-11'));
        $this->playDateFactory->create(date: new DateTimeImmutable('2026-11-11'));
        $this->playDateFactory->create(date: new DateTimeImmutable('1999-06-11'));

        $this->assertSame('1999', $this->repository->minYear());
        $this->assertSame('2026', $this->repository->maxYear());
    }

    #[DataProvider('dataProviderFilter')]
    public function testByFilter(?PlayDateType $playDateType, ?string $playDateStatus, bool $hasVenue, bool $hasClown, array $expectedPlayDateKeys): void
    {
        $venue = $this->venueFactory->create();
        $clown = $this->clownFactory->create();
        $clown2 = $this->clownFactory->create();

        $year = '1984';
        $filter = new PlayDateFilter($year);
        $filter->playDateType = $playDateType;
        $filter->playDateStatus = $playDateStatus;
        $filter->venue = $hasVenue ? $venue : null;
        $filter->clown = $hasClown ? $clown : null;

        $this->playDateFactory->create(date: new DateTimeImmutable('1983-12-31')); // wrong year
        $this->playDateFactory->create(date: new DateTimeImmutable('1985-01-01')); // wrong year
        $playDates = [ // correct years
            $this->playDateFactory->create( // correct year
                date: new DateTimeImmutable('1984-01-01'),
                type: PlayDateType::SPECIAL,
                status: PlayDate::STATUS_CANCELLED,
                venue: null,
                playingClowns: [$clown],
            ),
            $this->playDateFactory->create( // correct year
                date: new DateTimeImmutable('1984-06-30'),
                type: PlayDateType::REGULAR,
                status: PlayDate::STATUS_CONFIRMED,
                venue: $venue,
                playingClowns: [$clown2],
            ),
            $this->playDateFactory->create( // correct year
                date: new DateTimeImmutable('1984-12-31'),
                type: PlayDateType::REGULAR,
                status: PlayDate::STATUS_CONFIRMED,
                venue: $venue,
                playingClowns: [$clown],
            ),
        ];

        $result = $this->repository->byFilter($filter);
        $expectedPlayDates = array_values(array_filter(
            $playDates,
            fn (int $key) => in_array($key, $expectedPlayDateKeys),
            ARRAY_FILTER_USE_KEY
        ));

        $this->assertEquals($expectedPlayDates, $result);
    }

    public static function dataProviderFilter(): Generator
    {
        yield 'when filter is empty' => [
            'playDateType' => null,
            'playDateStatus' => null,
            'hasVenue' => false,
            'hasClown' => false,
            'expectedPlayDateKeys' => [0, 1, 2],
        ];

        yield 'when some filters are set' => [
            'playDateType' => PlayDateType::REGULAR,
            'playDateStatus' => PlayDate::STATUS_CONFIRMED,
            'hasVenue' => false,
            'hasClown' => false,
            'expectedPlayDateKeys' => [1, 2],
        ];

        yield 'when all filters are set' => [
            'playDateType' => PlayDateType::REGULAR,
            'playDateStatus' => PlayDate::STATUS_CONFIRMED,
            'hasVenue' => true,
            'hasClown' => true,
            'expectedPlayDateKeys' => [2],
        ];
    }

    public function testByMonth(): void
    {
        $month = Month::build('2024-02');

        $this->playDateFactory->create(date: new DateTimeImmutable('2024-01-31')); // wrong month
        $one = $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-01')); // correct!
        $two = $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-29')); // correct!
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-03-01')); // wrong month

        $result = $this->repository->byMonth($month);
        $this->assertEqualsCanonicalizing([$one, $two], $result);
    }

    public function testCalculatableByMonth(): void
    {
        $month = Month::build('2024-02');

        $this->playDateFactory->create(date: new DateTimeImmutable('2024-01-31')); // wrong month
        $one = $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-01')); // correct!
        $two = $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-29'), type: PlayDateType::SPECIAL); // correct!
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-29'), type: PlayDateType::TRAINING); // wrong type!
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-29'), type: PlayDateType::OTHER); // wrong type!
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-03-01')); // wrong month
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-01'), status: PlayDate::STATUS_MOVED); // wrong status

        $result = $this->repository->confirmedCalculatableByMonth($month);
        $this->assertSame([$one, $two], $result);
    }

    public function testNonCalculatableByMonth(): void
    {
        $month = Month::build('2024-02');

        $this->playDateFactory->create(date: new DateTimeImmutable('2024-01-31')); // wrong month
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-01'), type: PlayDateType::REGULAR); // wrong type
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-01'), type: PlayDateType::SPECIAL); // wrong type
        $one = $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-01'), type: PlayDateType::TRAINING); // correct
        $two = $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-29'), type: PlayDateType::OTHER); // correct
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-03-01')); // wrong month
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-01'), status: PlayDate::STATUS_MOVED); // wrong status

        $result = $this->repository->confirmedNonCalculatableByMonth($month);
        $this->assertSame([$one, $two], $result);
    }

    public function testFindByTimeSlotPeriodWithDaytimeAM(): void
    {
        $timeSlotPeriod = new TimeSlotPeriod(
            date: new DateTimeImmutable('2024-02-12'),
            daytime: TimeSlotPeriodInterface::AM,
        );

        $one = $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-12'), daytime: TimeSlotPeriodInterface::AM, type: PlayDateType::SPECIAL); // correct!
        $two = $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-12'), daytime: TimeSlotPeriodInterface::ALL); // correct!
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-12'), daytime: TimeSlotPeriodInterface::PM); // wrong daytime!
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-13'), daytime: TimeSlotPeriodInterface::AM); // wrong date!
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-12'), daytime: TimeSlotPeriodInterface::AM, type: PlayDateType::TRAINING); // wrong type!
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-12'), daytime: TimeSlotPeriodInterface::AM, type: PlayDateType::OTHER); // wrong type!

        $result = $this->repository->findConfirmedByTimeSlotPeriod($timeSlotPeriod);
        $this->assertEqualsCanonicalizing([$one, $two], $result);
    }

    public function testFindByTimeSlotPeriodWithDaytimeALL(): void
    {
        $timeSlotPeriod = new TimeSlotPeriod(
            date: new DateTimeImmutable('2024-02-12'),
            daytime: TimeSlotPeriodInterface::ALL,
        );

        $one = $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-12'), daytime: TimeSlotPeriodInterface::AM); // correct!
        $two = $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-12'), daytime: TimeSlotPeriodInterface::ALL); // correct!
        $three = $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-12'), daytime: TimeSlotPeriodInterface::PM); // correct!
        $this->playDateFactory->create(date: new DateTimeImmutable('2024-02-13'), daytime: TimeSlotPeriodInterface::AM); // wrong date!

        $result = $this->repository->findConfirmedByTimeSlotPeriod($timeSlotPeriod);
        $this->assertEqualsCanonicalizing([$one, $two, $three], $result);
    }

    public function testFuturePlayDatesWithMissingClowns(): void
    {
        $this->timeService->method('today')->willReturn(new DateTimeImmutable('2025-02-12'));
        $until = new DateTimeImmutable('2025-03-01');

        $this->playDateFactory->create(date: new DateTimeImmutable('2020-02-10')); // too early
        $this->playDateFactory->create(date: new DateTimeImmutable('2025-03-01')); // too late
        $one = $this->playDateFactory->create(date: new DateTimeImmutable('2025-02-12'), type: PlayDateType::SPECIAL); // correct!
        $two = $this->playDateFactory->create(date: new DateTimeImmutable('2025-02-28'), playingClowns: [$this->clownFactory->create()]); // correct!
        $this->playDateFactory->create(date: new DateTimeImmutable('2025-02-15'), type: PlayDateType::TRAINING); // wrong type!
        $this->playDateFactory->create(date: new DateTimeImmutable('2025-02-15'), type: PlayDateType::OTHER); // wrong type!
        $this->playDateFactory->create(date: new DateTimeImmutable('2025-02-15'), status: PlayDate::STATUS_MOVED); // wrong status

        $result = $this->repository->futurePlayDatesWithMissingClowns($until);
        $this->assertSame([$one, $two], $result);
    }
}
