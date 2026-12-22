<?php

declare(strict_types=1);

$root = dirname(__DIR__);

if (is_file($root . '/vendor/autoload.php')) {
    require $root . '/vendor/autoload.php';
}

// Autoloader used when Composer's is not available: this package, then the sibling packages in the folders next to it
// (php-http-transport, php-github-api-client, ...), read from their own composer.json.
spl_autoload_register(static function (string $class) use ($root): void {
    static $map = null;

    if ($map === null) {
        $map = [];
        $packages = array_merge([$root], glob(dirname($root) . '/php-*', GLOB_ONLYDIR) ?: []);

        foreach ($packages as $package) {
            $composer = $package . '/composer.json';
            $json = is_file($composer) ? json_decode((string) file_get_contents($composer), true) : null;

            foreach (['autoload', 'autoload-dev'] as $section) {
                foreach ($json[$section]['psr-4'] ?? [] as $prefix => $directory) {
                    $map[$prefix] = $package . '/' . trim($directory, '/') . '/';
                }
            }
        }

        // Longest prefix first, so "...\\Tests\\" wins over "...\\".
        uksort($map, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
    }

    foreach ($map as $prefix => $directory) {
        if (str_starts_with($class, $prefix)) {
            $file = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});

if (!class_exists(\PHPUnit\Framework\TestCase::class)) {
    require __DIR__ . '/Support/phpunit-shim.php';
}
