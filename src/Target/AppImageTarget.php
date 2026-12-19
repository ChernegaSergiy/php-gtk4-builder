<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder\Target;

use ChernegaSergiy\Gtk4Builder\Config;
use ChernegaSergiy\Gtk4Builder\DesktopFile;
use ChernegaSergiy\Gtk4Builder\Filesystem;
use ChernegaSergiy\Gtk4Builder\Http;
use ChernegaSergiy\Gtk4Builder\Launcher;
use ChernegaSergiy\Gtk4Builder\Process;

/**
 * Builds an AppImage around the PHP that runs the build.
 *
 * Unlike a static micro.sfx, a regular php binary can dlopen gtk4.so, which
 * php-gtk4 needs because it is a native extension linked against GTK 4 and
 * libadwaita. linuxdeploy (with its GTK plugin) collects the shared
 * libraries, appimagetool packs the AppDir.
 */
final class AppImageTarget implements TargetInterface
{
    private const TOOLS = [
        'linuxdeploy' => 'https://github.com/linuxdeploy/linuxdeploy/releases/download/continuous/linuxdeploy-%s.AppImage',
        'appimagetool' => 'https://github.com/AppImage/appimagetool/releases/download/continuous/appimagetool-%s.AppImage',
    ];
    private const GTK_PLUGIN_URL = 'https://raw.githubusercontent.com/linuxdeploy/linuxdeploy-plugin-gtk/master/linuxdeploy-plugin-gtk.sh';
    private const ARCHES = ['x86_64' => 'x86_64', 'aarch64' => 'aarch64'];

    public function name(): string
    {
        return 'appimage';
    }

    public function missing(bool $strict = false): array
    {
        $missing = [];
        if (Process::which('gcc') === null) {
            $missing[] = 'gcc';
        }
        if (!extension_loaded('gtk4')) {
            $missing[] = 'the gtk4 PHP extension loaded in the php that runs gtk4-build';
        }
        if (self::arch() === null) {
            $missing[] = 'a supported CPU architecture (x86_64 or aarch64)';
        }
        if ($strict) {
            foreach (array_keys(self::TOOLS) as $tool) {
                if ($this->findTool($tool) === null) {
                    $missing[] = "$tool (run `gtk4-build appimage` once to download it)";
                }
            }
        }

        return $missing;
    }

    public function build(Config $config, string $phar): string
    {
        $arch = self::arch() ?? throw new \RuntimeException('Unsupported CPU architecture: ' . php_uname('m'));
        $slug = $config->slug();
        $appDir = $config->path('build/AppDir');
        Filesystem::reset($appDir);

        $php = PHP_BINARY;
        $libs = $this->sharedExtensions($config, (string) ini_get('extension_dir'));

        Filesystem::copy($php, "$appDir/usr/bin/php", 0755);
        Filesystem::copy($phar, "$appDir/usr/share/$slug/$slug.phar", 0755);

        $desktop = "$appDir/usr/share/applications/" . DesktopFile::fileName($config);
        Filesystem::write($desktop, DesktopFile::render($config, $slug));

        $icon = null;
        if ($config->icon !== null) {
            $dir = $config->iconExtension() === 'svg' ? 'scalable' : '512x512';
            $icon = "$appDir/usr/share/icons/hicolor/$dir/apps/{$config->id}.{$config->iconExtension()}";
            Filesystem::copy($config->path($config->icon), $icon);
        }

        $source = $config->path('build/appimage-launcher.c');
        Filesystem::write($source, Launcher::render($config, '', '/usr', array_keys($libs), '/usr/lib'));
        Launcher::compile($source, "$appDir/usr/bin/$slug");

        $env = $this->environment($arch);
        Process::run(
            $this->linuxdeployCommand($this->tool('linuxdeploy'), $appDir, $slug, $desktop, $icon, array_values($libs)),
            $config->path('build'),
            $env
        );

        $output = $config->path('dist') . '/' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $config->name) . "-$arch.AppImage";
        Filesystem::ensureDir(dirname($output));
        Process::run([$this->tool('appimagetool'), $appDir, $output], $config->path('build'), $env);

        return $output;
    }

    /**
     * Extensions that are separate .so files in this PHP and must travel with
     * the app: gtk4 plus any requested extension that is not compiled in.
     *
     * @return array<string, string> extension name => absolute .so path
     */
    public function sharedExtensions(Config $config, string $extensionDir): array
    {
        $libs = [];
        foreach (['gtk4', ...$config->phpExtensions] as $ext) {
            if (!extension_loaded($ext)) {
                throw new \RuntimeException("PHP extension \"$ext\" is not loaded in the php running gtk4-build");
            }
            if (isset($config->extensionPaths[$ext])) {
                $so = $config->path($config->extensionPaths[$ext]);
                if (!is_file($so) || !is_readable($so)) {
                    throw new \RuntimeException("Cannot read configured PHP extension: $so");
                }
                $libs[$ext] = $so;
                continue;
            }
            $so = rtrim($extensionDir, '/') . "/$ext.so";
            if (is_file($so)) {
                $libs[$ext] = $so;
            } elseif ($ext === 'gtk4') {
                throw new \RuntimeException("gtk4 is loaded but $so does not exist; cannot bundle the extension");
            }
        }

        return $libs;
    }

    /**
     * @param list<string> $libraries
     * @return list<string>
     */
    public function linuxdeployCommand(string $linuxdeploy, string $appDir, string $slug, string $desktop, ?string $icon, array $libraries): array
    {
        $command = [
            $linuxdeploy, '--appdir', $appDir,
            '--executable', "$appDir/usr/bin/php",
            '--executable', "$appDir/usr/bin/$slug",
            '--desktop-file', $desktop,
        ];
        foreach ($libraries as $library) {
            array_push($command, '--library', $library);
        }
        if ($icon !== null) {
            array_push($command, '--icon-file', $icon);
        }
        array_push($command, '--plugin', 'gtk');

        return $command;
    }

    /** @return array<string, string> */
    private function environment(string $arch): array
    {
        return [
            'ARCH' => $arch,
            'DEPLOY_GTK_VERSION' => '4',
            'APPIMAGE_EXTRACT_AND_RUN' => '1', // no FUSE needed to run the tools
            'PATH' => Filesystem::cacheDir() . PATH_SEPARATOR . (string) getenv('PATH'),
        ];
    }

    private function tool(string $name): string
    {
        $found = $this->findTool($name);
        if ($found !== null) {
            $this->ensureGtkPlugin();

            return $found;
        }

        $arch = self::arch() ?? 'x86_64';
        $path = Filesystem::cacheDir() . "/$name";
        Http::download(sprintf(self::TOOLS[$name], $arch), $path);
        chmod($path, 0755);
        $this->ensureGtkPlugin();

        return $path;
    }

    private function findTool(string $name): ?string
    {
        $cached = Filesystem::cacheDir() . "/$name";

        return Process::which($name) ?? (is_executable($cached) ? $cached : null);
    }

    private function ensureGtkPlugin(): void
    {
        if (Process::which('linuxdeploy-plugin-gtk') !== null || Process::which('linuxdeploy-plugin-gtk.sh') !== null) {
            return;
        }
        $plugin = Filesystem::cacheDir() . '/linuxdeploy-plugin-gtk.sh';
        if (!is_executable($plugin)) {
            Http::download(self::GTK_PLUGIN_URL, $plugin);
            chmod($plugin, 0755);
        }
    }

    private static function arch(): ?string
    {
        return self::ARCHES[php_uname('m')] ?? null;
    }
}
