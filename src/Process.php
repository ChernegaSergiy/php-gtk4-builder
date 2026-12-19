<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder;

/**
 * Runs external tools without ever going through a shell: the command is
 * always an argv array, so nothing from gtk4-app.json can be interpreted
 * as shell syntax.
 */
final class Process
{
    /**
     * @param list<string> $command
     * @param array<string, string> $env extra environment variables
     * @return string captured stdout (empty when $stream is true)
     */
    public static function run(array $command, ?string $cwd = null, array $env = [], bool $stream = true): string
    {
        if ($command === []) {
            throw new ProcessException('Empty command');
        }
        $binary = $command[0];
        if (!str_contains($binary, '/') && self::which($binary) === null) {
            throw new ProcessException("Required tool not found in PATH: $binary");
        }

        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => $stream ? STDOUT : ['pipe', 'w'], // inherit our stdout when streaming
            2 => ['pipe', 'w'],
        ];

        $proc = proc_open($command, $descriptors, $pipes, $cwd, $env === [] ? null : array_merge(self::environment(), $env));
        if (!is_resource($proc)) {
            throw new ProcessException('Failed to start: ' . self::display($command));
        }

        $stdout = '';
        if (!$stream) {
            $stdout = (string) stream_get_contents($pipes[1]);
            fclose($pipes[1]);
        }
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        if ($stream && $stderr !== '') {
            fwrite(STDERR, $stderr);
        }
        if ($code !== 0) {
            throw new ProcessException(sprintf(
                "Command failed with exit code %d: %s%s",
                $code,
                self::display($command),
                !$stream && $stderr !== '' ? "\n" . trim($stderr) : ''
            ), $code);
        }

        return $stdout;
    }

    /**
     * Runs the command and returns trimmed stdout.
     *
     * @param list<string> $command
     */
    public static function capture(array $command, ?string $cwd = null, array $env = []): string
    {
        return trim(self::run($command, $cwd, $env, false));
    }

    public static function which(string $binary): ?string
    {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            $candidate = rtrim($dir, '/') . '/' . $binary;
            if ($dir !== '' && is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /** @param list<string> $command */
    public static function display(array $command): string
    {
        return implode(' ', array_map(
            static fn (string $part): string => preg_match('/^[A-Za-z0-9_\/.=:@%+,-]+$/', $part) ? $part : escapeshellarg($part),
            $command
        ));
    }

    /** @return array<string, string> */
    private static function environment(): array
    {
        $env = getenv();

        return is_array($env) ? $env : [];
    }
}
