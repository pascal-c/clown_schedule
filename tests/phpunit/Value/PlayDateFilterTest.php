<?php

declare(strict_types=1);

namespace App\Tests\Value;

use App\Entity\Clown;
use App\Entity\PlayDate;
use App\Entity\Venue;
use App\Value\PlayDateFilter;
use App\Value\PlayDateType;
use PHPUnit\Framework\TestCase;

final class PlayDateFilterTest extends TestCase
{
    public function testToArray(): void
    {
        $filter = new PlayDateFilter('1984');
        $this->assertSame([], $filter->toArray());

        $filter->playDateType = PlayDateType::OTHER;
        $filter->playDateStatus = PlayDate::STATUS_MOVED;
        $filter->venue = $venue = new Venue()->setId(22);
        $filter->clown = $clown = new Clown()->setId(33);

        $this->assertSame(
            [
                'playDateType' => PlayDateType::OTHER->value,
                'playDateStatus' => PlayDate::STATUS_MOVED,
                'venue' => 22,
                'clown' => 33,
            ],
            $filter->toArray()
        );
    }
}
