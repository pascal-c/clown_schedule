<?php

namespace App\Repository;

use App\Entity\Clown;
use App\Entity\ClownAvailability;
use App\Entity\Month;
use App\Entity\PlayDate;
use App\Entity\Week;
use App\Service\ArrayCache;
use App\Service\TimeService;
use App\Value\PlayDateFilter;
use App\Value\PlayDateType;
use App\Value\TimeSlotPeriodInterface;
use DateTimeImmutable;
use Doctrine\ORM\QueryBuilder;

class PlayDateRepository extends AbstractRepository
{
    public function __construct(private TimeService $timeService, private ArrayCache $cache)
    {
    }

    protected function getEntityName(): string
    {
        return PlayDate::class;
    }

    public function find(int $id): PlayDate
    {
        return $this->doctrineRepository->find($id);
    }

    public function all(DateTimeImmutable $since): array
    {
        return $this->doctrineRepository->createQueryBuilder('pd')
            ->where('pd.date >= :since')
            ->setParameter('since', $since)
            ->orderBy('pd.date', 'ASC')
            ->addOrderBy('pd.daytime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function byClown(Clown $clown, DateTimeImmutable $since): array
    {
        return $this->doctrineRepository->createQueryBuilder('pd')
            ->leftJoin('pd.playingClowns', 'clown')
            ->where('clown = :clown')
            ->setParameter('clown', $clown)
            ->andWhere('pd.date >= :since')
            ->setParameter('since', $since)
            ->orderBy('pd.date', 'ASC')
            ->addOrderBy('pd.daytime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function minYear(): string
    {
        return $this->doctrineRepository->createQueryBuilder('pd')
            ->select('substring(min(pd.date), 1, 4)')
            ->getQuery()
            ->getResult()[0][1] ?? $this->timeService->currentYear();
    }

    public function maxYear(): string
    {
        return $this->doctrineRepository->createQueryBuilder('pd')
            ->select('substring(max(pd.date), 1, 4)')
            ->getQuery()
            ->getResult()[0][1] ?? $this->timeService->currentYear();
    }

    /**
     * @return PlayDate[]
     */
    public function withoutVenue(?string $year, bool $onlyConfirmed = false): array
    {
        $queryBuilder =  $this->doctrineRepository->createQueryBuilder('pd')
            ->where('pd.venue IS NULL')
            ->andWhere("pd.type = '".PlayDateType::REGULAR->value."' OR pd.type = '".PlayDateType::SPECIAL->value."'")
            ->andWhere('pd.date < :firstOfNextMonth')
            ->setParameter('firstOfNextMonth', $this->timeService->firstOfNextMonth());

        if ($year) {
            $queryBuilder
                ->andWhere('pd.date >= :start')
                ->andWhere('pd.date <= :end')
                ->setParameter('start', "{$year}-01-01")
                ->setParameter('end', "{$year}-12-31");
        }

        if ($onlyConfirmed) {
            $queryBuilder
                ->andWhere('pd.status = :status_confirmed_only')
                ->setParameter('status_confirmed_only', PlayDate::STATUS_CONFIRMED);
        }

        return $queryBuilder
            ->getQuery()
            ->getResult();
    }

    public function byFilter(PlayDateFilter $filter): array
    {
        $queryBuilder = $this->doctrineRepository->createQueryBuilder('pd')
            ->where('pd.date >= :start')
            ->andWhere('pd.date <= :end')
            ->setParameter('start', "{$filter->year}-01-01")
            ->setParameter('end', "{$filter->year}-12-31");

        if ($filter->playDateType) {
            $queryBuilder
                ->andWhere('pd.type = :type')
                ->setParameter('type', $filter->playDateType->value);
        }
        if ($filter->playDateStatus) {
            $queryBuilder
                ->andWhere('pd.status = :status')
                ->setParameter('status', $filter->playDateStatus);
        }
        if ($filter->venue) {
            $queryBuilder
                ->andWhere('pd.venue = :venue')
                ->setParameter('venue', $filter->venue);
        }
        if ($filter->clown) {
            $queryBuilder->leftJoin('pd.playingClowns', 'clown')
                ->andWhere('clown = :clown')
                ->setParameter('clown', $filter->clown);
        }

        return $queryBuilder
            ->orderBy('pd.date', 'ASC')
            ->addOrderBy('pd.daytime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return PlayDate[]
     */
    public function confirmedCalculatableByMonth(Month $month): array
    {
        return $this->queryByMonth($month)
            ->andWhere("pd.type = '".PlayDateType::REGULAR->value."' OR pd.type = '".PlayDateType::SPECIAL->value."'")
            ->andWhere('pd.status = :status_confirmed')
            ->setParameter('status_confirmed', PlayDate::STATUS_CONFIRMED)
            ->getQuery()
            ->enableResultCache(2)
            ->getResult();
    }

    /**
     * @return PlayDate[]
     */
    public function confirmedNonCalculatableByMonth(Month $month): array
    {
        return $this->queryByMonth($month)
            ->andWhere("pd.type != '".PlayDateType::REGULAR->value."' AND pd.type != '".PlayDateType::SPECIAL->value."'")
            ->andWhere('pd.status = :status_confirmed')
            ->setParameter('status_confirmed', PlayDate::STATUS_CONFIRMED)
            ->getQuery()
            ->enableResultCache(2)
            ->getResult();
    }

    public function confirmedTrainingByMonth(Month $month): array
    {
        return $this->queryByMonth($month)
            ->andWhere("pd.type = '".PlayDateType::TRAINING->value."'")
            ->andWhere('pd.status = :status_confirmed')
            ->setParameter('status_confirmed', PlayDate::STATUS_CONFIRMED)
            ->getQuery()
            ->enableResultCache(2)
            ->getResult();
    }

    public function byMonth(Month $month): array
    {
        return $this->queryByMonth($month)
            ->getQuery()
            ->enableResultCache(2)
            ->getResult()
        ;
    }

    public function confirmedByMonth(Month $month): array
    {
        return $this->cache->get(
            self::class.'confirmedByMonth',
            function () use ($month): array {
                return  $this->queryByMonth($month)
                    ->andWhere('pd.status = :status_confirmed')
                    ->setParameter('status_confirmed', PlayDate::STATUS_CONFIRMED)
                    ->getQuery()
                    ->getResult();
            },
        );
    }

    public function countByClownAvailabilityAndWeek(ClownAvailability $clownAvailability, Week $week): int
    {
        return count(array_filter(
            $this->confirmedByMonth($clownAvailability->getMonth()),
            fn ($playDate) => $week == $playDate->getWeek()
                && $playDate->getPlayingClowns()->contains($clownAvailability->getClown())
        ));
    }

    public function confirmedAndPaidByMonthAndClown(Month $month, Clown $clown): array
    {
        $playDates = $this->queryByMonth($month)
            ->leftJoin('pd.playingClowns', 'clown')
            ->andWhere('pd.status = :status_confirmed')
            ->setParameter('status_confirmed', PlayDate::STATUS_CONFIRMED)
            ->andWhere('clown = :clown')
            ->setParameter('clown', $clown)
            ->getQuery()
            ->enableResultCache(1)
            ->getResult()
        ;

        return array_filter($playDates, fn (PlayDate $playDate): bool => $playDate->isPaid());
    }

    public function byMonthAndClown(Month $month, Clown $clown): array
    {
        return $this->queryByMonth($month)
            ->leftJoin('pd.playingClowns', 'clown')
            ->andWhere('clown = :clown')
            ->setParameter('clown', $clown)
            ->getQuery()
            ->enableResultCache(1)
            ->getResult()
        ;
    }

    private function queryByMonth(Month $month): QueryBuilder
    {
        return $this->doctrineRepository->createQueryBuilder('pd')
            ->where('pd.date >= :this')
            ->andWhere('pd.date < :next')
            ->setParameter('this', $month->dbFormat())
            ->setParameter('next', $month->next()->dbFormat())
            ->orderBy('pd.date', 'ASC')
            ->addOrderBy('pd.daytime', 'ASC');
    }

    public function futureConfirmedByMonth(Month $month): array
    {
        return $this->doctrineRepository->createQueryBuilder('pd')
            ->where('pd.date >= :min_date')
            ->andWhere('pd.date < :max_date')
            ->andWhere('pd.status = :status_confirmed')
            ->setParameter('min_date', max($month->dbFormat(), $this->timeService->today()->format('Y-m-d')))
            ->setParameter('max_date', $month->next()->dbFormat())
            ->setParameter('status_confirmed', PlayDate::STATUS_CONFIRMED)
            ->orderBy('pd.date', 'ASC')
            ->addOrderBy('pd.daytime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function futureByClown(Clown $clown): array
    {
        return $this->doctrineRepository->createQueryBuilder('pd')
            ->leftJoin('pd.playingClowns', 'clown')
            ->where('pd.date >= :today AND pd.date <= :max_date')
            ->andWhere('clown = :clown OR pd.type = :type_training')
            ->setParameter('type_training', PlayDateType::TRAINING->value)
            ->setParameter('today', $this->timeService->today())
            ->setParameter('max_date', $this->timeService->inThreeMonths())
            ->setParameter('clown', $clown)
            ->orderBy('pd.date', 'ASC')
            ->addOrderBy('pd.daytime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return array<PlayDate> */
    public function findConfirmedByTimeSlotPeriod(TimeSlotPeriodInterface $timeSlotPeriod): array
    {
        return $this->doctrineRepository->createQueryBuilder('pd')
            ->where('pd.type = :type_regular OR pd.type = :type_special')
            ->andWhere('pd.date = :date')
            ->andWhere('pd.daytime = :daytime OR pd.daytime = :all OR :daytime = :all')
            ->andWhere('pd.status = :status_confirmed')
            ->setParameter('date', $timeSlotPeriod->getDate())
            ->setParameter('daytime', $timeSlotPeriod->getDaytime())
            ->setParameter('all', TimeSlotPeriodInterface::ALL)
            ->setParameter('type_regular', PlayDateType::REGULAR->value)
            ->setParameter('type_special', PlayDateType::SPECIAL->value)
            ->setParameter('status_confirmed', PlayDate::STATUS_CONFIRMED)
            ->getQuery()
            ->getResult();

    }

    public function futurePlayDatesWithMissingClowns(DateTimeImmutable $until): array
    {
        $query = $this->entityManager->createQuery(
            'SELECT pd FROM App\Entity\PlayDate pd WHERE 
            pd.date >= :today AND 
            pd.date < :until AND
            (pd.type = :type_regular OR pd.type = :type_special) AND 
            pd.status = :status_confirmed AND 
            pd.neededClowns > (SELECT count(clown) FROM App\Entity\PlayDate pd2 LEFT JOIN pd2.playingClowns clown WHERE pd2.id = pd.id)
            ORDER BY pd.date ASC, pd.daytime ASC'
        )
            ->setParameter('today', $this->timeService->today())
            ->setParameter('until', $until)
            ->setParameter('type_regular', PlayDateType::REGULAR->value)
            ->setParameter('type_special', PlayDateType::SPECIAL->value)
            ->setParameter('status_confirmed', PlayDate::STATUS_CONFIRMED);

        return $query->getResult();
    }
}
