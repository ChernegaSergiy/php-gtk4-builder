<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\DesktopFile;
use ChernegaSergiy\Gtk4Builder\Template;

final class TemplateTest extends \PHPUnit\Framework\TestCase
{
    public function testReplacesPlaceholdersAndRejectsUnknownOnes(): void
    {
        self::assertSame('a-b', Template::render('{{x}}-{{y}}', ['x' => 'a', 'y' => 'b']));
        assertThrows(RuntimeException::class, fn () => Template::render('{{x}}', []), 'undefined placeholder');
        assertThrows(RuntimeException::class, fn () => Template::renderFile('nope.tpl', []), 'not found');
    }

    public function testDesktopEntryHasTheExpectedKeys(): void
    {
        $desktop = DesktopFile::render(fixtureConfig(['icon' => 'a.svg', 'categories' => ['Utility', 'GTK']]), 'hello');
        self::assertStringContainsString("Name=Hello\n", $desktop);
        self::assertStringContainsString("Exec=hello\n", $desktop);
        self::assertStringContainsString("Icon=org.example.Hello\n", $desktop);
        self::assertStringContainsString("Categories=Utility;GTK;\n", $desktop);
        self::assertStringContainsString("StartupWMClass=org.example.Hello\n", $desktop);
        self::assertSame('org.example.Hello.desktop', DesktopFile::fileName(fixtureConfig()));
    }

    public function testDesktopEntryOmitsIconWithoutAnIcon(): void
    {
        self::assertTrue(!str_contains(DesktopFile::render(fixtureConfig(), 'hello'), 'Icon='));
    }
}
