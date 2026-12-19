<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Launcher;

final class LauncherTest extends \PHPUnit\Framework\TestCase
{
    public function testOnlyOptedInAppImagesConfigureGStreamer(): void
    {
        $config = fixtureConfig(['appimage' => ['gstreamerPlugins' => ['playback', 'playback', 'wavparse']]]);
        self::assertSame(['playback', 'wavparse'], $config->gstreamerPlugins);
        $source = Launcher::render($config, '', '/usr', ['gtk4'], '/usr/lib');
        self::assertStringContainsString('%s/usr/lib/gstreamer-1.0', $source);
        self::assertStringContainsString('GST_PLUGIN_SYSTEM_PATH_1_0', $source);
        self::assertStringContainsString('/hello/gst-registry.bin', $source);
        self::assertStringNotContainsString('GST_', Launcher::render($config, '/app', '', ['gtk4']));
        self::assertStringNotContainsString('GST_', Launcher::render(fixtureConfig(), '', '/usr', ['gtk4'], '/usr/lib'));
    }

    public function testFlatpakFlavourLoadsGtk4FromApp(): void
    {
        $c = Launcher::render(fixtureConfig(), '/app', '', ['gtk4']);
        self::assertStringContainsString('root = "/app"', $c);
        self::assertStringContainsString('"%s/bin/php"', $c);
        self::assertStringContainsString('"%s/share/hello/hello.phar"', $c);
        self::assertStringContainsString('args[n++] = "extension=gtk4";', $c);
        self::assertStringContainsString('char *args[argc + 4 + 1];', $c);
        self::assertTrue(!str_contains($c, 'extdir'));
    }

    public function testAppimageFlavourSetsExtensionDirBelowAPPDIR(): void
    {
        $c = Launcher::render(fixtureConfig(), '', '/usr', ['gtk4', 'ffi'], '/usr/lib');
        self::assertStringContainsString('"extension_dir=%s/usr/lib"', $c);
        self::assertStringContainsString('args[n++] = extdir;', $c);
        self::assertStringContainsString('"%s/usr/bin/php"', $c);
        self::assertStringContainsString('args[n++] = "-n";', $c);
        self::assertStringContainsString('char *args[argc + 9 + 1];', $c);
        self::assertTrue(!str_contains($c, '{{'));
    }
}
