<?php

declare(strict_types=1);

namespace PHPUnit\Framework;

/*
 * Minimal stand-in for PHPUnit 9, loaded by tests/bootstrap.php ONLY when the real
 * PHPUnit is not installed (for example where Composer cannot reach Packagist).
 * Tests are written against the real PHPUnit API, so they run unchanged under both:
 *   - with the shim:      php tests/run.php
 *   - with real PHPUnit:  vendor/bin/phpunit
 */

if (!class_exists(AssertionFailedError::class, false)) {
    class AssertionFailedError extends \Exception
    {
    }
}

if (!class_exists(TestCase::class, false)) {
    abstract class TestCase
    {
        public static int $shimAssertionCount = 0;

        private ?string $shimExpectedException = null;
        private ?string $shimExpectedMessage = null;

        protected function setUp(): void
        {
        }

        protected function tearDown(): void
        {
        }

        public function shimExpectedException(): ?string
        {
            return $this->shimExpectedException;
        }

        public function shimExpectedMessage(): ?string
        {
            return $this->shimExpectedMessage;
        }

        public function expectException(string $exception): void
        {
            $this->shimExpectedException = $exception;
        }

        public function expectExceptionMessage(string $message): void
        {
            $this->shimExpectedMessage = $message;
        }

        // Static methods of PHPUnit 9's TestCase that a test class cannot redeclare as instance methods (a helper named at() is a
        // fatal error under real PHPUnit): declared here so that this runner fails the same way.
        public static function at(int $index): void
        {
        }

        public static function any(): void
        {
        }

        public static function never(): void
        {
        }

        public static function once(): void
        {
        }

        public static function fail(string $message = ''): void
        {
            self::countAssertion();

            throw new AssertionFailedError($message);
        }

        public static function assertSame(mixed $expected, mixed $actual, string $message = ''): void
        {
            self::countAssertion();

            if ($expected !== $actual) {
                throw new AssertionFailedError(self::describe(
                    $message,
                    'Failed asserting that ' . self::export($actual) . ' is identical to ' . self::export($expected) . '.'
                ));
            }
        }

        public static function assertNotSame(mixed $expected, mixed $actual, string $message = ''): void
        {
            self::countAssertion();

            if ($expected === $actual) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that two values are not identical.'));
            }
        }

        public static function assertEquals(mixed $expected, mixed $actual, string $message = ''): void
        {
            self::countAssertion();

            if ($expected != $actual) {
                throw new AssertionFailedError(self::describe(
                    $message,
                    'Failed asserting that ' . self::export($actual) . ' matches expected ' . self::export($expected) . '.'
                ));
            }
        }

        public static function assertTrue(mixed $condition, string $message = ''): void
        {
            self::countAssertion();

            if ($condition !== true) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($condition) . ' is true.'));
            }
        }

        public static function assertFalse(mixed $condition, string $message = ''): void
        {
            self::countAssertion();

            if ($condition !== false) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($condition) . ' is false.'));
            }
        }

        public static function assertNull(mixed $actual, string $message = ''): void
        {
            self::countAssertion();

            if ($actual !== null) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($actual) . ' is null.'));
            }
        }

        public static function assertNotNull(mixed $actual, string $message = ''): void
        {
            self::countAssertion();

            if ($actual === null) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that null is not null.'));
            }
        }

        public static function assertCount(int $expectedCount, \Countable|iterable $haystack, string $message = ''): void
        {
            self::countAssertion();

            $actual = is_array($haystack) || $haystack instanceof \Countable
                ? count($haystack)
                : iterator_count($haystack);

            if ($actual !== $expectedCount) {
                throw new AssertionFailedError(self::describe($message, "Failed asserting that actual size $actual matches expected size $expectedCount."));
            }
        }

        public static function assertEmpty(mixed $actual, string $message = ''): void
        {
            self::countAssertion();

            if (!empty($actual)) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($actual) . ' is empty.'));
            }
        }

        public static function assertNotEmpty(mixed $actual, string $message = ''): void
        {
            self::countAssertion();

            if (empty($actual)) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($actual) . ' is not empty.'));
            }
        }

        public static function assertStringContainsString(string $needle, string $haystack, string $message = ''): void
        {
            self::countAssertion();

            if (!str_contains($haystack, $needle)) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($haystack) . ' contains ' . self::export($needle) . '.'));
            }
        }

        public static function assertStringContainsStringIgnoringCase(string $needle, string $haystack, string $message = ''): void
        {
            self::countAssertion();

            if (!str_contains(mb_strtolower($haystack), mb_strtolower($needle))) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($haystack) . ' contains (ignoring case) ' . self::export($needle) . '.'));
            }
        }

        public static function assertStringNotContainsString(string $needle, string $haystack, string $message = ''): void
        {
            self::countAssertion();

            if (str_contains($haystack, $needle)) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($haystack) . ' does not contain ' . self::export($needle) . '.'));
            }
        }

        public static function assertContains(mixed $needle, iterable $haystack, string $message = ''): void
        {
            self::countAssertion();

            foreach ($haystack as $item) {
                if ($item === $needle) {
                    return;
                }
            }

            throw new AssertionFailedError(self::describe($message, 'Failed asserting that the iterable contains ' . self::export($needle) . '.'));
        }

        public static function assertNotContains(mixed $needle, iterable $haystack, string $message = ''): void
        {
            self::countAssertion();

            foreach ($haystack as $item) {
                if ($item === $needle) {
                    throw new AssertionFailedError(self::describe($message, 'Failed asserting that the iterable does not contain ' . self::export($needle) . '.'));
                }
            }
        }

        public static function assertInstanceOf(string $expected, mixed $actual, string $message = ''): void
        {
            self::countAssertion();

            if (!($actual instanceof $expected)) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($actual) . " is an instance of $expected."));
            }
        }

        public static function assertGreaterThan(mixed $expected, mixed $actual, string $message = ''): void
        {
            self::countAssertion();

            if (!($actual > $expected)) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($actual) . ' is greater than ' . self::export($expected) . '.'));
            }
        }

        public static function assertLessThanOrEqual(mixed $expected, mixed $actual, string $message = ''): void
        {
            self::countAssertion();

            if (!($actual <= $expected)) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($actual) . ' is less than or equal to ' . self::export($expected) . '.'));
            }
        }

        public static function assertNotFalse(mixed $actual, string $message = ''): void
        {
            self::countAssertion();

            if ($actual === false) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that false is not false.'));
            }
        }

        public static function assertLessThan(mixed $expected, mixed $actual, string $message = ''): void
        {
            self::countAssertion();

            if (!($actual < $expected)) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($actual) . ' is less than ' . self::export($expected) . '.'));
            }
        }

        public static function assertStringStartsWith(string $prefix, string $string, string $message = ''): void
        {
            self::countAssertion();

            if (!str_starts_with($string, $prefix)) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($string) . ' starts with ' . self::export($prefix) . '.'));
            }
        }

        public static function assertStringEndsWith(string $suffix, string $string, string $message = ''): void
        {
            self::countAssertion();

            if (!str_ends_with($string, $suffix)) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that ' . self::export($string) . ' ends with ' . self::export($suffix) . '.'));
            }
        }

        public static function assertArrayNotHasKey(mixed $key, array $array, string $message = ''): void
        {
            self::countAssertion();

            if (array_key_exists($key, $array)) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that the array does not have the key ' . self::export($key) . '.'));
            }
        }

        public static function assertArrayHasKey(int|string $key, array $array, string $message = ''): void
        {
            self::countAssertion();

            if (!array_key_exists($key, $array)) {
                throw new AssertionFailedError(self::describe($message, 'Failed asserting that the array has the key ' . self::export($key) . '.'));
            }
        }

        private static function countAssertion(): void
        {
            self::$shimAssertionCount++;
        }

        private static function describe(string $message, string $default): string
        {
            return $message === '' ? $default : $message . "\n" . $default;
        }

        private static function export(mixed $value): string
        {
            if (is_object($value)) {
                return 'object of class ' . get_class($value);
            }

            $text = is_array($value)
                ? (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)
                : var_export($value, true);

            return mb_strlen($text) > 400 ? mb_substr($text, 0, 400) . '...' : $text;
        }
    }
}
