<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator\Tests;

use PHPUnit\Framework\TestCase;
use PierreMiniggio\VoiceGenerator\GithubTarget;
use PierreMiniggio\VoiceGenerator\VoiceGenerator;
use PierreMiniggio\VoiceGenerator\VoiceGeneratorConfig;
use PierreMiniggio\VoiceGenerator\VoiceGeneratorFactory;

final class VoiceGeneratorConfigTest extends TestCase
{
    private function target(): GithubTarget
    {
        return new GithubTarget('fake-token', 'me', 'repo');
    }

    public function testTheDefaultsMatchTheWorkflow(): void
    {
        $config = new VoiceGeneratorConfig($this->target(), $this->target());

        $this->assertSame('generate.yml', $config->workflowFile);
        $this->assertSame('main', $config->ref);
        $this->assertSame(30, $config->refreshTimeSeconds);
        $this->assertSame(0, $config->retries);
        $this->assertSame('job', $config->outputNamePrefix);
    }

    /**
     * @dataProvider provideBadPrefixes
     */
    public function testAnOutputNamePrefixTheWorkflowWouldRefuseIsRejected(string $prefix): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new VoiceGeneratorConfig($this->target(), $this->target(), 'generate.yml', 'main', 30, 0, $prefix);
    }

    /**
     * @return array<string, array{string}>
     */
    public function provideBadPrefixes(): array
    {
        return ['empty' => [''], 'space' => ['a b'], 'dots' => ['../x'], 'too long' => [str_repeat('a', 41)]];
    }

    public function testTheTargetsDoNotShowTheirTokenWhenDumped(): void
    {
        $this->assertStringNotContainsString('fake-token', print_r($this->target(), true));
        $this->assertStringNotContainsString('fake-token', var_export($this->target(), true));
    }

    public function testTheFactoryWiresARealGeneratorWithoutTouchingTheNetwork(): void
    {
        $generator = (new VoiceGeneratorFactory())->make(new VoiceGeneratorConfig($this->target(), $this->target()));

        $this->assertInstanceOf(VoiceGenerator::class, $generator);
    }
}
