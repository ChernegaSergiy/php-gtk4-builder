<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\DesktopFile;
use ChernegaSergiy\Gtk4Builder\Template;

test('template: replaces placeholders and rejects unknown ones', function (): void {
    assertSame('a-b', Template::render('{{x}}-{{y}}', ['x' => 'a', 'y' => 'b']));
    assertThrows(RuntimeException::class, fn () => Template::render('{{x}}', []), 'undefined placeholder');
    assertThrows(RuntimeException::class, fn () => Template::renderFile('nope.tpl', []), 'not found');
});

test('template: desktop entry has the expected keys', function (): void {
    $desktop = DesktopFile::render(fixtureConfig(['icon' => 'a.svg', 'categories' => ['Utility', 'GTK']]), 'hello');
    assertContains("Name=Hello\n", $desktop);
    assertContains("Exec=hello\n", $desktop);
    assertContains("Icon=org.example.Hello\n", $desktop);
    assertContains("Categories=Utility;GTK;\n", $desktop);
    assertContains("StartupWMClass=org.example.Hello\n", $desktop);
    assertSame('org.example.Hello.desktop', DesktopFile::fileName(fixtureConfig()));
});

test('template: desktop entry omits Icon without an icon', function (): void {
    assertTrue(!str_contains(DesktopFile::render(fixtureConfig(), 'hello'), 'Icon='));
});
