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

final class ConfigTest extends \PHPUnit\Framework\TestCase
{
    public function testGStreamerPluginNamesCannotContainPaths(): void
    {
        $this->expectException(ConfigException::class);
        fixtureConfig(['appimage' => ['gstreamerPlugins' => ['../playback']]]);
    }

    public function testMinimalConfigGetsDefaults(): void
    {
        $c = Config::fromArray(validConfig(), '/tmp/app');
        self::assertSame('codance', $c->slug());
        self::assertSame(['mbstring', 'json', 'phar'], $c->phpExtensions);
        self::assertSame('8.1', $c->phpMinVersion);
        self::assertSame('org.gnome.Platform//47', $c->flatpakRuntime);
        self::assertSame(['org.gnome.Platform', '47'], $c->flatpakRuntimeParts());
        self::assertSame([], $c->include);
        self::assertSame(null, $c->icon);
    }

    public function testFullExampleFromThePlanParses(): void
    {
        $c = Config::fromArray(validConfig([
            'icon' => 'assets/icon.svg',
            'include' => ['src', 'assets', 'vendor'],
            'php' => ['minVersion' => '8.1', 'extensions' => ['ffi', 'mbstring', 'json', 'phar', 'gtk4']],
            'deps' => ['rpm' => ['gstreamer1-plugins-base'], 'flatpakRuntime' => 'org.gnome.Platform//47'],
        ]), '/tmp/app');
        self::assertSame('svg', $c->iconExtension());
        self::assertSame(['ffi', 'mbstring', 'json', 'phar'], $c->phpExtensions, 'gtk4 is implicit');
        self::assertSame(['gstreamer1-plugins-base'], $c->rpmDeps);
    }

    public function testEachRequiredFieldIsEnforced(): void
    {
        foreach (['id', 'name', 'version', 'entry'] as $key) {
            $data = validConfig();
            unset($data[$key]);
            assertThrows(ConfigException::class, fn () => Config::fromArray($data, '/tmp'), $key);
        }
    }

    public function testRejectsBadIdAndVersion(): void
    {
        assertThrows(ConfigException::class, fn () => Config::fromArray(validConfig(['id' => 'codance']), '/tmp'), 'reverse-DNS');
        assertThrows(ConfigException::class, fn () => Config::fromArray(validConfig(['version' => 'v1']), '/tmp'), 'version');
    }

    public function testPathsCannotEscapeTheProject(): void
    {
        assertThrows(ConfigException::class, fn () => Config::fromArray(validConfig(['entry' => '../x']), '/tmp'), 'inside');
        assertThrows(ConfigException::class, fn () => Config::fromArray(validConfig(['entry' => '/etc/passwd']), '/tmp'), 'relative');
        assertThrows(ConfigException::class, fn () => Config::fromArray(validConfig(['include' => ['src/../../x']]), '/tmp'), 'inside');
        assertThrows(ConfigException::class, fn () => Config::fromArray(validConfig(['icon' => 'a.jpg']), '/tmp'), 'svg');
    }

    public function testRpmVersionMapsPreReleaseDashToTilde(): void
    {
        self::assertSame('1.0.0~beta.1', Config::fromArray(validConfig(['version' => '1.0.0-beta.1']), '/tmp')->rpmVersion());
    }

    public function testLoadReportsInvalidJSONAndMissingFile(): void
    {
        $dir = tempDir();
        file_put_contents("$dir/gtk4-app.json", '{nope');
        assertThrows(ConfigException::class, fn () => Config::load("$dir/gtk4-app.json"), 'not valid JSON');
        assertThrows(ConfigException::class, fn () => Config::load("$dir/missing.json"), 'not found');
        file_put_contents("$dir/gtk4-app.json", json_encode(validConfig()));
        self::assertSame(realpath($dir), Config::load("$dir/gtk4-app.json")->rootDir);
    }
}
