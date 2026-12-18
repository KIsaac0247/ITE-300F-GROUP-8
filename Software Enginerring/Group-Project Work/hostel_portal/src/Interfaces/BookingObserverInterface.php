<?php
declare(strict_types=1);

namespace App\Interfaces;

interface BookingObserverInterface
{
    public function onEvent(string $eventName, array $payload): void;
}
