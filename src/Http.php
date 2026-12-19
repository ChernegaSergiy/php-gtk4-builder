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

    public static function download(string $url, string $destination, ?string $sha256 = null): void
    {
        Filesystem::ensureDir(dirname($destination));
        $partial = $destination . '.' . bin2hex(random_bytes(8)) . '.part';
        try {
            Process::run(['curl', '-fL', '--retry', '3', '-o', $partial, $url]);
            if ($sha256 !== null && hash_file('sha256', $partial) !== $sha256) {
                throw new \RuntimeException("SHA-256 mismatch for $url");
            }
            if (!rename($partial, $destination)) {
                throw new \RuntimeException("Cannot install $destination");
            }
        } finally {
            if (is_file($partial)) {
                unlink($partial);
            }
        }
    }
}
