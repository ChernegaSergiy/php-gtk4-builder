#!/usr/bin/env php
<?php
// Native loaders need ordinary paths. Preserve the layout relative to __DIR__.
$gtk4Root = sys_get_temp_dir() . '/gtk4-app-' . bin2hex(random_bytes(16));
if (!mkdir($gtk4Root, 0700)) {
    throw new RuntimeException('Cannot create application directory');
}
register_shutdown_function(static function () use ($gtk4Root): void {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($gtk4Root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $file) {
        if ($file->isLink() || !$file->isDir()) {
            unlink($file->getPathname());
        } else {
            rmdir($file->getPathname());
        }
    }
    rmdir($gtk4Root);
});
(new Phar(__FILE__))->extractTo($gtk4Root);
require $gtk4Root . {{entry}};
__HALT_COMPILER();
