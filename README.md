# php-gtk4-builder

Packages applications written with [php-gtk4](https://github.com/ChernegaSergiy/php-gtk4)
as a **PHAR**, an **RPM**, a **Flatpak** or an **AppImage**, driven by a single
`gtk4-app.json`. No dependencies beyond PHP 8.1+ (`phar`, `json`); no shell scripts.

```sh
gtk4-build phar       # dist/codance.phar
gtk4-build rpm        # dist/codance-0.1.0-1.noarch.rpm
gtk4-build flatpak    # dist/Codance.flatpak
gtk4-build appimage   # dist/Codance-x86_64.AppImage
gtk4-build all        # phar + every target that is available on this system
```

Use `-c path/to/gtk4-app.json` to build a project outside the current directory.

## Install

```sh
composer require --dev chernegasergiy/php-gtk4-builder
vendor/bin/gtk4-build phar
```

or clone this repository and run `bin/gtk4-build`.

## gtk4-app.json

See [examples/gtk4-app.json](examples/gtk4-app.json). Paths are relative to the file and
cannot leave the project directory.

| Field | Required | Meaning |
| --- | --- | --- |
| `id` | yes | Reverse-DNS application id, e.g. `ua.chernegasergiy.Codance` |
| `name` | yes | Display name; the lowercased form is the binary/package name |
| `version` | yes | `1.2.3` or `1.2.3-beta.1` (becomes `1.2.3~beta.1` in RPM) |
| `entry` | yes | Script started by the PHAR; its `#!` line is stripped |
| `icon` | no | `.svg` or `.png`, installed as `<id>.<ext>` |
| `include` | no | Files and directories added to the PHAR (the entry is always added) |
| `exclude` | no | `fnmatch` patterns; default `.git`, `.github`, `.gitignore`, `.DS_Store` |
| `summary`, `license`, `categories`, `maintainer` | no | Metadata for `.desktop`, `.spec` and the changelog |
| `php.minVersion` | no | Default `8.1` |
| `php.extensions` | no | Default `mbstring`, `json`, `phar`; `gtk4` is always implied |
| `deps.rpm` | no | Extra `Requires:` lines |
| `deps.flatpakRuntime` | no | Default `org.gnome.Platform//47` (the SDK is derived) |
| `flatpak.php` | no | `version`, `url`, `sha256`, `configure` (extra `./configure` flags) |
| `flatpak.phpGtk4` | no | `{"path": "../php-gtk4"}` or `{"url", "tag"/"branch"/"commit"}` |
| `flatpak.finishArgs`, `flatpak.installDeps` | no | Sandbox permissions; install runtimes from Flathub (default true) |

## Targets

**PHAR**: `\Phar` with a `#!/usr/bin/env php` stub, written to `dist/<name>.phar` and made
executable. The builder re-runs itself with `phar.readonly=0` when needed.

**RPM**: a noarch package; installs the PHAR to `/usr/share/<name>/` and links it from
`/usr/bin/<name>`. It `Requires:` `php-cli`, `php-gtk4`, `php-<ext>` for each extension and
`deps.rpm`. Needs `rpmbuild`.

**Flatpak**: generates a manifest with modules for PHP (a minimal build, flags derived from
`php.extensions`), php-gtk4 and the app, plus a tiny C launcher compiled with `gcc` inside the
sandbox. The PHP checksum is taken from `flatpak.php.sha256`, else php.net's release metadata,
else computed from the download; pin it for reproducible builds. Needs `flatpak-builder`
and `flatpak`.

**AppImage**: bundles the `php` that runs the builder together with `gtk4.so` and any other
shared extensions, compiles the launcher with `gcc`, and uses `linuxdeploy` (+ GTK plugin) and
`appimagetool`, downloaded into `~/.cache/gtk4-build/` on first use. `all` only includes it
once those tools are cached. A static `micro.sfx` is not used because a static PHP cannot load
the native `gtk4.so`.

## Development

```sh
php -d phar.readonly=0 tests/run.php      # or: composer test
```
