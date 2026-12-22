<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator;

final class VoiceGeneratorConfig
{
    /**
     * @param GithubTarget $workflow the PUBLIC repository that holds generate.yml (token: Actions read and write)
     * @param GithubTarget $releases the PRIVATE repository where the workflow publishes the audio (token: Contents read and write);
     *                               may use the same token as $workflow when that token covers both repositories
     * @param int $refreshTimeSeconds seconds between two checks of the run
     * @param int $retries how many times a failed run is started again (each retry costs a full generation)
     * @param string $outputNamePrefix start of the unique name given to each generation (letters, digits, _ and -)
     */
    public function __construct(
        public GithubTarget $workflow,
        public GithubTarget $releases,
        public string $workflowFile = 'generate.yml',
        public string $ref = 'main',
        public int $refreshTimeSeconds = 30,
        public int $retries = 0,
        public string $outputNamePrefix = 'job'
    ) {
        if (preg_match('/^[A-Za-z0-9_-]{1,40}$/', $outputNamePrefix) !== 1) {
            throw new \InvalidArgumentException('outputNamePrefix must be 1 to 40 letters, digits, _ or -');
        }
    }
}
