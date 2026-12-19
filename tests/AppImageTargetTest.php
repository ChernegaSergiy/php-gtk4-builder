<?php

declare(strict_types=1);

use ChernegaSergiy\Gtk4Builder\Target\AppImageTarget;

final class AppImageTargetTest extends \PHPUnit\Framework\TestCase
{
    public function testLinuxdeployCommandBundlesPhpLauncherLibsAndTheGtkPlugin(): void
    {
        $cmd = (new AppImageTarget())->linuxdeployCommand('/c/linuxdeploy', '/b/AppDir', 'hello', '/b/h.desktop', '/b/h.svg', ['/x/gtk4.so', '/x/ffi.so']);
        self::assertSame(['/c/linuxdeploy', '--appdir', '/b/AppDir'], array_slice($cmd, 0, 3));
        self::assertStringContainsString('--executable', implode(' ', $cmd));
        self::assertSame(['--library', '/x/gtk4.so', '--library', '/x/ffi.so'], array_slice($cmd, 9, 4));
        self::assertSame(['--icon-file', '/b/h.svg', '--plugin', 'gtk'], array_slice($cmd, -4));
    }

    public function testGtkHookLeavesThemeSelectionToLibadwaitaUnlessOverridden(): void
    {
        $target = new AppImageTarget();
        $hook = <<<'SH'
set -eu
GTK_THEME_VARIANT=light
APPIMAGE_GTK_THEME="${APPIMAGE_GTK_THEME:-"Adwaita:$GTK_THEME_VARIANT"}" # default
export GTK_THEME="$APPIMAGE_GTK_THEME" # forced
printf '%s' "${GTK_THEME:-unset}"
SH;
        $script = $target->preserveGtkTheme($hook);
        foreach ([
            [[], 'unset'],
            [['GTK_THEME=Custom'], 'Custom'],
            [['APPIMAGE_GTK_THEME=Adwaita:dark'], 'Adwaita:dark'],
        ] as [$environment, $expected]) {
            self::assertSame($expected, \ChernegaSergiy\Gtk4Builder\Process::capture(
                ['env', '-i', ...$environment, '/bin/sh', '-c', $script]
            ));
        }
        $custom = 'export GTK_THEME="$APPIMAGE_GTK_THEME"';
        self::assertSame($custom, $target->preserveGtkTheme($custom));
    }

    public function testNoIconMeansNoIconFile(): void
    {
        $cmd = (new AppImageTarget())->linuxdeployCommand('ld', '/a', 's', '/d', null, []);
        self::assertTrue(!in_array('--icon-file', $cmd, true));
    }

    public function testUnavailableWithoutTheGtk4ExtensionAndSaysWhy(): void
    {
        if (extension_loaded('gtk4')) {
            self::markTestSkipped('GTK is loaded');
        }
        self::assertStringContainsString('gtk4', implode(' ', (new AppImageTarget())->missing()));
    }

    public function testBundlingAPHPThatLacksARequestedExtensionFailsClearly(): void
    {
        $dir = tempDir();
        touch("$dir/gtk4.so");
        $config = fixtureConfig(['php' => ['extensions' => ['missing_test_extension']]]);
        $missing = extension_loaded('gtk4') ? 'missing_test_extension' : 'gtk4';
        assertThrows(
            RuntimeException::class,
            fn () => (new AppImageTarget())->sharedExtensions($config, $dir),
            'PHP extension "' . $missing . '" is not loaded'
        );
    }

    public function testExplicitModulePathsMustMatchTheRequestedExtension(): void
    {
        $php = ['extensionPaths' => ['gtk4' => '.local/gtk4.so']];
        self::assertSame($php['extensionPaths'], fixtureConfig(['php' => $php])->extensionPaths);
        $php['extensionPaths']['gtk4'] = 'ffi.so';
        assertThrows(RuntimeException::class, fn () => fixtureConfig(['php' => $php]), 'gtk4.so');
    }

    public function testChecksumFailuresPreserveTheExistingTool(): void
    {
        $dir = tempDir();
        $url = "file://$dir/source";
        file_put_contents("$dir/source", 'new');
        file_put_contents("$dir/tool", 'old');
        $download = fn ($hash) => ChernegaSergiy\Gtk4Builder\Http::download($url, "$dir/tool", $hash);
        assertThrows(RuntimeException::class, fn () => $download(str_repeat('0', 64)), 'SHA-256');
        self::assertSame('old', file_get_contents("$dir/tool"));
        self::assertSame([], glob("$dir/*.part"));
        $download(hash('sha256', 'new'));
        self::assertSame('new', file_get_contents("$dir/tool"));
    }
}
