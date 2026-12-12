#!/usr/bin/env bash
# Deploy the latest main to this Pi.
# Run from the PC with:  ssh serverpi "~/bagtracker/deploy/deploy.sh"
#
# Everything lives in main() so bash has read the whole script before
# git pull can replace this file on disk.

set -euo pipefail

REPO=/home/bagtracker/bagtracker
WEB_ROOT=/var/www/html
UNIT_DIR=/etc/systemd/system
LOG="$REPO/deploy.log"

# Only our own units are installed. The other files in deploy/systemd are
# backups of OS units; several are symlinks into /usr/lib on the Pi, and
# copying over them would overwrite the OS files.
MANAGED_UNITS=(marketplace.service cloudflared.service cloudflared-update.service)
# Drop-ins for units we don't own (paths relative to deploy/systemd and /etc/systemd/system)
MANAGED_DROPINS=(lighttpd.service.d/mpsniper.conf)

# Snipe list, written by PHP (www-data); not in git
SNIPER_DATA=/var/lib/mpsniper
# Listing photos, written by PHP (www-data); not in git
PHOTO_DATA=/var/lib/bagtracker/photos

main() {
    cd "$REPO"

    if [[ -n "$(git status --porcelain)" ]]; then
        echo "ERROR: working tree in $REPO has local changes. Commit or discard them first:" >&2
        git status --short >&2
        exit 1
    fi

    local old new
    old=$(git rev-parse HEAD)
    echo "==> git pull --ff-only"
    git pull --ff-only
    new=$(git rev-parse HEAD)

    changed() { [[ "$old" != "$new" ]] && ! git diff --quiet "$old" "$new" -- "$@"; }

    local restart_zen=0 restart_lighttpd=0 reload_units=0

    # Python dependencies
    if changed requirements.txt; then
        echo "==> requirements.txt changed, installing into .venv"
        "$REPO/.venv/bin/pip" install -r requirements.txt
        restart_zen=1
    fi

    # Web files (PHP is run by php-cgi per request, so no restart needed)
    echo "==> rsync web/ -> $WEB_ROOT/"
    sudo rsync -a --delete web/ "$WEB_ROOT/"

    # Data dir for the snipe list (must exist before lighttpd's ReadWritePaths drop-in)
    sudo install -d -o www-data -g www-data -m 750 "$SNIPER_DATA"
    sudo install -d -o root -g root -m 755 "$(dirname "$PHOTO_DATA")"
    sudo install -d -o www-data -g www-data -m 750 "$PHOTO_DATA"

    # systemd units
    local unit src dst
    for unit in "${MANAGED_UNITS[@]}"; do
        src="deploy/systemd/$unit"
        dst="$UNIT_DIR/$unit"
        [[ -f "$src" ]] || continue
        if [[ -L "$dst" ]]; then
            echo "    skip $unit: $dst is a symlink"
            continue
        fi
        if ! sudo cmp -s "$src" "$dst"; then
            echo "==> installing $unit"
            sudo install -m 644 "$src" "$dst"
            reload_units=1
            [[ "$unit" == marketplace.service ]] && restart_zen=1
            [[ "$unit" == cloudflared* ]] && echo "    NOTE: $unit changed; cloudflared is not restarted automatically"
        fi
    done
    local dropin
    for dropin in "${MANAGED_DROPINS[@]}"; do
        src="deploy/systemd/$dropin"
        dst="$UNIT_DIR/$dropin"
        [[ -f "$src" ]] || continue
        if ! sudo cmp -s "$src" "$dst"; then
            echo "==> installing drop-in $dropin"
            sudo install -D -m 644 "$src" "$dst"
            reload_units=1
            [[ "$dropin" == lighttpd.service.d/* ]] && restart_lighttpd=1
        fi
    done

    if (( reload_units )); then
        echo "==> systemctl daemon-reload"
        sudo systemctl daemon-reload
    fi

    # lighttpd config
    if changed deploy/lighttpd; then
        echo "==> deploy/lighttpd changed, installing config"
        sudo rsync -a deploy/lighttpd/ /etc/lighttpd/
        sudo lighttpd -tt -f /etc/lighttpd/lighttpd.conf
        restart_lighttpd=1
    fi

    # Scraper code
    if changed scraper; then
        restart_zen=1
    fi

    if (( restart_zen )); then
        echo "==> restarting marketplace"
        sudo systemctl restart marketplace
    fi
    # Also start lighttpd again if it is down (e.g. a failed restart in an earlier deploy)
    if (( restart_lighttpd )) || ! systemctl is-active --quiet lighttpd; then
        echo "==> restarting lighttpd"
        sudo systemctl reset-failed lighttpd 2>/dev/null || true
        sudo systemctl restart lighttpd
    fi

    echo
    echo "==> status"
    sudo systemctl status marketplace lighttpd cloudflared --no-pager --lines=3 || true

    echo "$(date '+%Y-%m-%d %H:%M:%S') ${old:0:7}->${new:0:7}" >> "$LOG"
    echo
    echo "Deployed ${old:0:7} -> ${new:0:7}"
}

main "$@"
exit
