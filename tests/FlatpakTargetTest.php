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

test('flatpak: manifest has runtime, sdk and three modules', function (): void {
    $m = flatpakManifest(['icon' => 'a.svg', 'php' => ['extensions' => ['mbstring']]]);
    assertContains("app-id: org.example.Hello\n", $m);
    assertContains("runtime: org.gnome.Platform\nruntime-version: \"47\"\nsdk: org.gnome.Sdk\n", $m);
    assertContains("command: hello\n", $m);
    foreach (['oniguruma', 'php', 'php-gtk4', 'hello'] as $module) {
        assertContains("  - name: $module\n", $m);
    }
    assertContains('- "--enable-mbstring"', $m);
    assertContains('- "--enable-phar"', $m);
    assertContains('url: "https://example.org/php.tar.xz"', $m);
    assertContains('tag: "v0.2.0"', $m);
    assertContains('install -Dm0644 org.example.Hello.svg /app/share/icons/hicolor/scalable/apps/org.example.Hello.svg', $m);
    assertContains('gcc -O2 -Wall -o /app/bin/hello launcher.c', $m);
});

test('flatpak: oniguruma only when mbstring is requested', function (): void {
    assertTrue(!str_contains(flatpakManifest(['php' => ['extensions' => ['json']]]), 'oniguruma'));
});

test('flatpak: unknown extension is an error, extra flags are passed through', function (): void {
    assertThrows(ConfigException::class, fn () => flatpakManifest(['php' => ['extensions' => ['weird']]]), 'weird');
    $m = flatpakManifest(['php' => ['extensions' => ['weird']], 'flatpak' => ['php' => ['configure' => ['--enable-weird']]]]);
    assertContains('- "--enable-weird"', $m);
});

test('flatpak: custom php-gtk4 sources and finish args', function (): void {
    $m = flatpakManifest(['flatpak' => [
        'phpGtk4' => ['path' => '.'],
        'finishArgs' => ['--share=network'],
    ]]);
    assertContains("      - type: dir\n", $m);
    assertContains('- "--share=network"', $m);
    assertTrue(!str_contains($m, '--socket=wayland'));
    assertThrows(ConfigException::class, fn () => flatpakManifest(['flatpak' => ['finishArgs' => ['bad']]]), 'finishArgs');
});

test('flatpak: manifest is valid YAML', function (): void {
    if (Process::which('python3') === null) {
        return;
    }
    try {
        Process::run(['python3', '-c', 'import yaml'], null, [], false);
    } catch (ProcessException) {
        return; // PyYAML not installed: nothing to check with
    }
    $file = tempDir() . '/m.yml';
    file_put_contents($file, flatpakManifest(['icon' => 'a.png', 'php' => ['extensions' => ['mbstring', 'ffi']]]));
    Process::run(['python3', '-c', 'import sys, yaml; d = yaml.safe_load(open(sys.argv[1])); assert len(d["modules"]) == 4', $file], null, [], false);
});
