<?php

namespace App\Tests\Entity;

use App\Entity\EventType;
use PHPUnit\Framework\TestCase;

class EventTypeTest extends TestCase
{
    public function testGetOpenEventValuesMatchesStatuses(): void
    {
        $openValues = EventType::getOpenEventValues();

        foreach ($openValues as $value) {
            $this->assertSame(EventType::STATUS_OPEN, EventType::from($value)->getStatus());
        }

        $manual = [];
        foreach (EventType::cases() as $eventType) {
            if ($eventType->getStatus() === EventType::STATUS_OPEN) {
                $manual[] = $eventType->value;
            }
        }

        sort($manual);
        $sortedOpen = $openValues;
        sort($sortedOpen);

        $this->assertSame($manual, $sortedOpen);
    }
}

