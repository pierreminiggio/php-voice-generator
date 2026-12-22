<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator\Tests\Support;

use PierreMiniggio\GithubReleaseAssetDownloader\GithubReleaseAssetDownloader;

final class FakeDownloader extends GithubReleaseAssetDownloader
{
    public function __construct(private EventLog $log, private ?\Throwable $failure = null)
    {
    }

    public function download(string $token, string $owner, string $repo, int $assetId, string $destination): string
    {
        $this->log->add('download', [$token, $owner, $repo, $assetId, $destination]);

        if ($this->failure !== null) {
            throw $this->failure;
        }

        file_put_contents($destination, 'AUDIO');

        return $destination;
    }
}
