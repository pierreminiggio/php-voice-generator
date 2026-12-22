<?php

declare(strict_types=1);

/**
 * Looks for PHP 8.1+ syntax and functions in the PHP files of the given folders (default: src tests bin). It reads tokens, so it
 * runs on any PHP version, and it is a SAFETY NET, not a proof: the proof is the CI matrix, which runs the tests on a real PHP 8.0
 * (.github/workflows/tests.yml).
 *
 *   php bin/check-php80.php [folder...]      exit code 0: nothing found, 1: something that PHP 8.0 does not have
 *
 * It must itself stay valid PHP 8.0.
 */

$root = dirname(__DIR__);
$folders = array_slice($argv, 1) ?: ['src', 'tests', 'bin'];

$functions = [
    'array_is_list' => '8.1', 'enum_exists' => '8.1', 'fsync' => '8.1', 'fdatasync' => '8.1',
    'mb_str_pad' => '8.3', 'json_validate' => '8.3', 'str_increment' => '8.3', 'str_decrement' => '8.3',
    'mb_trim' => '8.4', 'mb_ltrim' => '8.4', 'mb_rtrim' => '8.4', 'mb_ucfirst' => '8.4', 'mb_lcfirst' => '8.4',
    'array_find' => '8.4', 'array_find_key' => '8.4', 'array_any' => '8.4', 'array_all' => '8.4',
];
$classes = ['Fiber' => '8.1', 'ReflectionEnum' => '8.1', 'ReflectionEnumBackedCase' => '8.1', 'ReflectionFiber' => '8.1', 'BackedEnum' => '8.1', 'UnitEnum' => '8.1', 'Randomizer' => '8.2'];

$problems = [];

foreach ($folders as $folder) {
    $directory = $root . '/' . $folder;

    if (!is_dir($directory)) {
        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php' || $file->getRealPath() === __FILE__ || strpos($file->getPathname(), '/vendor/') !== false) {
            continue;
        }

        foreach (scan((string) file_get_contents($file->getPathname()), $functions, $classes) as [$line, $what]) {
            $problems[] = substr($file->getPathname(), strlen($root) + 1) . ':' . $line . ': ' . $what;
        }
    }
}

if ($problems === []) {
    echo "No PHP 8.1+ construct found.\n";
    exit(0);
}

echo implode("\n", $problems) . "\n\nThese need PHP 8.1 or later: this code base must run on PHP 8.0.\n";
exit(1);

/**
 * @param array<string, string> $functions
 * @param array<string, string> $classes
 *
 * @return array<int, array{0: int, 1: string}>
 */
function scan(string $code, array $functions, array $classes): array
{
    $found = [];
    $tokens = array_values(array_filter(
        token_get_all($code),
        static fn ($token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
    ));
    $line = 1;
    /** @var array<int, bool> $stack one entry per open parenthesis: is it the parameter list of a function? */
    $stack = [];

    $text = static fn ($token): string => is_array($token) ? $token[1] : $token;
    $kind = static fn ($token): ?int => is_array($token) ? $token[0] : null;
    $enumToken = defined('T_ENUM') ? constant('T_ENUM') : -1;
    $readonlyToken = defined('T_READONLY') ? constant('T_READONLY') : -1;
    $ampersand = defined('T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG') ? constant('T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG') : -1;

    foreach ($tokens as $i => $token) {
        $line = is_array($token) ? $token[2] : $line;
        $type = $kind($token);
        $value = $text($token);
        $previous = $tokens[$i - 1] ?? null;
        $next = $tokens[$i + 1] ?? null;

        // `readonly` as a keyword is followed by a type, a modifier or a variable; a constant, method or class named like it is not.
        // (The lexer of PHP 8.1+ gives T_READONLY even for a constant of that name, so the context decides on every PHP version.)
        $isReadonly = ($type === $readonlyToken || ($type === T_STRING && strtolower($value) === 'readonly')) && $next !== null
            && (in_array($kind($next), [T_VARIABLE, T_STRING, T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT, T_CLASS, T_ARRAY, T_NAME_QUALIFIED], true) || $text($next) === '?')
            && ($previous === null || (!in_array($text($previous), ['->', '::', '?->'], true) && !in_array($kind($previous), [T_CONST, T_FUNCTION, T_CLASS, T_NAMESPACE, T_USE], true)));

        if ($isReadonly) {
            $found[] = [$line, '"readonly" (properties, 8.1; classes, 8.2)'];
        }

        $isEnum = ($type === $enumToken || ($type === T_STRING && strtolower($value) === 'enum')) && $next !== null && $kind($next) === T_STRING
            && $previous !== null && !in_array($text($previous), ['->', '::', '?->'], true) && !in_array($kind($previous), [T_FUNCTION, T_CLASS, T_NEW, T_USE, T_NAMESPACE, T_CONST], true);

        if ($isEnum) {
            $found[] = [$line, 'an enum (8.1)'];
        }

        if ($type === T_STRING && strtolower($value) === 'never' && $previous !== null && $text($previous) === ':') {
            $found[] = [$line, 'the "never" return type (8.1)'];
        }

        if ($type === T_FINAL && $next !== null && $kind($next) === T_CONST) {
            $found[] = [$line, '"final" class constant (8.1)'];
        }

        if ($type === T_LNUMBER && preg_match('/^0[oO]/', $value) === 1) {
            $found[] = [$line, 'the 0o octal prefix (8.1)'];
        }

        if ($type === T_ELLIPSIS && $previous !== null && $text($previous) === '(' && $next !== null && $text($next) === ')') {
            $found[] = [$line, 'first-class callable syntax f(...) (8.1)'];
        }

        if ($type === $ampersand && end($stack) === true) {
            $found[] = [$line, 'an intersection type (8.1)'];
        }

        if ($type === T_NEW && $previous !== null && $text($previous) === '=' && end($stack) === true) {
            $found[] = [$line, '"new" in a parameter default (8.1)'];
        }

        if ($type === T_NEW && $previous !== null && in_array($text($previous), ['static', '='], true) && staticOrConstContext($tokens, $i)) {
            $found[] = [$line, '"new" in a static variable or constant initialiser (8.1)'];
        }

        if ($type === T_STRING && $next !== null && $text($next) === '(' && isset($functions[strtolower($value)]) && ($previous === null || !in_array($text($previous), ['->', '::', 'function'], true))) {
            $found[] = [$line, strtolower($value) . '() exists only from PHP ' . $functions[strtolower($value)]];
        }

        if (in_array($type, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) && isset($classes[ltrim(substr(strrchr('\\' . $value, '\\'), 1), '\\')]) && $previous !== null && in_array($text($previous), ['new', 'extends', 'implements', '\\'], true)) {
            $found[] = [$line, $value . ' exists only from PHP ' . $classes[ltrim(substr(strrchr('\\' . $value, '\\'), 1), '\\')]];
        }

        if ($value === '(') {
            $isParameterList = false;

            if ($previous !== null) {
                $isParameterList = in_array($kind($previous), [T_FUNCTION, T_FN], true)
                    || ($kind($previous) === T_STRING && ($tokens[$i - 2] ?? null) !== null && in_array($kind($tokens[$i - 2]), [T_FUNCTION], true))
                    || ($text($previous) === '&' && ($tokens[$i - 2] ?? null) !== null && $kind($tokens[$i - 2]) === T_FUNCTION);
            }

            $stack[] = $isParameterList;
        } elseif ($value === ')') {
            array_pop($stack);
        }
    }

    return $found;
}

/** @param array<int, mixed> $tokens */
function staticOrConstContext(array $tokens, int $index): bool
{
    for ($j = $index - 1; $j >= 0 && $j > $index - 8; --$j) {
        $token = $tokens[$j];

        if (is_array($token) && in_array($token[0], [T_CONST], true)) {
            return true;
        }

        if (is_array($token) && $token[0] === T_STATIC) {
            return true;
        }

        if ($token === ';' || $token === '{' || $token === '}') {
            return false;
        }
    }

    return false;
}
