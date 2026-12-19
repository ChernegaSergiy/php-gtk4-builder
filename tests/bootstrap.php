<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Config;
use PHPUnit\Framework\Assert;

require_once __DIR__ . '/../vendor/autoload.php';

function fixtureConfig(array $extra = [], ?string $root = null): Config
{
    return Config::fromArray($extra + [
        'id' => 'org.example.Hello', 'name' => 'Hello', 'version' => '1.0.0',
        'entry' => 'bin/hello', 'include' => ['src'],
    ], $root ?? __DIR__ . '/fixtures/app');
}

/** @param class-string<Throwable> $class */
function assertThrows(string $class, callable $fn, string $messagePart = ''): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if (!$e instanceof $class) {
            throw $e;
        }
        Assert::assertInstanceOf($class, $e);
        if ($messagePart !== '') {
            Assert::assertStringContainsString($messagePart, $e->getMessage());
        }
        return;
    }
    Assert::fail("expected $class to be thrown");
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
