<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder;

use ChernegaSergiy\Gtk4Builder\Target\AppImageTarget;
use ChernegaSergiy\Gtk4Builder\Target\FlatpakTarget;
use ChernegaSergiy\Gtk4Builder\Target\RpmTarget;
use ChernegaSergiy\Gtk4Builder\Target\TargetInterface;

/** Command line front end: gtk4-build <command> [options]. */
final class Cli
{
    public const VERSION = '0.1.0';

    /** @param resource $out */
    public function __construct(private $out = STDOUT, private $err = STDERR)
    {
    }

    /** @param list<string> $argv arguments without the script name */
    public function run(array $argv): int
    {
        $configFile = null;
        $command = null;
        for ($i = 0; $i < count($argv); $i++) {
            $arg = $argv[$i];
            if ($arg === '-h' || $arg === '--help') {
                $this->line($this->usage());

                return 0;
            }
            if ($arg === '-V' || $arg === '--version') {
                $this->line('gtk4-build ' . self::VERSION);

                return 0;
            }
            if ($arg === '-c' || $arg === '--config') {
                $configFile = $argv[++$i] ?? null;
                if ($configFile === null) {
                    return $this->fail('Option --config needs a value');
                }
            } elseif (str_starts_with($arg, '--config=')) {
                $configFile = substr($arg, 9);
            } elseif (str_starts_with($arg, '-')) {
                return $this->fail("Unknown option: $arg");
            } elseif ($command === null) {
                $command = $arg;
            } else {
                return $this->fail("Unexpected argument: $arg");
            }
        }

        if ($command === null || $command === 'help') {
            $this->line($this->usage());

            return $command === null ? 1 : 0;
        }
        if (!in_array($command, $this->commands(), true)) {
            return $this->fail("Unknown command: $command");
        }

        try {
            $config = Config::load($configFile ?? getcwd() . '/' . Config::FILE_NAME);

            return $this->dispatch($command, $config);
        } catch (ConfigException | ProcessException | \RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    /** @return array<string, TargetInterface> */
    private function targets(): array
    {
        return ['rpm' => new RpmTarget(), 'flatpak' => new FlatpakTarget(), 'appimage' => new AppImageTarget()];
    }

    /** @return list<string> */
    private function commands(): array
    {
        return ['phar', ...array_keys($this->targets()), 'all'];
    }

    private function dispatch(string $command, Config $config): int
    {
        $phar = (new PharBuilder($config))->build($config->path('dist'));
        $this->line('Built ' . $this->relative($config, $phar));
        if ($command === 'phar') {
            return 0;
        }

        if ($command !== 'all') {
            return $this->buildTarget($this->targets()[$command], $config, $phar) ? 0 : 1;
        }

        $failed = false;
        foreach ($this->targets() as $target) {
            $missing = $target->missing(true);
            if ($missing !== []) {
                $this->line(sprintf('Skipping %s: missing %s', $target->name(), implode(', ', $missing)));
                continue;
            }
            $failed = !$this->buildTarget($target, $config, $phar) || $failed;
        }

        return $failed ? 1 : 0;
    }

    private function buildTarget(TargetInterface $target, Config $config, string $phar): bool
    {
        $missing = $target->missing();
        if ($missing !== []) {
            $this->fail(sprintf('Cannot build %s, missing: %s', $target->name(), implode(', ', $missing)));

            return false;
        }
        try {
            $this->line('Building ' . $target->name() . '...');
            $this->line('Built ' . $this->relative($config, $target->build($config, $phar)));

            return true;
        } catch (ProcessException | \RuntimeException $e) {
            $this->fail($target->name() . ': ' . $e->getMessage());

            return false;
        }
    }

    private function usage(): string
    {
        return <<<TXT
        Usage: gtk4-build <command> [options]

        Commands:
          phar        Build dist/<name>.phar
          rpm         Build dist/<name>-<version>-1.noarch.rpm
          flatpak     Build dist/<Name>.flatpak
          appimage    Build dist/<Name>-<arch>.AppImage (downloads linuxdeploy on first use)
          all         Build every target available on this system
          help        Show this help

        Options:
          -c, --config <file>   Path to gtk4-app.json (default: ./gtk4-app.json)
          -h, --help            Show this help
          -V, --version         Show the version
        TXT;
    }

    private function relative(Config $config, string $path): string
    {
        $prefix = $config->rootDir . '/';

        return str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : $path;
    }

    private function line(string $text): void
    {
        fwrite($this->out, $text . "\n");
    }

    private function fail(string $message): int
    {
        fwrite($this->err, "gtk4-build: $message\n");

        return 1;
    }
}
