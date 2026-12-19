Name:           php-gtk4
Version:        0.2.0
Release:        1%{?dist}
Summary:        GTK 4 and libadwaita bindings for PHP
License:        LicenseRef-CSSM-Unlimited-2.0
URL:            https://github.com/ChernegaSergiy/php-gtk4
Source0:        %{url}/archive/refs/tags/v%{version}.tar.gz#/%{name}-%{version}.tar.gz

BuildRequires:  gcc
BuildRequires:  make
BuildRequires:  autoconf
BuildRequires:  php-cli
BuildRequires:  php-devel >= 8.1
BuildRequires:  pkgconfig(gtk4) >= 4.10
BuildRequires:  pkgconfig(libadwaita-1) >= 1.4
Requires:       php(api) = %{php_core_api}
Requires:       php(zend-abi) = %{php_zend_api}

%description
Native PHP bindings for building GTK 4 applications with libadwaita.

%prep
%autosetup

%build
phpize
%configure --with-gtk4
%make_build

%install
install -Dm0755 modules/gtk4.so %{buildroot}%{php_extdir}/gtk4.so
install -d %{buildroot}%{php_inidir}
echo 'extension=gtk4.so' > %{buildroot}%{php_inidir}/40-gtk4.ini

%check
php -n -d extension=%{buildroot}%{php_extdir}/gtk4.so -r 'exit(phpversion("gtk4") === "%{version}" ? 0 : 1);'

%files
%license LICENSE
%config(noreplace) %{php_inidir}/40-gtk4.ini
%{php_extdir}/gtk4.so
