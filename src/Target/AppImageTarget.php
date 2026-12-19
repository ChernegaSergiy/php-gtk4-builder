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
        'linuxdeploy' => 'https://github.com/linuxdeploy/linuxdeploy/releases/download/1-alpha-20251107-1/linuxdeploy-%s.AppImage',
        'appimagetool' => 'https://github.com/AppImage/appimagetool/releases/download/1.9.1/appimagetool-%s.AppImage',
        'linuxdeploy-plugin-gtk.sh' => 'https://raw.githubusercontent.com/linuxdeploy/linuxdeploy-plugin-gtk/7a3fbc31a9e5075073ff8790f26effbac5f84453/linuxdeploy-plugin-gtk.sh',
    ];
    private const SHA256 = [
        'linuxdeploy' => [
            'aarch64' => '620095110d693282b8ebeb244a95b5e911cf8f65f76c88b4b47d16ae6346fcff',
            'x86_64' => 'c20cd71e3a4e3b80c3483cef793cda3f4e990aca14014d23c544ca3ce1270b4d',
        ],
        'appimagetool' => [
            'aarch64' => 'f0837e7448a0c1e4e650a93bb3e85802546e60654ef287576f46c71c126a9158',
            'x86_64' => 'ed4ce84f0d9caff66f50bcca6ff6f35aae54ce8135408b3fa33abfc3cb384eb0',
        ],
        'linuxdeploy-plugin-gtk.sh' => ['any' => 'b0f4cbc684a0103a9651f0955b635eaea0096b3a66c0f5a2c2aa337960375171'],
    ];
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

        $plugins = [];
        if ($config->gstreamerPlugins !== []) {
            $dir = trim(Process::capture(['pkg-config', '--variable=pluginsdir', 'gstreamer-1.0']));
            foreach ($config->gstreamerPlugins as $name) {
                $file = "$dir/libgst$name.so";
                if (!is_file($file) || !is_readable($file)) {
                    throw new \RuntimeException("Cannot read GStreamer plugin: $file");
                }
                $plugins[] = $file;
            }
        }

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

        $plugin = $this->tool('linuxdeploy-plugin-gtk.sh');
        $env = $this->environment($arch, dirname($plugin));
        // Prefer the host patchelf for modern ELF relocations.
        if (!getenv('PATCHELF') && ($patch = Process::which('patchelf')) !== null) {
            $env['PATCHELF'] = $patch;
        }
        Process::run(
            $this->linuxdeployCommand($this->tool('linuxdeploy'), $appDir, $slug, $desktop, $icon, [...array_values($libs), ...$plugins]),
            $config->path('build'),
            $env
        );

        $hook = "$appDir/apprun-hooks/linuxdeploy-plugin-gtk.sh";
        if (is_file($hook)) {
            $script = file_get_contents($hook);
            if ($script === false) {
                throw new \RuntimeException("Cannot read GTK hook: $hook");
            }
            Filesystem::write($hook, $this->preserveGtkTheme($script), 0755);
        }

        if ($plugins !== []) {
            $dir = "$appDir/usr/lib/gstreamer-1.0";
            Filesystem::ensureDir($dir);
            foreach ($plugins as $file) {
                $name = basename($file);
                if (!is_file("$appDir/usr/lib/$name") || !symlink("../$name", "$dir/$name")) {
                    throw new \RuntimeException("Cannot deploy GStreamer plugin: $name");
                }
            }
        }

        $output = $config->path('dist') . '/' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $config->name) . "-$arch.AppImage";
        Filesystem::ensureDir(dirname($output));
        Process::run([$this->tool('appimagetool'), $appDir, $output], $config->path('build'), $env);

        return $output;
    }

    public function preserveGtkTheme(string $script): string
    {
        // The GTK plugin forces a GTK theme over libadwaita's own stylesheet.
        // Keep explicit overrides and leave other plugin versions untouched.
        $default = 'APPIMAGE_GTK_THEME="${APPIMAGE_GTK_THEME:-"Adwaita:$GTK_THEME_VARIANT"}"';
        $export = 'export GTK_THEME="$APPIMAGE_GTK_THEME"';
        if (!str_contains($script, $default) || !str_contains($script, $export)) {
            return $script;
        }

        return str_replace(
            [$default, $export],
            ['', 'if [ -n "${APPIMAGE_GTK_THEME:-}" ]; then export GTK_THEME="$APPIMAGE_GTK_THEME"; fi'],
            $script
        );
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
    private function environment(string $arch, string $pluginDir): array
    {
        return [
            'ARCH' => $arch,
            'DEPLOY_GTK_VERSION' => '4',
            'NO_STRIP' => '1', // Bundled binutils may not understand the host's ELF sections.
            'APPIMAGE_EXTRACT_AND_RUN' => '1', // no FUSE needed to run the tools
            'PATH' => $pluginDir . PATH_SEPARATOR . (string) getenv('PATH'),
        ];
    }

    private function tool(string $name): string
    {
        $found = $this->findTool($name);
        if ($found !== null) {
            return $found;
        }
        $arch = self::arch();
        $hash = self::SHA256[$name]['any'] ?? self::SHA256[$name][$arch];
        $path = Filesystem::cacheDir() . "/$hash/$name";
        Http::download(sprintf(self::TOOLS[$name], $arch), $path, $hash);
        if (!chmod($path, 0755)) {
            throw new \RuntimeException("Cannot make $name executable");
        }

        return $path;
    }

    private function findTool(string $name): ?string
    {
        $local = Process::which($name);
        if ($name === 'linuxdeploy-plugin-gtk.sh') {
            $local ??= Process::which('linuxdeploy-plugin-gtk');
        }
        if ($local !== null || self::arch() === null) {
            return $local;
        }
        $hash = self::SHA256[$name]['any'] ?? self::SHA256[$name][self::arch()];
        $cached = Filesystem::cacheDir() . "/$hash/$name";

        return is_executable($cached) && hash_file('sha256', $cached) === $hash ? $cached : null;
    }

    private static function arch(): ?string
    {
        return self::ARCHES[php_uname('m')] ?? null;
    }
}
