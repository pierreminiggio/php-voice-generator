<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator;

use PierreMiniggio\GithubActionRunStarter\GithubActionRunnerFactory;
use PierreMiniggio\GithubReleaseAssetDownloader\GithubReleaseAssetDownloader;
use PierreMiniggio\GithubReleaseDeleter\GithubReleaseDeleter;
use PierreMiniggio\GithubReleaseDetailer\GithubReleaseDetailer;

class VoiceGeneratorFactory
{
    public function make(VoiceGeneratorConfig $config): VoiceGenerator
    {
        return new VoiceGenerator(
            $config,
            (new GithubActionRunnerFactory())->make(),
            new GithubReleaseDetailer(),
            new GithubReleaseAssetDownloader(),
            new GithubReleaseDeleter()
        );
    }
}
