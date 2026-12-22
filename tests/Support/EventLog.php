<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator\Tests\Support;

/** Shared by the fakes, to check the order of the calls. */
final class EventLog
{
    /** @var array<int, array<int, mixed>> [name, ...arguments] */
    public array $events = [];

    /** @param array<int, mixed> $arguments */
    public function add(string $name, array $arguments = []): void
    {
        $this->events[] = array_merge([$name], $arguments);
    }

    /** @return string[] */
    public function names(): array
    {
        return array_map(static fn (array $event): string => $event[0], $this->events);
    }

    /** @return array<int, mixed> */
    public function first(string $name): array
    {
        foreach ($this->events as $event) {
            if ($event[0] === $name) {
                return array_slice($event, 1);
            }
        }

        throw new \LogicException("No {$name} event");
    }
}
