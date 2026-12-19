<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder;

/** Small helpers shared by the builders. */
final class Filesystem
{
    public static function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create directory: $dir");
        }
    }

    /** Removes a file or a whole tree. Symlinks are unlinked, never followed. */
    public static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                self::remove($path . '/' . $item);
            }
        }
        rmdir($path);
    }

    /** Removes and recreates a directory. */
    public static function reset(string $dir): void
    {
        self::remove($dir);
        self::ensureDir($dir);
    }

    public static function write(string $file, string $contents, int $mode = 0644): void
    {
        self::ensureDir(dirname($file));
        if (file_put_contents($file, $contents) === false) {
            throw new \RuntimeException("Cannot write file: $file");
        }
        chmod($file, $mode);
    }

    public static function copy(string $from, string $to, ?int $mode = null): void
    {
        if (!is_file($from)) {
            throw new \RuntimeException("File not found: $from");
        }
        self::ensureDir(dirname($to));
        if (!copy($from, $to)) {
            throw new \RuntimeException("Cannot copy $from to $to");
        }
        if ($mode !== null) {
            chmod($to, $mode);
        }
    }

    /** Per-user cache directory shared by all projects. */
    public static function cacheDir(): string
    {
        $base = getenv('XDG_CACHE_HOME') ?: (getenv('HOME') ?: sys_get_temp_dir()) . '/.cache';
        $dir = rtrim($base, '/') . '/gtk4-build';
        self::ensureDir($dir);

        return $dir;
    }
}
