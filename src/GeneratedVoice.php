<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator;

final class GeneratedVoice
{
    public function __construct(
        public string $path,
        public int $runId,
        public string $releaseTag,
        public bool $releaseDeleted,
        public ?string $deleteError = null
    ) {
    }
}
