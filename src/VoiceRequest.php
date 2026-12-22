<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator;

/**
 * What to say and how. One property per workflow input; null means "let the workflow use its default"
 * (voice pierre, exaggeration 0.7, cfg_weight 0.3, ...).
 *
 * Give EITHER $textFile (path of a .txt / .md file in the PRIVATE repository, its content stays private)
 * OR $text. Inline $text is PUBLIC: the workflow inputs of a public repository are visible to everyone.
 */
final class VoiceRequest
{
    public const LANGUAGES = [
        'ar', 'da', 'de', 'el', 'en', 'es', 'fi', 'fr', 'he', 'hi', 'it', 'ja',
        'ko', 'ms', 'nl', 'no', 'pl', 'pt', 'ru', 'sv', 'sw', 'tr', 'zh',
    ];

    public const FORMATS = ['mp3', 'wav'];

    public const MAX_INLINE_TEXT = 60000;

    public function __construct(
        public ?string $textFile = null,
        public ?string $text = null,
        public ?string $voice = null,
        public ?string $language = null,
        public ?float $exaggeration = null,
        public ?float $cfgWeight = null,
        public ?float $temperature = null,
        public ?int $seed = null,
        public ?float $pauseSentence = null,
        public ?float $pauseParagraph = null,
        public ?float $loudness = null,
        public ?int $chunkMaxChars = null,
        public string $format = 'mp3',
        public ?string $privateRef = null
    ) {
    }

    public static function fromTextFile(string $textFile, ?string $voice = null, ?string $language = null): self
    {
        return new self(textFile: $textFile, voice: $voice, language: $language);
    }

    /** The text is PUBLIC (visible in the workflow inputs): use fromTextFile() for anything private. */
    public static function fromText(string $text, ?string $voice = null, ?string $language = null): self
    {
        return new self(text: $text, voice: $voice, language: $language);
    }

    /**
     * @return array<string, string> the inputs of generate.yml (workflow inputs are always strings)
     */
    public function toWorkflowInputs(string $outputName): array
    {
        $inputs = [];

        foreach ([
            'text_file' => $this->textFile,
            'text' => $this->text,
            'voice' => $this->voice,
            'language' => $this->language,
            'exaggeration' => $this->exaggeration,
            'cfg_weight' => $this->cfgWeight,
            'temperature' => $this->temperature,
            'seed' => $this->seed,
            'pause_sentence' => $this->pauseSentence,
            'pause_paragraph' => $this->pauseParagraph,
            'loudness' => $this->loudness,
            'chunk_max_chars' => $this->chunkMaxChars,
            'format' => $this->format,
            'private_ref' => $this->privateRef,
        ] as $name => $value) {
            if ($value !== null) {
                $inputs[$name] = (string) $value;
            }
        }

        $inputs['delivery'] = 'private-release';
        $inputs['output_name'] = $outputName;

        return $inputs;
    }

    /**
     * Same rules as the workflow, so that a bad request costs nothing.
     *
     * @throws InvalidVoiceRequestException
     */
    public function validate(): void
    {
        $problems = [];

        $hasText = $this->text !== null && trim($this->text) !== '';
        $hasFile = $this->textFile !== null && $this->textFile !== '';

        if ($this->text !== null && !$hasText) {
            $problems[] = 'text is empty';
        }

        if ($hasText && $hasFile) {
            $problems[] = 'give only one of text and textFile';
        } elseif (!$hasText && !$hasFile && $this->text === null) {
            $problems[] = 'give a text or a textFile';
        }

        if ($hasText && strlen($this->text) > self::MAX_INLINE_TEXT) {
            $problems[] = 'text is too long (max ' . self::MAX_INLINE_TEXT . ' characters, use textFile)';
        }

        if ($hasFile && !$this->isValidTextFile($this->textFile)) {
            $problems[] = 'textFile must be a relative .txt, .md or .markdown path with forward slashes and no ..';
        }

        if ($this->voice !== null && preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $this->voice) !== 1) {
            $problems[] = 'voice must be lowercase letters, digits, _ or - (max 40)';
        }

        if ($this->language !== null && !in_array($this->language, self::LANGUAGES, true)) {
            $problems[] = 'language is not supported';
        }

        $this->checkRange($problems, 'exaggeration', $this->exaggeration, 0.25, 2.0);
        $this->checkRange($problems, 'cfgWeight', $this->cfgWeight, 0.0, 1.0);
        $this->checkRange($problems, 'temperature', $this->temperature, 0.05, 5.0);
        $this->checkRange($problems, 'seed', $this->seed, 0, 2 ** 31 - 1);
        $this->checkRange($problems, 'pauseSentence', $this->pauseSentence, 0.0, 5.0);
        $this->checkRange($problems, 'pauseParagraph', $this->pauseParagraph, 0.0, 5.0);
        $this->checkRange($problems, 'loudness', $this->loudness, -30.0, -5.0);
        $this->checkRange($problems, 'chunkMaxChars', $this->chunkMaxChars, 50, 400);

        if (!in_array($this->format, self::FORMATS, true)) {
            $problems[] = 'format must be mp3 or wav';
        }

        if ($this->privateRef !== null && $this->privateRef !== ''
            && (preg_match('/^[A-Za-z0-9._\/][A-Za-z0-9._\/-]*$/', $this->privateRef) !== 1 || str_contains($this->privateRef, '..'))) {
            $problems[] = 'privateRef is not a valid branch, tag or commit';
        }

        if ($problems !== []) {
            throw new InvalidVoiceRequestException($problems);
        }
    }

    /**
     * @param string[] $problems
     */
    private function checkRange(array &$problems, string $name, int|float|null $value, int|float $min, int|float $max): void
    {
        if ($value !== null && ($value < $min || $value > $max || is_nan((float) $value))) {
            $problems[] = "{$name} must be between {$min} and {$max}";
        }
    }

    private function isValidTextFile(string $path): bool
    {
        return preg_match('/\.(txt|md|markdown)$/i', $path) === 1
            && !str_starts_with($path, '/')
            && !str_contains($path, '\\')
            && !in_array('..', explode('/', $path), true);
    }
}
