<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator\Tests;

use PHPUnit\Framework\TestCase;
use PierreMiniggio\VoiceGenerator\InvalidVoiceRequestException;
use PierreMiniggio\VoiceGenerator\VoiceRequest;

final class VoiceRequestTest extends TestCase
{
    public function testOnlyWhatIsSetIsSentAndTheWorkflowKeepsItsDefaults(): void
    {
        $inputs = (new VoiceRequest(textFile: 'texts/a.md'))->toWorkflowInputs('job-1');

        $this->assertSame(
            ['text_file' => 'texts/a.md', 'format' => 'mp3', 'delivery' => 'private-release', 'output_name' => 'job-1'],
            $inputs
        );
    }

    public function testEveryOptionMapsToItsWorkflowInput(): void
    {
        $request = new VoiceRequest(
            text: 'Hello',
            voice: 'marie',
            language: 'en',
            exaggeration: 0.8,
            cfgWeight: 0.2,
            temperature: 0.7,
            seed: 7,
            pauseSentence: 0.2,
            pauseParagraph: 1.0,
            loudness: -18.0,
            chunkMaxChars: 150,
            format: 'wav',
            privateRef: 'dev'
        );

        $this->assertSame(
            [
                'text' => 'Hello',
                'voice' => 'marie',
                'language' => 'en',
                'exaggeration' => '0.8',
                'cfg_weight' => '0.2',
                'temperature' => '0.7',
                'seed' => '7',
                'pause_sentence' => '0.2',
                'pause_paragraph' => '1',
                'loudness' => '-18',
                'chunk_max_chars' => '150',
                'format' => 'wav',
                'private_ref' => 'dev',
                'delivery' => 'private-release',
                'output_name' => 'x',
            ],
            $request->toWorkflowInputs('x')
        );
    }

    public function testASeedOfZeroAndAPauseOfZeroAreSent(): void
    {
        $inputs = (new VoiceRequest(textFile: 'a.md', seed: 0, pauseSentence: 0.0, cfgWeight: 0.0))->toWorkflowInputs('x');

        $this->assertSame('0', $inputs['seed']);
        $this->assertSame('0', $inputs['pause_sentence']);
        $this->assertSame('0', $inputs['cfg_weight']);
    }

    public function testTheStaticConstructorsAreShortcuts(): void
    {
        $this->assertSame('texts/a.md', VoiceRequest::fromTextFile('texts/a.md', language: 'en')->textFile);
        $this->assertSame('en', VoiceRequest::fromTextFile('texts/a.md', language: 'en')->language);
        $this->assertSame('Salut', VoiceRequest::fromText('Salut')->text);
    }

    public function testTheAudioFileExtensionFollowsTheFormat(): void
    {
        $this->assertSame('mp3', (new VoiceRequest(text: 'a'))->format);
        $this->assertSame('wav', (new VoiceRequest(text: 'a', format: 'wav'))->format);
    }

    /**
     * @dataProvider provideInvalidRequests
     *
     * @param array<string, mixed> $arguments
     */
    public function testInvalidRequestsAreRejectedBeforeAnyRunIsStarted(array $arguments, string $expectedInMessage): void
    {
        try {
            (new \ReflectionClass(VoiceRequest::class))->newInstanceArgs($arguments)->validate();
            $this->fail('Expected an exception');
        } catch (InvalidVoiceRequestException $e) {
            $this->assertStringContainsString($expectedInMessage, implode(' | ', $e->problems));
        }
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public function provideInvalidRequests(): array
    {
        return [
            'nothing to read' => [[], 'text'],
            'both text and file' => [['text' => 'a', 'textFile' => 'b.md'], 'only one'],
            'empty text' => [['text' => '   '], 'text'],
            'too long text' => [['text' => str_repeat('a', 60001)], 'long'],
            'language' => [['text' => 'a', 'language' => 'xx'], 'language'],
            'exaggeration high' => [['text' => 'a', 'exaggeration' => 3.0], 'exaggeration'],
            'exaggeration low' => [['text' => 'a', 'exaggeration' => 0.1], 'exaggeration'],
            'cfg' => [['text' => 'a', 'cfgWeight' => 1.5], 'cfgWeight'],
            'temperature' => [['text' => 'a', 'temperature' => 0.0], 'temperature'],
            'seed' => [['text' => 'a', 'seed' => -1], 'seed'],
            'pause' => [['text' => 'a', 'pauseSentence' => 10.0], 'pauseSentence'],
            'loudness' => [['text' => 'a', 'loudness' => 5.0], 'loudness'],
            'chunk' => [['text' => 'a', 'chunkMaxChars' => 10], 'chunkMaxChars'],
            'format' => [['text' => 'a', 'format' => 'ogg'], 'format'],
            'voice' => [['text' => 'a', 'voice' => '../x'], 'voice'],
            'ref' => [['text' => 'a', 'privateRef' => '--upload-pack=x'], 'privateRef'],
            'text file extension' => [['textFile' => 'texts/a.sh'], 'textFile'],
            'text file parent' => [['textFile' => '../a.md'], 'textFile'],
        ];
    }

    public function testAllProblemsAreReportedAtOnce(): void
    {
        try {
            (new VoiceRequest(language: 'xx', exaggeration: 9.0, format: 'ogg'))->validate();
            $this->fail('Expected an exception');
        } catch (InvalidVoiceRequestException $e) {
            $this->assertGreaterThan(3, count($e->problems));
        }
    }

    public function testAValidRequestPasses(): void
    {
        (new VoiceRequest(textFile: 'texts/a.md', language: 'en', exaggeration: 0.7, seed: 0))->validate();

        $this->assertTrue(true);
    }
}
