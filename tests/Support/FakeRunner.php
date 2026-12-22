<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator\Tests\Support;

use PierreMiniggio\GithubActionRun\GithubActionRun;
use PierreMiniggio\GithubActionRunStarter\GithubActionRunner;

final class FakeRunner extends GithubActionRunner
{
    public function __construct(private EventLog $log, private int $runId = 99, private ?\Throwable $failure = null)
    {
    }

    public function runToCompletion(
        string $token,
        string $owner,
        string $repo,
        string $workflowIdOrWorkflowFileName,
        int $refreshTime = 30,
        int $retries = 0,
        array $inputs = [],
        string $ref = 'main'
    ): GithubActionRun {
        $this->log->add('run', [$token, $owner, $repo, $workflowIdOrWorkflowFileName, $refreshTime, $retries, $inputs, $ref]);

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return new GithubActionRun($this->runId, 'completed', 'success');
    }
}
