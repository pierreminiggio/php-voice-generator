<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator;

use PierreMiniggio\GithubActionRunStarter\GithubActionRunner;
use PierreMiniggio\GithubActionRunStarter\GithubActionRunStarterException;
use PierreMiniggio\GithubReleaseAssetDownloader\GithubReleaseAssetDownloader;
use PierreMiniggio\GithubReleaseDeleter\GithubReleaseDeleter;
use PierreMiniggio\GithubReleaseDetailer\GithubReleaseDetailer;

class VoiceGenerator
{
    private \Closure $idGenerator;

    /**
     * @param callable(): string|null $idGenerator unique id of a generation (letters and digits), random by default
     */
    public function __construct(
        private VoiceGeneratorConfig $config,
        private GithubActionRunner $runner,
        private GithubReleaseDetailer $releaseDetailer,
        private GithubReleaseAssetDownloader $assetDownloader,
        private GithubReleaseDeleter $releaseDeleter,
        ?callable $idGenerator = null
    ) {
        $this->idGenerator = \Closure::fromCallable(
            $idGenerator ?? static fn (): string => bin2hex(random_bytes(6))
        );
    }

    /**
     * Starts the workflow, waits for it, downloads the audio, then deletes the release (and its tag) from the private repository.
     *
     * @param string $destination a file path, or an existing folder (the file is then named after the generation)
     *
     * @throws InvalidVoiceRequestException before anything is started
     * @throws VoiceGenerationException when the run, the release or the download fails
     */
    public function generate(VoiceRequest $request, string $destination): GeneratedVoice
    {
        $request->validate();

        $outputName = $this->config->outputNamePrefix . '-' . ($this->idGenerator)();
        $fileName = $outputName . '.' . $request->format;

        try {
            $run = $this->runner->runToCompletion(
                $this->config->workflow->token(),
                $this->config->workflow->owner,
                $this->config->workflow->repo,
                $this->config->workflowFile,
                $this->config->refreshTimeSeconds,
                $this->config->retries,
                $request->toWorkflowInputs($outputName),
                $this->config->ref
            );
        } catch (GithubActionRunStarterException $e) {
            throw new VoiceGenerationException('The action did not succeed : ' . $e->getMessage(), 0, $e);
        }

        $tag = 'voice-' . $outputName . '-' . $run->id;
        $releases = $this->config->releases;

        try {
            $release = $this->releaseDetailer->findByTag($releases->token(), $releases->owner, $releases->repo, $tag);
        } catch (\Exception $e) {
            throw new VoiceGenerationException("Release {$tag} could not be read : " . $e->getMessage(), 0, $e);
        }

        $asset = $release->findAsset($fileName);

        if ($asset === null) {
            $found = array_map(static fn ($a): string => $a->name, $release->assets);

            throw new VoiceGenerationException(
                "Release {$tag} has no {$fileName} (found : " . ($found === [] ? 'nothing' : implode(', ', $found)) . ')'
            );
        }

        $path = is_dir($destination) || str_ends_with($destination, '/')
            ? rtrim($destination, '/') . '/' . $fileName
            : $destination;

        try {
            $this->assetDownloader->download($releases->token(), $releases->owner, $releases->repo, $asset->id, $path);
        } catch (\Exception $e) {
            throw new VoiceGenerationException("Download failed : {$e->getMessage()} (release {$tag} kept)", 0, $e);
        }

        $deleted = true;
        $deleteError = null;

        try {
            $this->releaseDeleter->delete($releases->token(), $releases->owner, $releases->repo, $release->id, true);
        } catch (\Exception $e) {
            $deleted = false;
            $deleteError = $e->getMessage();
        }

        return new GeneratedVoice($path, $run->id, $tag, $deleted, $deleteError);
    }
}
