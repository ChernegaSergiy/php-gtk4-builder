app-id: {{id}}
runtime: {{runtime_name}}
runtime-version: {{runtime_version}}
sdk: {{sdk}}
command: {{slug}}
finish-args:
{{finish_args}}cleanup:
  - /include
  - /lib/pkgconfig
  - /lib/php/build
  - /share/man
  - /bin/phpize
  - /bin/php-config
modules:
{{onig_module}}  - name: php
    config-opts:
{{php_config_opts}}    sources:
      - type: archive
        url: {{php_url}}
        sha256: {{php_sha256}}
  - name: php-gtk4
    buildsystem: simple
    build-commands:
      - phpize
      - ./configure --with-gtk4 --with-php-config=/app/bin/php-config
      - make -j${FLATPAK_BUILDER_N_JOBS}
      - make install
    sources:
{{gtk4_source}}  - name: {{slug}}
    buildsystem: simple
    build-commands:
      - install -Dm0755 {{slug}}.phar /app/share/{{slug}}/{{slug}}.phar
      - gcc -O2 -Wall -o /app/bin/{{slug}} launcher.c
      - install -Dm0644 {{id}}.desktop /app/share/applications/{{id}}.desktop
{{icon_command}}    sources:
      - type: file
        path: {{slug}}.phar
      - type: file
        path: {{id}}.desktop
      - type: file
        path: launcher.c
{{icon_source}}
