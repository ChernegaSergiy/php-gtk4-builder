<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Config;
use ChernegaSergiy\Gtk4Builder\ConfigException;

function validConfig(array $override = []): array
{
    return $override + [
        'id' => 'ua.chernegasergiy.Codance',
        'name' => 'Codance',
        'version' => '0.1.0',
        'entry' => 'bin/codance',
    ];
}

test('config: minimal config gets defaults', function (): void {
    $c = Config::fromArray(validConfig(), '/tmp/app');
    assertSame('codance', $c->slug());
    assertSame(['mbstring', 'json', 'phar'], $c->phpExtensions);
    assertSame('8.1', $c->phpMinVersion);
    assertSame('org.gnome.Platform//47', $c->flatpakRuntime);
    assertSame(['org.gnome.Platform', '47'], $c->flatpakRuntimeParts());
    assertSame([], $c->include);
    assertSame(null, $c->icon);
});

test('config: full example from the plan parses', function (): void {
    $c = Config::fromArray(validConfig([
        'icon' => 'assets/icon.svg',
        'include' => ['src', 'assets', 'vendor'],
        'php' => ['minVersion' => '8.1', 'extensions' => ['ffi', 'mbstring', 'json', 'phar', 'gtk4']],
        'deps' => ['rpm' => ['gstreamer1-plugins-base'], 'flatpakRuntime' => 'org.gnome.Platform//47'],
    ]), '/tmp/app');
    assertSame('svg', $c->iconExtension());
    assertSame(['ffi', 'mbstring', 'json', 'phar'], $c->phpExtensions, 'gtk4 is implicit');
    assertSame(['gstreamer1-plugins-base'], $c->rpmDeps);
});

test('config: each required field is enforced', function (): void {
    foreach (['id', 'name', 'version', 'entry'] as $key) {
        $data = validConfig();
        unset($data[$key]);
        assertThrows(ConfigException::class, fn () => Config::fromArray($data, '/tmp'), $key);
    }
});

test('config: rejects bad id and version', function (): void {
    assertThrows(ConfigException::class, fn () => Config::fromArray(validConfig(['id' => 'codance']), '/tmp'), 'reverse-DNS');
    assertThrows(ConfigException::class, fn () => Config::fromArray(validConfig(['version' => 'v1']), '/tmp'), 'version');
});

test('config: paths cannot escape the project', function (): void {
    assertThrows(ConfigException::class, fn () => Config::fromArray(validConfig(['entry' => '../x']), '/tmp'), 'inside');
    assertThrows(ConfigException::class, fn () => Config::fromArray(validConfig(['entry' => '/etc/passwd']), '/tmp'), 'relative');
    assertThrows(ConfigException::class, fn () => Config::fromArray(validConfig(['include' => ['src/../../x']]), '/tmp'), 'inside');
    assertThrows(ConfigException::class, fn () => Config::fromArray(validConfig(['icon' => 'a.jpg']), '/tmp'), 'svg');
});

test('config: rpm version maps pre-release dash to tilde', function (): void {
    assertSame('1.0.0~beta.1', Config::fromArray(validConfig(['version' => '1.0.0-beta.1']), '/tmp')->rpmVersion());
});

test('config: load() reports invalid JSON and missing file', function (): void {
    $dir = tempDir();
    file_put_contents("$dir/gtk4-app.json", '{nope');
    assertThrows(ConfigException::class, fn () => Config::load("$dir/gtk4-app.json"), 'not valid JSON');
    assertThrows(ConfigException::class, fn () => Config::load("$dir/missing.json"), 'not found');
    file_put_contents("$dir/gtk4-app.json", json_encode(validConfig()));
    assertSame(realpath($dir), Config::load("$dir/gtk4-app.json")->rootDir);
});
