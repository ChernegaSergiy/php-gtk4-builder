<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder\Target;

use ChernegaSergiy\Gtk4Builder\Config;
use ChernegaSergiy\Gtk4Builder\ConfigException;
use ChernegaSergiy\Gtk4Builder\DesktopFile;
use ChernegaSergiy\Gtk4Builder\Filesystem;
use ChernegaSergiy\Gtk4Builder\Launcher;
use ChernegaSergiy\Gtk4Builder\PhpSource;
use ChernegaSergiy\Gtk4Builder\Process;
use ChernegaSergiy\Gtk4Builder\Template;

/**
 * Builds a Flatpak bundle from a generated manifest with three modules:
 * a minimal PHP, the php-gtk4 extension and the application itself.
 */
final class FlatpakTarget implements TargetInterface
{
    private const ONIGURUMA_URL = 'https://github.com/kkos/oniguruma/releases/download/v6.9.10/onig-6.9.10.tar.gz';
    private const ONIGURUMA_SHA256 = '2a5cfc5ae259e4e97f86b68dfffc152cdaffe94e2060b770cb827238d769fc05';
    private const PHP_GTK4_URL = 'https://github.com/ChernegaSergiy/php-gtk4.git';
    private const PHP_GTK4_TAG = 'v0.2.0';

    /** Always compiled in; nothing to configure. */
    private const BUILTIN = ['core', 'date', 'hash', 'json', 'pcre', 'random', 'reflection', 'spl', 'standard', 'phar'];

    /** PHP extension => configure flags (libraries come from the GNOME runtime). */
    private const CONFIGURE = [
        'mbstring' => ['--enable-mbstring'],
        'ffi' => ['--with-ffi'],
        'ctype' => ['--enable-ctype'],
        'tokenizer' => ['--enable-tokenizer'],
        'fileinfo' => ['--enable-fileinfo'],
        'filter' => ['--enable-filter'],
        'iconv' => ['--with-iconv'],
        'intl' => ['--enable-intl'],
        'sockets' => ['--enable-sockets'],
        'pcntl' => ['--enable-pcntl'],
        'posix' => ['--enable-posix'],
        'bcmath' => ['--enable-bcmath'],
        'calendar' => ['--enable-calendar'],
        'session' => ['--enable-session'],
        'curl' => ['--with-curl'],
        'openssl' => ['--with-openssl'],
        'zlib' => ['--with-zlib'],
        'gmp' => ['--with-gmp'],
        'gettext' => ['--with-gettext'],
        'sqlite3' => ['--with-sqlite3'],
        'pdo' => ['--enable-pdo'],
        'pdo_sqlite' => ['--enable-pdo', '--with-pdo-sqlite'],
        'xml' => ['--with-libxml', '--enable-xml'],
        'dom' => ['--with-libxml', '--enable-dom'],
        'simplexml' => ['--with-libxml', '--enable-simplexml'],
        'xmlreader' => ['--with-libxml', '--enable-xmlreader'],
        'xmlwriter' => ['--with-libxml', '--enable-xmlwriter'],
    ];

    /** @param (callable(Config): PhpSource)|null $phpSource injectable for tests */
    public function __construct(private $phpSource = null)
    {
    }

    public function name(): string
    {
        return 'flatpak';
    }

    public function missing(bool $strict = false): array
    {
        $missing = [];
        foreach (['flatpak-builder', 'flatpak'] as $tool) {
            if (Process::which($tool) === null) {
                $missing[] = $tool;
            }
        }

        return $missing;
    }

    public function build(Config $config, string $phar): string
    {
        $slug = $config->slug();
        $src = $config->path('build/flatpak-src');
        $builddir = $config->path('build/flatpak');
        $repo = $config->path('build/flatpak-repo');
        $state = $config->path('build/flatpak-state');
        Filesystem::reset($src);

        Filesystem::copy($phar, "$src/$slug.phar");
        Filesystem::write("$src/" . DesktopFile::fileName($config), DesktopFile::render($config, $slug));
        Filesystem::write("$src/launcher.c", Launcher::render($config, '/app', '', ['gtk4']));
        if ($config->icon !== null) {
            Filesystem::copy($config->path($config->icon), "$src/" . $this->iconName($config));
        }

        $php = $this->phpSource !== null ? ($this->phpSource)($config) : PhpSource::resolve($config, $config->flatpak);
        $manifest = "$src/{$config->id}.yml";
        Filesystem::write($manifest, $this->manifest($config, $php));

        $command = ['flatpak-builder', '--force-clean', '--user', "--state-dir=$state", "--repo=$repo"];
        if (($config->flatpak['installDeps'] ?? true) !== false) {
            $command[] = '--install-deps-from=flathub';
        }
        Process::run([...$command, $builddir, $manifest]);

        $bundle = $config->path('dist') . '/' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $config->name) . '.flatpak';
        Filesystem::ensureDir(dirname($bundle));
        Process::run(['flatpak', 'build-bundle', $repo, $bundle, $config->id]);

        return $bundle;
    }

    public function manifest(Config $config, PhpSource $php): string
    {
        [$runtime, $branch] = $config->flatpakRuntimeParts();
        $flags = $this->configureFlags($config);

        $icon = ['command' => '', 'source' => ''];
        if ($config->icon !== null) {
            $name = $this->iconName($config);
            $dir = $config->iconExtension() === 'svg' ? 'scalable' : '512x512';
            $icon['command'] = "      - install -Dm0644 $name /app/share/icons/hicolor/$dir/apps/$name\n";
            $icon['source'] = "      - type: file\n        path: $name\n";
        }

        return Template::renderFile('flatpak.yml.tpl', [
            'id' => $config->id,
            'runtime_name' => $runtime,
            'runtime_version' => self::q($branch),
            'sdk' => preg_replace('/\.Platform$/', '.Sdk', $runtime) ?? $runtime,
            'slug' => $config->slug(),
            'finish_args' => self::list($this->finishArgs($config), 2),
            'onig_module' => in_array('mbstring', $config->phpExtensions, true) ? $this->onigurumaModule() : '',
            'php_config_opts' => self::list($flags, 3),
            'php_url' => self::q($php->url),
            'php_sha256' => self::q($php->sha256),
            'gtk4_source' => $this->gtk4Source($config),
            'icon_command' => $icon['command'],
            'icon_source' => $icon['source'],
        ]);
    }

    /** @return list<string> */
    public function configureFlags(Config $config): array
    {
        $extra = $config->flatpak['php']['configure'] ?? [];
        if (!is_array($extra)) {
            throw new ConfigException('"flatpak.php.configure" must be an array of strings');
        }
        $flags = [
            '--prefix=/app',
            '--disable-all',
            '--enable-cli',
            '--disable-cgi',
            '--disable-phpdbg',
            '--without-pear',
            '--enable-phar',
        ];
        foreach ($config->phpExtensions as $ext) {
            if (in_array($ext, self::BUILTIN, true)) {
                continue;
            }
            if (!isset(self::CONFIGURE[$ext])) {
                if ($extra !== []) {
                    continue; // the user supplies flags for it
                }
                throw new ConfigException("PHP extension \"$ext\" has no known Flatpak build flags; add them to flatpak.php.configure");
            }
            array_push($flags, ...self::CONFIGURE[$ext]);
        }
        foreach ($extra as $flag) {
            if (!is_string($flag) || !str_starts_with($flag, '--')) {
                throw new ConfigException('"flatpak.php.configure" entries must be configure flags starting with --');
            }
            $flags[] = $flag;
        }

        return array_values(array_unique($flags));
    }

    /** @return list<string> */
    private function finishArgs(Config $config): array
    {
        $args = $config->flatpak['finishArgs'] ?? ['--share=ipc', '--socket=wayland', '--socket=fallback-x11', '--device=dri'];
        if (!is_array($args) || array_filter($args, static fn ($a): bool => !is_string($a) || !str_starts_with($a, '--')) !== []) {
            throw new ConfigException('"flatpak.finishArgs" must be an array of flatpak options starting with --');
        }

        return array_values($args);
    }

    private function gtk4Source(Config $config): string
    {
        $src = $config->flatpak['phpGtk4'] ?? [];
        if (!is_array($src)) {
            throw new ConfigException('"flatpak.phpGtk4" must be an object');
        }
        if (isset($src['path'])) {
            $path = realpath($config->path((string) $src['path']));
            if ($path === false || !is_dir($path)) {
                throw new ConfigException('"flatpak.phpGtk4.path" is not a directory: ' . $src['path']);
            }

            return "      - type: dir\n        path: " . self::q($path) . "\n";
        }

        $out = "      - type: git\n        url: " . self::q((string) ($src['url'] ?? self::PHP_GTK4_URL)) . "\n";
        $ref = array_intersect_key($src, array_flip(['tag', 'branch', 'commit']));
        if ($ref === []) {
            $ref = ['tag' => self::PHP_GTK4_TAG];
        }
        foreach ($ref as $key => $value) {
            $out .= "        $key: " . self::q((string) $value) . "\n";
        }

        return $out;
    }

    private function onigurumaModule(): string
    {
        return "  - name: oniguruma\n    sources:\n      - type: archive\n        url: "
            . self::q(self::ONIGURUMA_URL) . "\n        sha256: " . self::q(self::ONIGURUMA_SHA256) . "\n";
    }

    private function iconName(Config $config): string
    {
        return $config->id . '.' . $config->iconExtension();
    }

    /** Double-quoted JSON strings are valid YAML scalars. */
    private static function q(string $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @param list<string> $items */
    private static function list(array $items, int $indent): string
    {
        $pad = str_repeat('  ', $indent);

        return implode('', array_map(static fn (string $i): string => $pad . '- ' . self::q($i) . "\n", $items));
    }
}
