%global debug_package %{nil}
# The PHAR starts with a "#!/usr/bin/env php" stub and carries binary data;
# keep rpm from rewriting that first line.
%global __brp_mangle_shebangs %{nil}

Name:           {{slug}}
Version:        {{version}}
Release:        1%{?dist}
Summary:        {{summary}}
License:        {{license}}
BuildArch:      noarch

Source0:        {{slug}}.phar
Source1:        {{id}}.desktop
{{icon_source}}
Requires:       php-cli >= {{php_min}}
{{requires}}
%description
{{summary}}

%prep
# Nothing to unpack: the sources are prebuilt files.

%build
# Nothing to build.

%install
install -Dm0755 %{SOURCE0} %{buildroot}%{_datadir}/%{name}/%{name}.phar
install -d %{buildroot}%{_bindir}
ln -s ../share/%{name}/%{name}.phar %{buildroot}%{_bindir}/%{name}
install -Dm0644 %{SOURCE1} %{buildroot}%{_datadir}/applications/{{id}}.desktop
{{icon_install}}
%files
%{_bindir}/%{name}
%{_datadir}/%{name}/
%{_datadir}/applications/{{id}}.desktop
{{icon_files}}
%changelog
* {{changelog_date}} {{maintainer}} - {{version}}-1
- Package {{name}} {{version}} with gtk4-build
