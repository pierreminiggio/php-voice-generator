<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator;

/** The generation failed after the request was accepted. The message never holds a token or a URL. */
final class VoiceGenerationException extends \RuntimeException
{
}
