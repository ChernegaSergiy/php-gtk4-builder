<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Launcher;

test('launcher: flatpak flavour loads gtk4 from /app', function (): void {
    $c = Launcher::render(fixtureConfig(), '/app', '', ['gtk4']);
    assertContains('root = "/app"', $c);
    assertContains('"%s/bin/php"', $c);
    assertContains('"%s/share/hello/hello.phar"', $c);
    assertContains('args[n++] = "extension=gtk4";', $c);
    assertContains('char *args[argc + 4 + 1];', $c);
    assertTrue(!str_contains($c, 'extdir'));
});

test('launcher: appimage flavour sets extension_dir below APPDIR', function (): void {
    $c = Launcher::render(fixtureConfig(), '', '/usr', ['gtk4', 'ffi'], '/usr/lib');
    assertContains('"extension_dir=%s/usr/lib"', $c);
    assertContains('args[n++] = extdir;', $c);
    assertContains('"%s/usr/bin/php"', $c);
    assertContains('args[n++] = "-n";', $c);
    assertContains('char *args[argc + 9 + 1];', $c);
    assertTrue(!str_contains($c, '{{'));
});
