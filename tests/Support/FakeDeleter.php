<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator\Tests\Support;

use PierreMiniggio\GithubReleaseDeleter\GithubReleaseDeleter;

final class FakeDeleter extends GithubReleaseDeleter
{
    public function __construct(private EventLog $log, private ?\Throwable $failure = null)
    {
    }

    public function delete(string $token, string $owner, string $repo, int $releaseId, bool $deleteTag = false): void
    {
        $this->log->add('delete', [$token, $owner, $repo, $releaseId, $deleteTag]);

        if ($this->failure !== null) {
            throw $this->failure;
        }
    }
}
