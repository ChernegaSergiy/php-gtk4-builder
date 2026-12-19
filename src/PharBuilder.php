<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder;

/**
 * Builds dist/<slug>.phar from the entry script and the `include` paths.
 * Uses the bundled \Phar class, so no extra dependencies are needed.
 */
final class PharBuilder
{
    public const ALIAS = 'app.phar';

    public function __construct(private readonly Config $config)
    {
    }

    /** @return string absolute path of the created PHAR */
    public function build(string $distDir): string
    {
        if (!extension_loaded('phar')) {
            throw new \RuntimeException('The phar extension is required to build a PHAR');
        }
        if (ini_get('phar.readonly')) {
            throw new \RuntimeException('phar.readonly is enabled; run with -d phar.readonly=0 (bin/gtk4-build does this automatically)');
        }

        $files = $this->collect();
        Filesystem::ensureDir($distDir);
        $target = rtrim($distDir, '/') . '/' . $this->config->slug() . '.phar';
        $temp = rtrim($distDir, '/') . '/' . $this->config->slug() . '.tmp.phar';
        Filesystem::remove($temp);

        $phar = new \Phar($temp, 0, self::ALIAS);
        $phar->startBuffering();
        foreach ($files as $relative => $absolute) {
            if ($relative === $this->config->entry) {
                $phar->addFromString($relative, $this->stripShebang((string) file_get_contents($absolute)));
            } else {
                $phar->addFile($absolute, $relative);
            }
        }
        $phar->setStub($this->stub());
        $phar->stopBuffering();
        unset($phar);

        chmod($temp, 0755);
        Filesystem::remove($target);
        rename($temp, $target);

        return $target;
    }

    /**
     * Files that go into the archive: relative path => absolute path.
     *
     * @return array<string, string>
     */
    public function collect(): array
    {
        $root = realpath($this->config->rootDir);
        if ($root === false) {
            throw new \RuntimeException('Project directory does not exist: ' . $this->config->rootDir);
        }

        $files = [];
        foreach (array_unique([...$this->config->include, ...$this->config->resources, $this->config->entry]) as $relative) {
            $absolute = $this->config->path($relative);
            if (!file_exists($absolute)) {
                throw new \RuntimeException("Path listed in gtk4-app.json does not exist: $relative");
            }
            if (is_dir($absolute)) {
                $this->collectDir($root, $absolute, $relative, $files);
            } else {
                $this->add($root, $absolute, $relative, $files);
            }
        }
        if (!isset($files[$this->config->entry])) {
            throw new \RuntimeException("Entry script is missing or excluded: {$this->config->entry}");
        }
        ksort($files);

        return $files;
    }

    public function stub(): string
    {
        if ($this->config->resources !== []) {
            return Template::renderFile('filesystem-stub.php.tpl', [
                'entry' => var_export('/' . $this->config->entry, true),
            ]);
        }

        $entry = var_export('phar://' . self::ALIAS . '/' . $this->config->entry, true);

        return "#!/usr/bin/env php\n<?php\nPhar::mapPhar('" . self::ALIAS . "');\nrequire $entry;\n__HALT_COMPILER();\n";
    }

    /** @param array<string, string> $files */
    private function collectDir(string $root, string $dir, string $relative, array &$files): void
    {
        $items = scandir($dir) ?: [];
        sort($items);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $childRelative = $relative . '/' . $item;
            if ($this->isExcluded($childRelative)) {
                continue;
            }
            $child = $dir . '/' . $item;
            if (is_dir($child)) {
                $this->collectDir($root, $child, $childRelative, $files);
            } else {
                $this->add($root, $child, $childRelative, $files);
            }
        }
    }

    /** @param array<string, string> $files */
    private function add(string $root, string $absolute, string $relative, array &$files): void
    {
        if ($this->isExcluded($relative) && $relative !== $this->config->entry) {
            return;
        }
        $real = realpath($absolute);
        if ($real === false || !is_file($real)) {
            return;
        }
        if (!str_starts_with($real, $root . '/')) {
            throw new \RuntimeException("$relative resolves outside the project ($real); refusing to bundle it");
        }
        $files[$relative] = $real;
    }

    private function isExcluded(string $relative): bool
    {
        foreach ($this->config->exclude as $pattern) {
            if (fnmatch($pattern, $relative)) {
                return true;
            }
            foreach (explode('/', $relative) as $segment) {
                if (fnmatch($pattern, $segment)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** A shebang in a file that is require'd would be printed as text. */
    private function stripShebang(string $code): string
    {
        return str_starts_with($code, '#!') ? (string) preg_replace('/\A#![^\n]*\n/', '', $code) : $code;
    }
}
