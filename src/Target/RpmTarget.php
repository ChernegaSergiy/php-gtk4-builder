<?php

declare(strict_types=1);

namespace ChernegaSergiy\Gtk4Builder\Target;

use ChernegaSergiy\Gtk4Builder\Config;
use ChernegaSergiy\Gtk4Builder\DesktopFile;
use ChernegaSergiy\Gtk4Builder\Filesystem;
use ChernegaSergiy\Gtk4Builder\Process;
use ChernegaSergiy\Gtk4Builder\Template;

/**
 * Builds a noarch RPM that installs the PHAR to /usr/share/<name>/ and links
 * it from /usr/bin. PHP, php-gtk4 and the PHP extensions come in as Requires.
 */
final class RpmTarget implements TargetInterface
{
    public function name(): string
    {
        return 'rpm';
    }

    public function missing(bool $strict = false): array
    {
        return Process::which('rpmbuild') === null ? ['rpmbuild (package "rpm-build")'] : [];
    }

    public function build(Config $config, string $phar): string
    {
        // Fedora's post-install scripts split build paths on whitespace.
        $base = sys_get_temp_dir();
        if (preg_match('/\s/', $base)) {
            $base = '/tmp';
        }
        $top = $base . '/gtk4-rpm-' . bin2hex(random_bytes(12));
        if (!mkdir($top, 0700)) {
            throw new \RuntimeException('Cannot create RPM build directory');
        }
        try {
            return $this->package($config, $phar, $top);
        } finally {
            Filesystem::remove($top);
        }
    }

    private function package(Config $config, string $phar, string $top): string
    {
        foreach (['SOURCES', 'SPECS', 'BUILD', 'RPMS', 'SRPMS', 'BUILDROOT'] as $dir) {
            Filesystem::ensureDir("$top/$dir");
        }

        $slug = $config->slug();
        Filesystem::copy($phar, "$top/SOURCES/$slug.phar", 0755);
        Filesystem::write("$top/SOURCES/" . DesktopFile::fileName($config), DesktopFile::render($config, $slug));
        if ($config->icon !== null) {
            Filesystem::copy($config->path($config->icon), "$top/SOURCES/" . $this->iconName($config));
        }
        Filesystem::write("$top/SPECS/$slug.spec", $this->spec($config));

        Process::run(['rpmbuild', '-bb', '--define', "_topdir $top", "$top/SPECS/$slug.spec"]);

        $rpms = glob("$top/RPMS/*/*.rpm") ?: [];
        if (count($rpms) !== 1) {
            throw new \RuntimeException('rpmbuild did not produce exactly one RPM in ' . $top . '/RPMS');
        }
        $dist = $config->path('dist') . '/' . basename($rpms[0]);
        Filesystem::copy($rpms[0], $dist);

        return $dist;
    }

    public function spec(Config $config, ?\DateTimeInterface $now = null): string
    {
        $requires = ['php-gtk4'];
        foreach ($config->phpExtensions as $ext) {
            $requires[] = 'php-' . $ext;
        }
        $requires = array_unique([...$requires, ...$config->rpmDeps]);

        $iconSource = $iconInstall = $iconFiles = '';
        if ($config->icon !== null) {
            $name = $this->iconName($config);
            $dir = $config->iconExtension() === 'svg' ? 'scalable' : '512x512';
            $iconSource = "Source2:        $name\n";
            $iconInstall = "install -Dm0644 %{SOURCE2} %{buildroot}%{_datadir}/icons/hicolor/$dir/apps/$name\n";
            $iconFiles = "%{_datadir}/icons/hicolor/$dir/apps/$name\n";
        }

        return Template::renderFile('rpm.spec.tpl', [
            'slug' => $config->slug(),
            'version' => $config->rpmVersion(),
            'summary' => $config->summary,
            'license' => $config->license,
            'id' => $config->id,
            'name' => $config->name,
            'php_min' => $config->phpMinVersion,
            'requires' => implode('', array_map(static fn (string $r): string => "Requires:       $r\n", $requires)),
            'icon_source' => $iconSource,
            'icon_install' => $iconInstall,
            'icon_files' => $iconFiles,
            'maintainer' => $config->maintainer,
            'changelog_date' => ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('D M d Y'),
        ]);
    }

    private function iconName(Config $config): string
    {
        return $config->id . '.' . $config->iconExtension();
    }
}
