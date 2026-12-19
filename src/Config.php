<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder;

/**
 * Parsed and validated gtk4-app.json.
 *
 * Required: id, name, version, entry. Everything else has a default.
 * All paths are relative to the directory that holds the config file and
 * are not allowed to leave it.
 */
final class Config
{
    public const FILE_NAME = 'gtk4-app.json';

    private const DEFAULT_EXTENSIONS = ['mbstring', 'json', 'phar'];
    private const DEFAULT_EXCLUDE = ['.git', '.github', '.gitignore', '.DS_Store'];
    private const DEFAULT_RUNTIME = 'org.gnome.Platform//47';
    private const DEFAULT_CATEGORIES = ['Utility', 'GTK'];

    /**
     * @param list<string> $resources
     * @param list<string> $include
     * @param list<string> $exclude
     * @param array<string, string> $extensionPaths
     * @param list<string> $phpExtensions
     * @param list<string> $gstreamerPlugins
     * @param list<string> $rpmDeps
     * @param list<string> $categories
     * @param array<string, mixed> $flatpak
     */
    private function __construct(
        public readonly string $rootDir,
        public readonly string $id,
        public readonly string $name,
        public readonly string $version,
        public readonly string $entry,
        public readonly ?string $icon,
        public readonly array $include,
        public readonly array $resources,
        public readonly array $exclude,
        public readonly string $phpMinVersion,
        public readonly array $phpExtensions,
        public readonly array $extensionPaths,
        public readonly array $gstreamerPlugins,
        public readonly array $rpmDeps,
        public readonly string $flatpakRuntime,
        public readonly string $summary,
        public readonly string $license,
        public readonly array $categories,
        public readonly string $maintainer,
        public readonly array $flatpak,
    ) {
    }

    public static function load(string $file): self
    {
        if (!is_file($file)) {
            throw new ConfigException("Config file not found: $file");
        }
        $json = file_get_contents($file);
        try {
            $data = json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ConfigException("$file is not valid JSON: " . $e->getMessage(), 0, $e);
        }
        if (!is_array($data) || array_is_list($data)) {
            throw new ConfigException("$file must contain a JSON object");
        }

        return self::fromArray($data, dirname((string) realpath($file)));
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $rootDir): self
    {
        foreach (['id', 'name', 'version', 'entry'] as $key) {
            if (!isset($data[$key]) || !is_string($data[$key]) || trim($data[$key]) === '') {
                throw new ConfigException("Missing or empty required field \"$key\"");
            }
        }

        $id = $data['id'];
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_-]*(\.[A-Za-z_][A-Za-z0-9_-]*){2,}$/', $id)) {
            throw new ConfigException('"id" must be a reverse-DNS name with at least three parts, e.g. org.example.App');
        }

        $version = $data['version'];
        if (!preg_match('/^\d+(\.\d+)*([-+~][0-9A-Za-z.]+)?$/', $version)) {
            throw new ConfigException('"version" must look like 1.2.3 or 1.2.3-beta.1');
        }

        $name = trim($data['name']);
        if (preg_match('/[\x00-\x1F]/', $name)) {
            throw new ConfigException('"name" must not contain control characters');
        }

        $entry = self::relativePath($data['entry'], 'entry');
        $icon = null;
        if (isset($data['icon'])) {
            $icon = self::relativePath(self::string($data['icon'], 'icon'), 'icon');
            if (!preg_match('/\.(svg|png)$/i', $icon)) {
                throw new ConfigException('"icon" must be an .svg or .png file');
            }
        }

        $include = array_map(
            static fn (string $p): string => self::relativePath($p, 'include'),
            self::stringList($data['include'] ?? [], 'include')
        );
        $exclude = self::stringList($data['exclude'] ?? self::DEFAULT_EXCLUDE, 'exclude');

        $php = self::object($data['php'] ?? [], 'php');
        $minVersion = self::string($php['minVersion'] ?? '8.1', 'php.minVersion');
        if (!preg_match('/^\d+\.\d+(\.\d+)?$/', $minVersion)) {
            throw new ConfigException('"php.minVersion" must look like 8.1 or 8.1.3');
        }
        $extensions = self::stringList($php['extensions'] ?? self::DEFAULT_EXTENSIONS, 'php.extensions');
        foreach ($extensions as $ext) {
            if (!preg_match('/^[a-z0-9_]+$/', $ext)) {
                throw new ConfigException("Invalid PHP extension name \"$ext\"");
            }
        }
        // gtk4 itself is always required and added by the targets.
        $extensions = array_values(array_unique(array_filter($extensions, static fn (string $e): bool => $e !== 'gtk4')));

        $paths = self::object($php['extensionPaths'] ?? [], 'php.extensionPaths');
        foreach ($paths as $ext => $path) {
            if (!in_array($ext, ['gtk4', ...$extensions], true)) {
                throw new ConfigException("Undeclared extension in php.extensionPaths: $ext");
            }
            $path = self::relativePath(self::string($path, 'php.extensionPaths'), 'php.extensionPaths');
            if (basename($path) !== "$ext.so") {
                throw new ConfigException("Expected $ext.so in php.extensionPaths");
            }
            $paths[$ext] = $path;
        }

        $deps = self::object($data['deps'] ?? [], 'deps');
        $appImage = self::object($data['appimage'] ?? [], 'appimage');
        $plugins = self::stringList($appImage['gstreamerPlugins'] ?? [], 'appimage.gstreamerPlugins');
        foreach ($plugins as $plugin) {
            if (!preg_match('/^[a-zA-Z0-9_+-]+$/D', $plugin)) {
                throw new ConfigException('Invalid GStreamer plugin name: ' . $plugin);
            }
        }
        $rpmDeps = self::stringList($deps['rpm'] ?? [], 'deps.rpm');
        $runtime = self::string($deps['flatpakRuntime'] ?? self::DEFAULT_RUNTIME, 'deps.flatpakRuntime');
        if (!preg_match('#^[A-Za-z0-9_.]+//[A-Za-z0-9_.-]+$#', $runtime)) {
            throw new ConfigException('"deps.flatpakRuntime" must look like org.gnome.Platform//47');
        }

        $categories = self::stringList($data['categories'] ?? self::DEFAULT_CATEGORIES, 'categories');

        return new self(
            rootDir: rtrim($rootDir, '/'),
            id: $id,
            name: $name,
            version: $version,
            entry: $entry,
            icon: $icon,
            include: $include,
            resources: array_map(
                static fn (string $path): string => self::relativePath($path, 'resources'),
                self::stringList($data['resources'] ?? [], 'resources')
            ),
            exclude: $exclude,
            phpMinVersion: $minVersion,
            phpExtensions: $extensions,
            extensionPaths: $paths,
            gstreamerPlugins: array_values(array_unique($plugins)),
            rpmDeps: $rpmDeps,
            flatpakRuntime: $runtime,
            summary: self::oneLine(self::string($data['summary'] ?? $name . ' application', 'summary')),
            license: self::oneLine(self::string($data['license'] ?? 'Unspecified', 'license')),
            categories: $categories,
            maintainer: self::oneLine(self::string($data['maintainer'] ?? 'gtk4-build <noreply@localhost>', 'maintainer')),
            flatpak: self::object($data['flatpak'] ?? [], 'flatpak'),
        );
    }

    /** Lowercase file-system friendly name, used for binaries and package names. */
    public function slug(): string
    {
        $slug = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $this->name));
        $slug = trim($slug, '-');

        return $slug !== '' ? $slug : strtolower(substr($this->id, (int) strrpos($this->id, '.') + 1));
    }

    /** RPM forbids "-" in Version; pre-release markers become "~". */
    public function rpmVersion(): string
    {
        return (string) preg_replace('/[-]/', '~', $this->version);
    }

    public function iconExtension(): ?string
    {
        return $this->icon === null ? null : strtolower(pathinfo($this->icon, PATHINFO_EXTENSION));
    }

    public function path(string $relative): string
    {
        return $this->rootDir . '/' . $relative;
    }

    /** @return array{string, string} runtime name and branch, e.g. ["org.gnome.Platform", "47"] */
    public function flatpakRuntimeParts(): array
    {
        [$name, $branch] = explode('//', $this->flatpakRuntime, 2);

        return [$name, $branch];
    }

    private static function relativePath(string $path, string $field): string
    {
        $path = trim($path);
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, "\0")) {
            throw new ConfigException("\"$field\" must be a relative path, got \"$path\"");
        }
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                throw new ConfigException("\"$field\" must stay inside the project, got \"$path\"");
            }
            $parts[] = $part;
        }
        if ($parts === []) {
            throw new ConfigException("\"$field\" must not be empty");
        }

        return implode('/', $parts);
    }

    private static function string(mixed $value, string $field): string
    {
        if (!is_string($value)) {
            throw new ConfigException("\"$field\" must be a string");
        }

        return $value;
    }

    /** @return list<string> */
    private static function stringList(mixed $value, string $field): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new ConfigException("\"$field\" must be an array of strings");
        }
        foreach ($value as $item) {
            if (!is_string($item) || trim($item) === '') {
                throw new ConfigException("\"$field\" must contain only non-empty strings");
            }
        }

        return array_map('trim', $value);
    }

    /** @return array<string, mixed> */
    private static function object(mixed $value, string $field): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new ConfigException("\"$field\" must be an object");
        }

        return $value;
    }

    private static function oneLine(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $value));
    }
}
