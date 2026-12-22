<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator\Tests;

use PHPUnit\Framework\TestCase;
use PierreMiniggio\GithubActionRunStarter\GithubActionRunFailedException;
use PierreMiniggio\GithubApiClient\Exception\NotFoundException;
use PierreMiniggio\GithubApiClient\Exception\UnauthorizedException;
use PierreMiniggio\VoiceGenerator\GithubTarget;
use PierreMiniggio\VoiceGenerator\InvalidVoiceRequestException;
use PierreMiniggio\VoiceGenerator\Tests\Support\EventLog;
use PierreMiniggio\VoiceGenerator\Tests\Support\FakeDeleter;
use PierreMiniggio\VoiceGenerator\Tests\Support\FakeDetailer;
use PierreMiniggio\VoiceGenerator\Tests\Support\FakeDownloader;
use PierreMiniggio\VoiceGenerator\Tests\Support\FakeRunner;
use PierreMiniggio\VoiceGenerator\VoiceGenerationException;
use PierreMiniggio\VoiceGenerator\VoiceGenerator;
use PierreMiniggio\VoiceGenerator\VoiceGeneratorConfig;
use PierreMiniggio\VoiceGenerator\VoiceRequest;

final class VoiceGeneratorTest extends TestCase
{
    private string $dir = '';

    private EventLog $log;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/voice-generator-test-' . getmypid() . '-' . strlen((string) microtime());
        mkdir($this->dir);
        $this->log = new EventLog();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->dir);
    }

    private function config(): VoiceGeneratorConfig
    {
        return new VoiceGeneratorConfig(
            new GithubTarget('actions-token', 'me', 'voice-generator'),
            new GithubTarget('releases-token', 'me', 'voice-cloner')
        );
    }

    private function generator(
        ?FakeRunner $runner = null,
        ?FakeDetailer $detailer = null,
        ?FakeDownloader $downloader = null,
        ?FakeDeleter $deleter = null,
        ?VoiceGeneratorConfig $config = null
    ): VoiceGenerator {
        return new VoiceGenerator(
            $config ?? $this->config(),
            $runner ?? new FakeRunner($this->log),
            $detailer ?? new FakeDetailer($this->log, ['job-abc123.mp3']),
            $downloader ?? new FakeDownloader($this->log),
            $deleter ?? new FakeDeleter($this->log),
            static fn (): string => 'abc123'
        );
    }

    public function testItRunsTheActionDownloadsTheAudioThenDeletesTheRelease(): void
    {
        $voice = $this->generator()->generate(VoiceRequest::fromTextFile('texts/a.md'), $this->dir . '/hello.mp3');

        $this->assertSame(['run', 'find', 'download', 'delete'], $this->log->names());
        $this->assertSame($this->dir . '/hello.mp3', $voice->path);
        $this->assertSame('AUDIO', file_get_contents($voice->path));
        $this->assertSame(99, $voice->runId);
        $this->assertSame('voice-job-abc123-99', $voice->releaseTag);
        $this->assertTrue($voice->releaseDeleted);
        $this->assertNull($voice->deleteError);
    }

    public function testTheWorkflowIsStartedOnTheWorkflowRepositoryWithTheRequestInputs(): void
    {
        $this->generator()->generate(VoiceRequest::fromTextFile('texts/a.md', language: 'en'), $this->dir . '/a.mp3');

        [$token, $owner, $repo, $workflow, $refresh, $retries, $inputs, $ref] = $this->log->first('run');
        $this->assertSame(['actions-token', 'me', 'voice-generator', 'generate.yml', 30, 0, 'main'], [$token, $owner, $repo, $workflow, $refresh, $retries, $ref]);
        $this->assertSame('texts/a.md', $inputs['text_file']);
        $this->assertSame('en', $inputs['language']);
        $this->assertSame('job-abc123', $inputs['output_name']);
        $this->assertSame('private-release', $inputs['delivery']);
    }

    public function testTheReleaseIsHandledOnThePrivateRepositoryWithItsOwnToken(): void
    {
        $this->generator()->generate(VoiceRequest::fromTextFile('texts/a.md'), $this->dir . '/a.mp3');

        $this->assertSame(['releases-token', 'me', 'voice-cloner', 'voice-job-abc123-99'], $this->log->first('find'));
        $this->assertSame(['releases-token', 'me', 'voice-cloner', 700, $this->dir . '/a.mp3'], $this->log->first('download'));
        $this->assertSame(['releases-token', 'me', 'voice-cloner', 42, true], $this->log->first('delete'));
    }

    public function testADirectoryDestinationReceivesTheGeneratedFileName(): void
    {
        $voice = $this->generator()->generate(VoiceRequest::fromTextFile('texts/a.md'), $this->dir);

        $this->assertSame($this->dir . '/job-abc123.mp3', $voice->path);
    }

    public function testTheWavFormatLooksForAWavAsset(): void
    {
        $generator = $this->generator(null, new FakeDetailer($this->log, ['job-abc123.wav']));

        $voice = $generator->generate(new VoiceRequest(textFile: 'texts/a.md', format: 'wav'), $this->dir);

        $this->assertSame($this->dir . '/job-abc123.wav', $voice->path);
    }

    public function testTheSettingsOfTheConfigAreUsed(): void
    {
        $config = new VoiceGeneratorConfig(
            new GithubTarget('a', 'me', 'wf'),
            new GithubTarget('b', 'me', 'priv'),
            'other.yml',
            'dev',
            5,
            2,
            'tuto'
        );
        $detailer = new FakeDetailer($this->log, ['tuto-abc123.mp3']);

        $this->generator(null, $detailer, null, null, $config)->generate(VoiceRequest::fromText('Hi'), $this->dir);

        [, , , $workflow, $refresh, $retries, $inputs, $ref] = $this->log->first('run');
        $this->assertSame(['other.yml', 5, 2, 'dev', 'tuto-abc123'], [$workflow, $refresh, $retries, $ref, $inputs['output_name']]);
    }

    public function testAnInvalidRequestNeverStartsARun(): void
    {
        try {
            $this->generator()->generate(new VoiceRequest(textFile: 'a.md', language: 'xx'), $this->dir);
            $this->fail('Expected an exception');
        } catch (InvalidVoiceRequestException $e) {
            $this->assertSame([], $this->log->events);
        }
    }

    public function testAFailedRunIsReportedAndNothingIsTouchedOnTheReleaseSide(): void
    {
        $runner = new FakeRunner($this->log, 99, new GithubActionRunFailedException(99, 'failure'));

        try {
            $this->generator($runner)->generate(VoiceRequest::fromTextFile('a.md'), $this->dir);
            $this->fail('Expected an exception');
        } catch (VoiceGenerationException $e) {
            $this->assertStringContainsString('Run 99 failed', $e->getMessage());
            $this->assertSame(['run'], $this->log->names());
        }
    }

    public function testAMissingAudioAssetIsReportedWithWhatTheReleaseHolds(): void
    {
        $detailer = new FakeDetailer($this->log, ['other.txt']);

        try {
            $this->generator(null, $detailer)->generate(VoiceRequest::fromTextFile('a.md'), $this->dir);
            $this->fail('Expected an exception');
        } catch (VoiceGenerationException $e) {
            $this->assertStringContainsString('job-abc123.mp3', $e->getMessage());
            $this->assertStringContainsString('other.txt', $e->getMessage());
            $this->assertStringContainsString('voice-job-abc123-99', $e->getMessage());
            $this->assertSame(['run', 'find'], $this->log->names());
        }
    }

    public function testAMissingReleaseIsReported(): void
    {
        $detailer = new FakeDetailer($this->log, [], new NotFoundException('Github API error (404)', 404));

        $this->expectException(VoiceGenerationException::class);

        $this->generator(null, $detailer)->generate(VoiceRequest::fromTextFile('a.md'), $this->dir);
    }

    public function testAFailedDownloadKeepsTheReleaseAndSaysWhere(): void
    {
        $downloader = new FakeDownloader($this->log, new \RuntimeException('disk full'));

        try {
            $this->generator(null, null, $downloader)->generate(VoiceRequest::fromTextFile('a.md'), $this->dir);
            $this->fail('Expected an exception');
        } catch (VoiceGenerationException $e) {
            $this->assertStringContainsString('disk full', $e->getMessage());
            $this->assertStringContainsString('voice-job-abc123-99', $e->getMessage());
            $this->assertStringContainsString('kept', $e->getMessage());
            $this->assertSame(['run', 'find', 'download'], $this->log->names());
        }
    }

    public function testAFailedDeletionDoesNotLoseTheDownloadedAudio(): void
    {
        $deleter = new FakeDeleter($this->log, new UnauthorizedException('Github API error (403) : nope', 403));

        $voice = $this->generator(null, null, null, $deleter)->generate(VoiceRequest::fromTextFile('a.md'), $this->dir . '/a.mp3');

        $this->assertSame('AUDIO', file_get_contents($voice->path));
        $this->assertFalse($voice->releaseDeleted);
        $this->assertStringContainsString('403', (string) $voice->deleteError);
    }

    public function testNoTokenEverEndsUpInAnExceptionMessage(): void
    {
        $detailer = new FakeDetailer($this->log, ['x.txt']);

        try {
            $this->generator(null, $detailer)->generate(VoiceRequest::fromTextFile('a.md'), $this->dir);
            $this->fail('Expected an exception');
        } catch (VoiceGenerationException $e) {
            $this->assertStringNotContainsString('actions-token', $e->getMessage());
            $this->assertStringNotContainsString('releases-token', $e->getMessage());
        }
    }

    public function testEachCallGetsItsOwnOutputNameFromTheIdGenerator(): void
    {
        $ids = ['aaa', 'bbb'];
        $generator = new VoiceGenerator(
            $this->config(),
            new FakeRunner($this->log),
            new FakeDetailer($this->log, ['job-aaa.mp3', 'job-bbb.mp3']),
            new FakeDownloader($this->log),
            new FakeDeleter($this->log),
            static function () use (&$ids): string {
                return array_shift($ids);
            }
        );

        $first = $generator->generate(VoiceRequest::fromTextFile('a.md'), $this->dir);
        $second = $generator->generate(VoiceRequest::fromTextFile('a.md'), $this->dir);

        $this->assertSame('voice-job-aaa-99', $first->releaseTag);
        $this->assertSame('voice-job-bbb-99', $second->releaseTag);
    }
}
