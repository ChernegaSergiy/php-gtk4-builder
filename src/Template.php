<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder;

/**
 * Logic-less templates: every {{name}} is replaced by a value.
 * A placeholder without a value is an error, so typos never reach the output.
 */
final class Template
{
    public static function dir(): string
    {
        return dirname(__DIR__) . '/templates';
    }

    /** @param array<string, string> $vars */
    public static function renderFile(string $name, array $vars): string
    {
        $file = self::dir() . '/' . $name;
        $source = is_file($file) ? file_get_contents($file) : false;
        if ($source === false) {
            throw new \RuntimeException("Template not found: $name");
        }

        return self::render($source, $vars, $name);
    }

    /** @param array<string, string> $vars */
    public static function render(string $source, array $vars, string $label = 'template'): string
    {
        return (string) preg_replace_callback(
            '/\{\{([A-Za-z0-9_]+)\}\}/',
            static function (array $m) use ($vars, $label): string {
                if (!array_key_exists($m[1], $vars)) {
                    throw new \RuntimeException("Template $label uses undefined placeholder {{{$m[1]}}}");
                }

                return $vars[$m[1]];
            },
            $source
        );
    }
}
