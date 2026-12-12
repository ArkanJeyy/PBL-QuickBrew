#!/bin/sh
set -e

PORT="${PORT:-80}"

sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

MENU_DIR="/var/www/html/public/assets/images/menu"
mkdir -p "${MENU_DIR}"

for f in /opt/quickbrew-seed-menu/*; do
    [ -e "$f" ] || continue
    base=$(basename "$f")
    if [ ! -e "${MENU_DIR}/${base}" ]; then
        cp -p "$f" "${MENU_DIR}/${base}"
    fi
done

chown -R www-data:www-data "${MENU_DIR}"
chmod -R 775 "${MENU_DIR}"

rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*

exec apache2-foreground
