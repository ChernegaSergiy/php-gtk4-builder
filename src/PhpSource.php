<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder;

/**
 * Where the Flatpak build gets the PHP sources from.
 *
 * The checksum is taken from gtk4-app.json when pinned (recommended), else
 * from php.net's release metadata, else computed from the downloaded tarball.
 */
final class PhpSource
{
    public const DEFAULT_VERSION = '8.4.29';

    public function __construct(
        public readonly string $version,
        public readonly string $url,
        public readonly string $sha256,
    ) {
    }

    /**
     * @param array<string, mixed> $flatpak the "flatpak" object of gtk4-app.json
     * @param (callable(string): string)|null $fetch returns the body of a URL; injectable for tests
     * @param (callable(string): string)|null $hashDownload returns sha256 of a URL's content
     */
    public static function resolve(Config $config, array $flatpak, ?callable $fetch = null, ?callable $hashDownload = null): self
    {
        $php = $flatpak['php'] ?? [];
        if (!is_array($php)) {
            throw new ConfigException('"flatpak.php" must be an object');
        }

        $version = (string) ($php['version'] ?? self::DEFAULT_VERSION);
        if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            throw new ConfigException('"flatpak.php.version" must look like 8.4.29');
        }
        if (version_compare($version, $config->phpMinVersion, '<')) {
            throw new ConfigException("flatpak.php.version $version is older than php.minVersion {$config->phpMinVersion}");
        }

        $url = (string) ($php['url'] ?? "https://www.php.net/distributions/php-$version.tar.xz");
        $sha = isset($php['sha256']) ? strtolower((string) $php['sha256']) : null;
        if ($sha === null) {
            $sha = self::lookup($version, $url, $fetch ?? Http::get(...), $hashDownload ?? self::hashOf(...));
        }
        if (!preg_match('/^[0-9a-f]{64}$/', $sha)) {
            throw new ConfigException('PHP source sha256 is not a 64-digit hex string');
        }

        return new self($version, $url, $sha);
    }

    private static function lookup(string $version, string $url, callable $fetch, callable $hashDownload): string
    {
        $basename = basename($url);
        try {
            $meta = json_decode($fetch("https://www.php.net/releases/index.php?json&version=$version"), true, 16, JSON_THROW_ON_ERROR);
            foreach ($meta['source'] ?? [] as $source) {
                if (($source['filename'] ?? null) === $basename && isset($source['sha256'])) {
                    return strtolower((string) $source['sha256']);
                }
            }
        } catch (\JsonException | ProcessException) {
            // fall through to hashing the tarball itself
        }

        return $hashDownload($url);
    }

    private static function hashOf(string $url): string
    {
        $file = Filesystem::cacheDir() . '/' . basename($url);
        if (!is_file($file)) {
            Http::download($url, $file);
        }

        return (string) hash_file('sha256', $file);
    }
}
