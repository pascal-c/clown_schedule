<?php

declare(strict_types=1);

namespace App\Value;

use App\Entity\Clown;
use App\Entity\Venue;

class PlayDateFilter
{
    public string $year;
    public ?PlayDateType $playDateType = null;
    public ?string $playDateStatus = null;
    public ?Venue $venue = null;
    public ?Clown $clown = null;

    public function __construct(string $year)
    {
        $this->year = $year;
    }

    public function toArray(): array
    {
        return array_filter([
            'playDateType' => $this->playDateType?->value,
            'playDateStatus' => $this->playDateStatus,
            'venue' => $this->venue?->getId(),
            'clown' => $this->clown?->getId(),
        ]);
    }
}
