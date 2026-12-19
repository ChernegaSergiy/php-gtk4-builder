<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder;

/** Renders the freedesktop .desktop entry shared by all targets. */
final class DesktopFile
{
    public static function render(Config $config, string $exec): string
    {
        return Template::renderFile('app.desktop.tpl', [
            'name' => self::escape($config->name),
            'summary' => self::escape($config->summary),
            'exec' => $exec,
            'icon_line' => $config->icon === null ? '' : "Icon={$config->id}\n",
            'categories' => implode(';', $config->categories) . ';',
            'id' => $config->id,
        ]);
    }

    public static function fileName(Config $config): string
    {
        return $config->id . '.desktop';
    }

    private static function escape(string $value): string
    {
        return str_replace('\\', '\\\\', $value);
    }
}
