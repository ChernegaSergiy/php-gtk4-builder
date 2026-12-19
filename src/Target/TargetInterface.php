<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder\Target;

use ChernegaSergiy\Gtk4Builder\Config;

interface TargetInterface
{
    /** Command name: "rpm", "flatpak", "appimage". */
    public function name(): string;

    /**
     * Human readable reasons why this target cannot run here (missing tools).
     * An empty list means the target is available.
     *
     * @return list<string>
     */
    public function missing(): array;

    /**
     * @param string $phar absolute path of the already built PHAR
     * @return string absolute path of the produced package in dist/
     */
    public function build(Config $config, string $phar): string;
}
