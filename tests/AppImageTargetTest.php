<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Target\AppImageTarget;

test('appimage: linuxdeploy command bundles php, launcher, libs and the gtk plugin', function (): void {
    $cmd = (new AppImageTarget())->linuxdeployCommand('/c/linuxdeploy', '/b/AppDir', 'hello', '/b/h.desktop', '/b/h.svg', ['/x/gtk4.so', '/x/ffi.so']);
    assertSame(['/c/linuxdeploy', '--appdir', '/b/AppDir'], array_slice($cmd, 0, 3));
    assertContains('--executable', implode(' ', $cmd));
    assertSame(['--library', '/x/gtk4.so', '--library', '/x/ffi.so'], array_slice($cmd, 9, 4));
    assertSame(['--icon-file', '/b/h.svg', '--plugin', 'gtk'], array_slice($cmd, -4));
});

test('appimage: no icon means no --icon-file', function (): void {
    $cmd = (new AppImageTarget())->linuxdeployCommand('ld', '/a', 's', '/d', null, []);
    assertTrue(!in_array('--icon-file', $cmd, true));
});

test('appimage: unavailable without the gtk4 extension, and says why', function (): void {
    if (extension_loaded('gtk4')) {
        return;
    }
    assertContains('gtk4', implode(' ', (new AppImageTarget())->missing()));
});

test('appimage: bundling a PHP that lacks a requested extension fails clearly', function (): void {
    assertThrows(RuntimeException::class, fn () => (new AppImageTarget())->sharedExtensions(fixtureConfig(), '/nonexistent'), 'not loaded');
});

test('appimage: explicit module paths must match the requested extension', function (): void {
    $php = ['extensionPaths' => ['gtk4' => '.local/gtk4.so']];
    assertSame($php['extensionPaths'], fixtureConfig(['php' => $php])->extensionPaths);
    $php['extensionPaths']['gtk4'] = 'ffi.so';
    assertThrows(RuntimeException::class, fn () => fixtureConfig(['php' => $php]), 'gtk4.so');
});

test('appimage: checksum failures preserve the existing tool', function (): void {
    $dir = tempDir();
    $url = "file://$dir/source";
    file_put_contents("$dir/source", 'new');
    file_put_contents("$dir/tool", 'old');
    $download = fn ($hash) => ChernegaSergiy\Gtk4Builder\Http::download($url, "$dir/tool", $hash);
    assertThrows(RuntimeException::class, fn () => $download(str_repeat('0', 64)), 'SHA-256');
    assertSame('old', file_get_contents("$dir/tool"));
    assertSame([], glob("$dir/*.part"));
    $download(hash('sha256', 'new'));
    assertSame('new', file_get_contents("$dir/tool"));
});
