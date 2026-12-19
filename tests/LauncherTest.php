<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Launcher;

final class LauncherTest extends \PHPUnit\Framework\TestCase
{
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
