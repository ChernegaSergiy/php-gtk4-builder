<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder;

/** Minimal HTTPS client on top of curl (no PHP extensions required). */
final class Http
{
    public static function get(string $url): string
    {
        return Process::run(['curl', '-fsSL', '--retry', '3', $url], null, [], false);
    }

    public static function download(string $url, string $destination): void
    {
        Filesystem::ensureDir(dirname($destination));
        $partial = $destination . '.part';
        Process::run(['curl', '-fL', '--retry', '3', '-o', $partial, $url]);
        rename($partial, $destination);
    }
}
