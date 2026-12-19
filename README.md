# php-gtk4-builder

Packages applications written with [php-gtk4](https://github.com/ChernegaSergiy/php-gtk4) as a **PHAR**, an **RPM**, a **Flatpak** or an **AppImage**, driven by a single `gtk4-app.json`. No dependencies beyond PHP 8.1+ (`phar`, `json`); no shell scripts.

```sh
gtk4-build phar       # dist/notes.phar
gtk4-build rpm        # dist/notes-1.0.0-1.noarch.rpm
gtk4-build flatpak    # dist/Notes.flatpak
gtk4-build appimage   # dist/Notes-x86_64.AppImage
gtk4-build all        # phar + every target that is available on this system
```

Use `-c path/to/gtk4-app.json` to build a project outside the current directory.

## Install

```sh
composer require --dev chernegasergiy/php-gtk4-builder
vendor/bin/gtk4-build phar
```

To run from a checkout, generate the Composer autoloader first. Pass the path to the application configuration when running from the builder directory.

```sh
git clone https://github.com/ChernegaSergiy/php-gtk4-builder.git
cd php-gtk4-builder
composer install
bin/gtk4-build phar -c ../my-app/gtk4-app.json
```

## gtk4-app.json

See [examples/gtk4-app.json](examples/gtk4-app.json). Paths are relative to the file and cannot leave the project directory.

| Field | Required | Meaning |
| --- | --- | --- |
| `id` | yes | Reverse-DNS application id, e.g. `ua.chernegasergiy.Notes` |
| `name` | yes | Display name; the lowercased form is the binary/package name |
| `version` | yes | `1.2.3` or `1.2.3-beta.1` (becomes `1.2.3~beta.1` in RPM) |
| `entry` | yes | Script started by the PHAR; its `#!` line is stripped |
| `icon` | no | `.svg` or `.png`, installed as `<id>.<ext>` |
| `include` | no | Files and directories added to the PHAR (the entry is always added) |
| `resources` | no | Extra files or directories for native loaders. Enables filesystem extraction at startup. |
| `exclude` | no | `fnmatch` patterns; default `.git`, `.github`, `.gitignore`, `.DS_Store` |
| `summary`, `license`, `categories`, `maintainer` | no | Metadata for `.desktop`, `.spec` and the changelog |
| `php.minVersion` | no | Default `8.1` |
| `php.extensions` | no | Default `mbstring`, `json`, `phar`; `gtk4` is always implied |
| `php.extensionPaths` | no | AppImage overrides relative to the project, e.g. `{"gtk4":".local/gtk4.so","ffi":".local/ffi.so"}`. List additional modules in `php.extensions` and load them in the build PHP. |
| `deps.rpm` | no | Extra `Requires:` lines |
| `deps.flatpakRuntime` | no | Default `org.gnome.Platform//47` (the SDK is derived) |
| `flatpak.php` | no | `version`, `url`, `sha256`, `configure` (extra `./configure` flags) |
| `flatpak.phpGtk4` | no | `{"path": "../php-gtk4"}` or `{"url", "tag"/"branch"/"commit"}` |
| `flatpak.finishArgs`, `flatpak.installDeps` | no | Sandbox permissions; install runtimes from Flathub (default true) |

## Targets

### PHAR

Builds an executable `dist/<name>.phar` using `\Phar` with a `#!/usr/bin/env php` stub. The builder re-runs itself with `phar.readonly=0` when needed.

For GTK applications that pass local paths to native libraries, set `"resources": ["resources", "assets"]` using directories present in your project. The launcher extracts the entire application into a private temporary directory on each run so paths relative to `__DIR__` work unchanged. Normal shutdown removes this directory. Store persistent data outside it. Leave `resources` empty to run directly from the archive.

### RPM

Creates a `noarch` package that installs the PHAR to `/usr/share/<name>/` and links it from `/usr/bin/<name>`. It adds `Requires:` for `php-cli`, `php-gtk4`, `php-<ext>` for each extension, and `deps.rpm`. Needs `rpmbuild`.

If your Fedora repositories do not provide `php-gtk4`, build the [companion RPM](examples/php-gtk4.spec) against the PHP packages on your target Fedora release. With `rpm-build`, `rpmdevtools` and the DNF builddep plugin installed, run these commands from the builder repository:

```sh
sudo dnf builddep examples/php-gtk4.spec
rpmdev-setuptree
spectool -g -R examples/php-gtk4.spec
rpmbuild -bb examples/php-gtk4.spec
```

Install the resulting `php-gtk4` RPM and your application RPM together with `dnf install` using their local paths. DNF can then resolve extensions such as `php-ffi` from Fedora. Rebuild the extension when the PHP API or Zend ABI changes.

For applications that use GStreamer through FFI, include `ffi` in `php.extensions` and declare the native playback dependencies in `deps.rpm`. For example, PCM WAV playback with PulseAudio on Fedora uses `gstreamer1-plugins-base` and `gstreamer1-plugins-good`.

### Flatpak

Generates a manifest with modules for PHP (a minimal build derived from `php.extensions`), `php-gtk4`, and the app, plus a small C launcher compiled with `gcc` inside the sandbox. The PHP checksum comes from `flatpak.php.sha256`, falling back to `php.net` release metadata or the downloaded archive; pin it for reproducible builds. Needs `flatpak-builder` and `flatpak`.

The default permissions cover the graphical interface. For a music player, add `--socket=pulseaudio` for audio playback. Include `--filesystem=xdg-music:ro` only if the player reads the user's Music directory directly. `flatpak.finishArgs` replaces the entire default list, so keep the display permissions your application needs.

```json
{
  "flatpak": {
    "finishArgs": [
      "--share=ipc",
      "--socket=wayland",
      "--socket=fallback-x11",
      "--device=dri",
      "--socket=pulseaudio",
      "--filesystem=xdg-music:ro"
    ]
  }
}
```

### AppImage

For applications that use GStreamer, list the plugins to bundle in `gtk4-app.json`. For example, to play PCM WAV files through PulseAudio:

```json
{
  "appimage": {
    "gstreamerPlugins": [
      "coreelements", "playback", "typefindfunctions", "wavparse",
      "audioconvert", "audioresample", "volume", "autodetect", "pulseaudio"
    ]
  }
}
```

Install `pkg-config`, the GStreamer development files and the selected plugins on the build machine. Use plugin names (`playback` for `libgstplayback.so`), not element names (`playbin`). The launcher scans the bundled directory in place of system plugins. Include decoders for any additional formats your application supports. Omit this option to keep the default GStreamer search paths.

Bundles the `php` running the builder together with `gtk4.so` and any other shared extensions, compiles the C launcher with `gcc`, and packages everything with `linuxdeploy` (+ GTK plugin) and `appimagetool`. Tools on PATH take precedence. Missing tools are downloaded at pinned revisions and verified against SHA-256 checksums before installation and on cache reuse. `all` requires all three tools locally, including the GTK plugin. Static `micro.sfx` is not used because it cannot load `gtk4.so`.

## Development

```sh
composer test
XDEBUG_MODE=coverage composer test:coverage  # Generate clover.xml with Xdebug
composer cs:check  # Check src/ against PSR-12
composer cs:fix    # Apply formatting to src/
```

## Contributing

Contributions are welcome and appreciated! Here's how you can contribute:

1. Fork the project
2. Create your feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit your changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

Please make sure to update tests as appropriate and adhere to the existing coding style.

## License

This library is licensed under the CSSM Unlimited License v2.0 (CSSM-ULv2). See the [LICENSE](LICENSE) file for details.
