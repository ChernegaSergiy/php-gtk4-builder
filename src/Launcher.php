<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder;

/**
 * A tiny C program that execs `php -d extension=... app.phar "$@"`.
 * It replaces a shell wrapper, so packages stay free of .sh files.
 */
final class Launcher
{
    /**
     * @param string $root default root when $APPDIR is not set ("/app" for Flatpak)
     * @param string $prefix directory below the root holding bin/ lib/ share/ ("" or "/usr")
     * @param list<string> $extensions shared extensions to load with -d extension=
     * @param string|null $extensionDir absolute-below-root extension_dir, e.g. "/usr/lib"
     */
    public static function render(Config $config, string $root, string $prefix, array $extensions, ?string $extensionDir = null): string
    {
        $setup = '';
        if ($extensionDir !== null) {
            $setup = "    char extdir[PATH_MAX];\n    snprintf(extdir, sizeof extdir, \"extension_dir=%s{$extensionDir}\", root);\n";
        }

        if ($extensionDir !== null && $config->gstreamerPlugins !== []) {
            // Keep the host registry separate and scan in-process without a host plugin scanner.
            $setup .= str_replace('@slug@', $config->slug(), <<<'C'
    char plugins[PATH_MAX];
    snprintf(plugins, sizeof plugins, "%s/usr/lib/gstreamer-1.0", root);
    setenv("GST_PLUGIN_SYSTEM_PATH_1_0", plugins, 1);
    setenv("GST_REGISTRY_FORK", "no", 1);
    const char *cache = getenv("XDG_CACHE_HOME");
    const char *home = getenv("HOME");
    char registry[PATH_MAX];
    if (cache && *cache) {
        snprintf(registry, sizeof registry, "%s/@slug@/gst-registry.bin", cache);
    } else if (home && *home) {
        snprintf(registry, sizeof registry, "%s/.cache/@slug@/gst-registry.bin", home);
    } else {
        fputs("GStreamer requires HOME or XDG_CACHE_HOME\n", stderr);
        return 1;
    }
    setenv("GST_REGISTRY_1_0", registry, 1);

C);
        }

        $lines = '';
        $count = 0;
        if ($extensionDir !== null) {
            // Ignore host ini files when using a bundled extension directory.
            $lines .= "    args[n++] = \"-n\";\n    args[n++] = \"-d\";\n    args[n++] = extdir;\n";
            $count += 3;
        }
        foreach ($extensions as $ext) {
            $lines .= "    args[n++] = \"-d\";\n    args[n++] = \"extension=" . $ext . "\";\n";
            $count += 2;
        }

        return Template::renderFile('launcher.c.tpl', [
            'name' => str_replace(['*/', "\n"], '', $config->name),
            'slug' => $config->slug(),
            'root' => $root,
            'prefix' => $prefix,
            'setup' => $setup,
            'php_args' => $lines,
            'fixed' => (string) ($count + 2),
        ]);
    }

    public static function compile(string $source, string $output): void
    {
        Filesystem::ensureDir(dirname($output));
        Process::run(['gcc', '-O2', '-Wall', '-o', $output, $source]);
    }
}
