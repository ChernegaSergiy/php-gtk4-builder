<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Target\RpmTarget;

test('rpm: spec contains name, requires and file layout', function (): void {
    $spec = (new RpmTarget())->spec(fixtureConfig([
        'version' => '1.2.0-rc.1', 'icon' => 'a.svg', 'license' => 'MIT',
        'php' => ['minVersion' => '8.2', 'extensions' => ['mbstring', 'ffi']],
        'deps' => ['rpm' => ['gstreamer1-plugins-base']],
        'maintainer' => 'Ada <ada@example.org>',
    ]), new DateTimeImmutable('2026-12-19'));

    assertContains("Name:           hello\n", $spec);
    assertContains("Version:        1.2.0~rc.1\n", $spec);
    assertContains("License:        MIT\n", $spec);
    assertContains("BuildArch:      noarch\n", $spec);
    assertContains("Requires:       php-cli >= 8.2\n", $spec);
    foreach (['php-gtk4', 'php-mbstring', 'php-ffi', 'gstreamer1-plugins-base'] as $dep) {
        assertContains("Requires:       $dep\n", $spec);
    }
    assertContains('install -Dm0644 %{SOURCE2} %{buildroot}%{_datadir}/icons/hicolor/scalable/apps/org.example.Hello.svg', $spec);
    assertContains('%{_datadir}/applications/org.example.Hello.desktop', $spec);
    assertContains('* Sat Dec 19 2026 Ada <ada@example.org> - 1.2.0~rc.1-1', $spec);
});

test('rpm: spec without an icon has no icon lines and no stray placeholders', function (): void {
    $spec = (new RpmTarget())->spec(fixtureConfig());
    assertTrue(!str_contains($spec, 'SOURCE2'));
    assertTrue(!str_contains($spec, '{{'));
});

test('rpm: package a project in a path with spaces', function (): void {
    $target = new RpmTarget();
    if ($target->missing() !== []) {
        return;
    }
    $root = tempDir('Мої проєкти');
    $config = fixtureConfig([], $root);
    $phar = (new ChernegaSergiy\Gtk4Builder\PharBuilder(fixtureConfig()))->build("$root/dist");
    assertTrue(is_file($target->build($config, $phar)));
});
