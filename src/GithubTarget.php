<?php

declare(strict_types=1);

namespace PierreMiniggio\VoiceGenerator;

/**
 * A Github repository and the token to use on it. The token is not a property of the object (it lives in a WeakMap), so
 * print_r(), var_dump(), var_export(), serialize() or an error log of this object do not show it.
 */
final class GithubTarget
{
    /** @var \WeakMap<GithubTarget, string>|null */
    private static ?\WeakMap $tokens = null;

    public function __construct(string $token, public string $owner, public string $repo)
    {
        self::$tokens ??= new \WeakMap();
        self::$tokens[$this] = $token;
    }

    public function token(): string
    {
        return self::$tokens[$this];
    }
}
