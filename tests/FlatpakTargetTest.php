<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Process;
use ChernegaSergiy\Gtk4Builder\ProcessException;

use ChernegaSergiy\Gtk4Builder\ConfigException;
use ChernegaSergiy\Gtk4Builder\PhpSource;
use ChernegaSergiy\Gtk4Builder\Target\FlatpakTarget;

function flatpakManifest(array $extra = []): string
{
    $sha = str_repeat('c', 64);

    return (new FlatpakTarget())->manifest(fixtureConfig($extra), new PhpSource('8.4.29', 'https://example.org/php.tar.xz', $sha));
}

final class FlatpakTargetTest extends \PHPUnit\Framework\TestCase
{
    public function testManifestHasRuntimeSdkAndThreeModules(): void
    {
        $m = flatpakManifest(['icon' => 'a.svg', 'php' => ['extensions' => ['mbstring']]]);
        self::assertStringContainsString("app-id: org.example.Hello\n", $m);
        self::assertStringContainsString("runtime: org.gnome.Platform\nruntime-version: \"47\"\nsdk: org.gnome.Sdk\n", $m);
        self::assertStringContainsString("command: hello\n", $m);
        foreach (['oniguruma', 'php', 'php-gtk4', 'hello'] as $module) {
            self::assertStringContainsString("  - name: $module\n", $m);
        }
        self::assertStringContainsString('- "--enable-mbstring"', $m);
        self::assertStringContainsString('- "--enable-phar"', $m);
        self::assertStringContainsString('url: "https://example.org/php.tar.xz"', $m);
        self::assertStringContainsString('tag: "v0.2.0"', $m);
        self::assertStringContainsString('install -Dm0644 org.example.Hello.svg /app/share/icons/hicolor/scalable/apps/org.example.Hello.svg', $m);
        self::assertStringContainsString('gcc -O2 -Wall -o /app/bin/hello launcher.c', $m);
    }

    public function testOnigurumaOnlyWhenMbstringIsRequested(): void
    {
        self::assertTrue(!str_contains(flatpakManifest(['php' => ['extensions' => ['json']]]), 'oniguruma'));
    }

    public function testUnknownExtensionIsAnErrorExtraFlagsArePassedThrough(): void
    {
        assertThrows(ConfigException::class, fn () => flatpakManifest(['php' => ['extensions' => ['weird']]]), 'weird');
        $m = flatpakManifest(['php' => ['extensions' => ['weird']], 'flatpak' => ['php' => ['configure' => ['--enable-weird']]]]);
        self::assertStringContainsString('- "--enable-weird"', $m);
    }

    public function testCustomPhpGtk4SourcesAndFinishArgs(): void
    {
        $m = flatpakManifest(['flatpak' => [
            'phpGtk4' => ['path' => '.'],
            'finishArgs' => ['--share=network'],
        ]]);
        self::assertStringContainsString("      - type: dir\n", $m);
        self::assertStringContainsString('- "--share=network"', $m);
        self::assertTrue(!str_contains($m, '--socket=wayland'));
        assertThrows(ConfigException::class, fn () => flatpakManifest(['flatpak' => ['finishArgs' => ['bad']]]), 'finishArgs');
    }

    public function testManifestIsValidYAML(): void
    {
        if (Process::which('python3') === null) {
            self::markTestSkipped('Python is unavailable');
        }
        try {
            Process::run(['python3', '-c', 'import yaml'], null, [], false);
        } catch (ProcessException) {
            self::markTestSkipped('PyYAML is unavailable');
        }
        $file = tempDir() . '/m.yml';
        file_put_contents($file, flatpakManifest(['icon' => 'a.png', 'php' => ['extensions' => ['mbstring', 'ffi']]]));
        self::assertSame('', Process::capture(['python3', '-c', 'import sys, yaml; d = yaml.safe_load(open(sys.argv[1])); assert len(d["modules"]) == 4', $file]));
    }
}
