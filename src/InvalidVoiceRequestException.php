<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator;

/** The request would be refused by the workflow: caught here, before a run is started. */
final class InvalidVoiceRequestException extends \InvalidArgumentException
{
    /**
     * @param string[] $problems
     */
    public function __construct(public array $problems)
    {
        parent::__construct('Invalid voice request : ' . implode(' ; ', $problems));
    }
}
