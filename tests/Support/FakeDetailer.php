<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator\Tests\Support;

use PierreMiniggio\GithubReleaseDetailer\GithubRelease;
use PierreMiniggio\GithubReleaseDetailer\GithubReleaseAsset;
use PierreMiniggio\GithubReleaseDetailer\GithubReleaseDetailer;

final class FakeDetailer extends GithubReleaseDetailer
{
    /** @param string[] $assetNames */
    public function __construct(private EventLog $log, private array $assetNames, private ?\Throwable $failure = null)
    {
    }

    public function findByTag(string $token, string $owner, string $repo, string $tag): GithubRelease
    {
        $this->log->add('find', [$token, $owner, $repo, $tag]);

        if ($this->failure !== null) {
            throw $this->failure;
        }

        $assets = [];

        foreach ($this->assetNames as $index => $name) {
            $assets[] = new GithubReleaseAsset(700 + $index, $name, 1000);
        }

        return new GithubRelease(42, $tag, $assets);
    }
}
