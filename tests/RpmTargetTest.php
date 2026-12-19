<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Target\RpmTarget;

final class RpmTargetTest extends \PHPUnit\Framework\TestCase
{
    public function testSpecContainsNameRequiresAndFileLayout(): void
    {
        $spec = (new RpmTarget())->spec(fixtureConfig([
            'version' => '1.2.0-rc.1', 'icon' => 'a.svg', 'license' => 'MIT',
            'php' => ['minVersion' => '8.2', 'extensions' => ['mbstring', 'ffi']],
            'deps' => ['rpm' => ['gstreamer1-plugins-base']],
            'maintainer' => 'Ada <ada@example.org>',
        ]), new DateTimeImmutable('2026-12-19'));

        self::assertStringContainsString("Name:           hello\n", $spec);
        self::assertStringContainsString("Version:        1.2.0~rc.1\n", $spec);
        self::assertStringContainsString("License:        MIT\n", $spec);
        self::assertStringContainsString("BuildArch:      noarch\n", $spec);
        self::assertStringContainsString("Requires:       php-cli >= 8.2\n", $spec);
        foreach (['php-gtk4', 'php-mbstring', 'php-ffi', 'gstreamer1-plugins-base'] as $dep) {
            self::assertStringContainsString("Requires:       $dep\n", $spec);
        }
        self::assertStringContainsString('install -Dm0644 %{SOURCE2} %{buildroot}%{_datadir}/icons/hicolor/scalable/apps/org.example.Hello.svg', $spec);
        self::assertStringContainsString('%{_datadir}/applications/org.example.Hello.desktop', $spec);
        self::assertStringContainsString('* Sat Dec 19 2026 Ada <ada@example.org> - 1.2.0~rc.1-1', $spec);
    }

    public function testSpecWithoutAnIconHasNoIconLinesAndNoStrayPlaceholders(): void
    {
        $spec = (new RpmTarget())->spec(fixtureConfig());
        self::assertTrue(!str_contains($spec, 'SOURCE2'));
        self::assertTrue(!str_contains($spec, '{{'));
    }

    public function testPackageAProjectInAPathWithSpaces(): void
    {
        $target = new RpmTarget();
        if ($target->missing() !== []) {
            self::markTestSkipped('rpmbuild is unavailable');
        }
        $root = tempDir('Мої проєкти');
        $config = fixtureConfig([], $root);
        $phar = (new ChernegaSergiy\Gtk4Builder\PharBuilder(fixtureConfig()))->build("$root/dist");
        $package = $target->build($config, $phar);
        self::assertTrue(is_file($package));
        $files = ChernegaSergiy\Gtk4Builder\Process::capture(['rpm', '-qlp', $package]);
        self::assertStringContainsString('/usr/bin/hello', $files);
        self::assertStringContainsString('/usr/share/hello/hello.phar', $files);
    }
}
