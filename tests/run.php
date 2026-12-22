<?php

declare(strict_types=1);

/*
 * Tiny test runner for environments without PHPUnit (see tests/Support/phpunit-shim.php).
 *
 * Usage: php tests/run.php [filter]
 *   filter: optional substring matched against "Class::method"
 *
 * With real PHPUnit installed, run vendor/bin/phpunit instead.
 */

require __DIR__ . '/bootstrap.php';

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

if (!method_exists(TestCase::class, 'shimExpectedException')) {
    fwrite(STDERR, "Real PHPUnit is installed: run vendor/bin/phpunit instead.\n");
    exit(2);
}

$filter = $argv[1] ?? null;

$files = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator(__DIR__, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    if (str_ends_with($file->getFilename(), 'Test.php')) {
        $files[] = $file->getPathname();
    }
}

sort($files);

$classesBefore = get_declared_classes();

foreach ($files as $file) {
    require_once $file;
}

$testClasses = array_values(array_filter(
    array_diff(get_declared_classes(), $classesBefore),
    static fn (string $class): bool => is_subclass_of($class, TestCase::class)
        && !(new ReflectionClass($class))->isAbstract()
));

sort($testClasses);

$total = 0;
$failures = [];

foreach ($testClasses as $class) {
    $reflection = new ReflectionClass($class);

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->isStatic() || !str_starts_with($method->getName(), 'test')) {
            continue;
        }

        $dataSets = ['' => []];

        if (preg_match('/@dataProvider\s+(\w+)/', (string) $method->getDocComment(), $matches) === 1) {
            $provider = new ReflectionMethod($class, $matches[1]);
            $provided = $provider->isStatic()
                ? $provider->invoke(null)
                : $provider->invoke($reflection->newInstance());
            $dataSets = [];

            foreach ($provided as $key => $arguments) {
                $label = ' with data set ' . (is_int($key) ? '#' . $key : '"' . $key . '"');
                $dataSets[$label] = array_values($arguments);
            }
        }

        foreach ($dataSets as $label => $arguments) {
            $name = $class . '::' . $method->getName() . $label;

            if ($filter !== null && !str_contains($name, $filter)) {
                continue;
            }

            $total++;
            $test = $reflection->newInstance();
            $thrown = null;

            try {
                $setUp = new ReflectionMethod($class, 'setUp');
                $setUp->setAccessible(true);
                $setUp->invoke($test);
                $method->invokeArgs($test, $arguments);
            } catch (Throwable $e) {
                $thrown = $e;
            }

            try {
                $tearDown = new ReflectionMethod($class, 'tearDown');
                $tearDown->setAccessible(true);
                $tearDown->invoke($test);
            } catch (Throwable $e) {
                $thrown ??= $e;
            }

            $expected = $test->shimExpectedException();
            $expectedMessage = $test->shimExpectedMessage();
            $problem = null;

            if ($expected !== null) {
                if ($thrown === null) {
                    $problem = "Expected exception $expected was not thrown.";
                } elseif (!($thrown instanceof $expected)) {
                    $problem = "Expected exception $expected but got " . get_class($thrown) . ': ' . $thrown->getMessage();
                } elseif ($expectedMessage !== null && !str_contains($thrown->getMessage(), $expectedMessage)) {
                    $problem = "Exception message '{$thrown->getMessage()}' does not contain '$expectedMessage'.";
                }
            } elseif ($thrown !== null) {
                $kind = $thrown instanceof AssertionFailedError ? 'FAIL' : 'ERROR (' . get_class($thrown) . ')';
                $problem = $kind . ': ' . $thrown->getMessage() . "\n    at " . $thrown->getFile() . ':' . $thrown->getLine();
            }

            if ($problem === null) {
                echo '.';
            } else {
                echo $thrown instanceof AssertionFailedError ? 'F' : 'E';
                $failures[] = [$name, $problem];
            }
        }
    }
}

echo "\n\n";

foreach ($failures as $index => [$name, $problem]) {
    echo ($index + 1) . ") $name\n    $problem\n\n";
}

$assertions = TestCase::$shimAssertionCount;
$failed = count($failures);

if ($failed === 0) {
    echo "OK ($total tests, $assertions assertions)\n";
    exit(0);
}

echo "FAILURES! Tests: $total, Assertions: $assertions, Failed: $failed\n";
exit(1);
