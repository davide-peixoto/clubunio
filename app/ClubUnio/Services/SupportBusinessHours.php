<?php

namespace App\ClubUnio\Services;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** All windows are local to the service desk. Deadlines retain seconds and microseconds. */
final class SupportBusinessHours
{
    private array $days = [];

    public function __construct(private readonly array $calendar)
    {
        $previous = '00:00';
        if (empty($calendar['windows'])) {
            throw new InvalidArgumentException('Missing support hours');
        }
        foreach ($calendar['windows'] as [$start, $end]) {
            foreach ([$start, $end] as $time) {
                if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $time)) {
                    throw new InvalidArgumentException('Invalid support time');
                }
            }
            if ($start < $previous || $end <= $start) {
                throw new InvalidArgumentException('Invalid support windows');
            }
            $previous = $end;
        }
    }

    private function windows(CarbonImmutable $day): array
    {
        $date = $day->toDateString();
        if (!isset($this->days[$date])) {
            $this->days[$date] = [];
            if ($day->dayOfWeekIso <= 5 && !in_array($date, $this->calendar['holidays'], true)) {
                foreach ($this->calendar['windows'] as [$from, $to]) {
                    $this->days[$date][] = [$day->setTimeFromTimeString($from), $day->setTimeFromTimeString($to)];
                }
            }
        }

        return $this->days[$date];
    }

    public function deadline(CarbonImmutable $start, int $hours): CarbonImmutable
    {
        if ($hours < 1) {
            throw new InvalidArgumentException('Invalid response target');
        }
        $remaining = $hours * 3600 * 1000000;
        $day = $start->setTimezone($this->calendar['timezone'])->startOfDay();
        for (;; $day = $day->addDay()) {
            foreach ($this->windows($day) as [$from, $to]) {
                $from = max($from, $start);
                if ($from >= $to) {
                    continue;
                }
                $available = (int) $from->diffInMicroseconds($to);
                if ($remaining <= $available) {
                    return $from->setTimezone($this->calendar['timezone'])->addMicroseconds($remaining);
                }
                $remaining -= $available;
            }
        }
    }

    public function minutes(CarbonImmutable $start, CarbonImmutable $end): ?int
    {
        if ($end < $start) {
            return null;
        }
        $seconds = 0;
        $day = $start->setTimezone($this->calendar['timezone'])->startOfDay();
        for (; $day < $end; $day = $day->addDay()) {
            foreach ($this->windows($day) as [$from, $to]) {
                $seconds += max(0, max($from, $start)->diffInSeconds(min($to, $end)));
            }
        }

        return (int) floor($seconds / 60);
    }
}
