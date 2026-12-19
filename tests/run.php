<?php

declare(strict_types=1);

/**
 * Dependency-free test runner: `php tests/run.php [filter]`.
 * Each tests/*Test.php file registers cases with test().
 */

require_once __DIR__ . '/../vendor/autoload.php';

final class TestFailure extends RuntimeException
{
}

/** @var array<int, array{string, callable}> $GLOBALS['__tests'] */
$GLOBALS['__tests'] = [];

function test(string $name, callable $fn): void
{
    $GLOBALS['__tests'][] = [$name, $fn];
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new TestFailure(sprintf(
            "%sexpected %s, got %s",
            $message === '' ? '' : $message . ': ',
            var_export($expected, true),
            var_export($actual, true)
        ));
    }
}

function assertTrue(mixed $value, string $message = ''): void
{
    assertSame(true, $value, $message);
}

function assertContains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        throw new TestFailure(sprintf("%s%s not found in:\n%s", $message === '' ? '' : $message . ': ', var_export($needle, true), $haystack));
    }
}

/** @param class-string<Throwable> $class */
function assertThrows(string $class, callable $fn, string $messagePart = ''): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if (!$e instanceof $class) {
            throw new TestFailure(sprintf('expected %s, got %s: %s', $class, $e::class, $e->getMessage()));
        }
        if ($messagePart !== '') {
            assertContains($messagePart, $e->getMessage());
        }
        return;
    }
    throw new TestFailure("expected $class to be thrown");
}

function tempDir(string $prefix = 'gtk4b'): string
{
    $dir = sys_get_temp_dir() . '/' . $prefix . '-' . bin2hex(random_bytes(4));
    mkdir($dir, 0777, true);
    register_shutdown_function(static function () use ($dir): void {
        if (is_dir($dir)) {
            exec('rm -rf ' . escapeshellarg($dir));
        }
    });
    return $dir;
}

$filter = $argv[1] ?? '';
foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    require $file;
}

$passed = $failed = 0;
foreach ($GLOBALS['__tests'] as [$name, $fn]) {
    if ($filter !== '' && !str_contains($name, $filter)) {
        continue;
    }
    try {
        $fn();
        $passed++;
        echo "  ok   $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  FAIL $name\n       " . str_replace("\n", "\n       ", $e->getMessage()) . "\n";
    }
}

echo sprintf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
