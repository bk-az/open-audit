#!/bin/sh

VERSION="6.0.4"
APP_NAME="AS Network Scanner"
INSTALL_DIR="/usr/local/as-network-scanner"
FALLBACK_INSTALL_DIR="/usr/local/open-audit"
WEB_ALIAS="as-network-scanner"
FALLBACK_WEB_ALIAS="open-audit"
WWWTARGETDIR="/var/www/html"

if [ "$(id -u)" != "0" ]; then
    echo "This uninstall script must be run as root."
    exit 1
fi

# Put the system nmap back as the OS ships it: install 7.0.12 limited it to the web server group and gave it capabilities.
setcap -r /usr/bin/nmap 2>/dev/null
dpkg-statoverride --remove /usr/bin/nmap >/dev/null 2>&1
chown root:root /usr/bin/nmap
chmod 0755 /usr/bin/nmap

rm -rf "$WWWTARGETDIR/$WEB_ALIAS"
rm -rf "$WWWTARGETDIR/$FALLBACK_WEB_ALIAS"

if [ -L "$FALLBACK_INSTALL_DIR" ]; then
    rm -f "$FALLBACK_INSTALL_DIR"
fi

rm -rf "$INSTALL_DIR"

exit 0
