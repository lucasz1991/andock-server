#!/usr/bin/env bash
# Rolls server/ out to the live server, following README.md in this directory.
#
#   ANDOCK_DEPLOY_HOST=root@<server> deploy/deploy.sh pack     # after `npm run build` and `php artisan test`
#   ANDOCK_DEPLOY_HOST=root@<server> deploy/deploy.sh upload
#   ANDOCK_DEPLOY_HOST=root@<server> deploy/deploy.sh apply    # changes the live server
#   ANDOCK_DEPLOY_HOST=root@<server> deploy/deploy.sh app      # only the phone app; changes the live server
#   ANDOCK_DEPLOY_HOST=root@<server> deploy/deploy.sh desktop  # only the desktop installers; changes the live server
#
# apply: backup to /root/backups (without the desktop installers), maintenance mode, rsync, owner and rights, migrate, optimize, up.
# The package never holds .env, vendor, node_modules, storage, the database or bootstrap/cache.
# app: puts vendor/mobil/andock-mobil.apk and version.txt (build products of android/, outside server/)
# into storage/app/private/mobil, where the devices page offers them for download. Independent of the other steps.
# Refuses an APK that is older than the source in android/ or has no sign-in yet: build it again first.
# desktop: puts the installer of the desktop app in the version src-tauri/tauri.conf.json names
# (src-tauri/target/release/bundle/nsis/Andock_<version>_x64-setup.exe, and bundle/deb/Andock_<version>_amd64.deb
# when it lies there; build products, outside server/) into storage/app/private/desktop, where the dashboard offers
# them for download, and removes the other installers of the same platform there. Independent of the other steps.
# plesk: Plesk deploys lucasz1991/andock-server into the same directory. This step puts the committed server/ there
# as a new commit and lets Plesk deploy it, so a deploy started in Plesk never brings an old state back.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
HOST=${ANDOCK_DEPLOY_HOST:?set ANDOCK_DEPLOY_HOST, for example root@server}
OUT=${ANDOCK_DEPLOY_OUT:-${TMPDIR:-/tmp}}
STAMP=${STAMP:-$(date +%Y%m%d-%H%M)}
HERE="$OUT"
PKG="$HERE/andock-server-$STAMP.tar.gz"
FILES=".editorconfig .gitattributes .gitignore README.md artisan composer.json composer.lock package-lock.json package.json phpunit.xml vite.config.js"
DIRS="app config database/migrations database/factories database/seeders resources routes tests deploy"
# The first version of Andock Mobil that can sign in with the account instead of a code.
SIGN_IN=0.4.0

case "${1:-}" in
pack)
    cd "$ROOT"
    tar czf "$PKG" --exclude='public/storage' --exclude='public/hot' $DIRS public bootstrap/app.php bootstrap/providers.php $FILES
    tar tzf "$PKG" | grep -E '(^|/)\.env|^vendor/|node_modules/|^storage/|\.sqlite|bootstrap/cache' && { echo "FORBIDDEN CONTENT"; exit 1; } || true
    echo "packed $PKG ($(tar tzf "$PKG" | wc -l) entries, $(du -h "$PKG" | cut -f1))"
    echo "$STAMP" > "$HERE/deploy.stamp"
    ;;
upload)
    STAMP=$(cat "$HERE/deploy.stamp"); PKG="$HERE/andock-server-$STAMP.tar.gz"
    scp -o BatchMode=yes "$PKG" "$HOST:/root/andock-server-$STAMP.tar.gz"
    ;;
apply)
    STAMP=$(cat "$HERE/deploy.stamp")
    ssh -o BatchMode=yes "$HOST" "STAMP=$STAMP DIRS='$DIRS' FILES='$FILES' bash -s" <<'REMOTE'
set -euo pipefail
D=/var/www/vhosts/follow-flow.de/andock-server
U=$(stat -c %U "$D/public")
PHP=/opt/plesk/php/8.3/bin/php
S=/root/deploy-$STAMP
run() { (cd "$D" && sudo -u "$U" "$PHP" artisan "$@"); }

mkdir -p /root/backups && chmod 700 /root/backups
# The desktop installers stay out: about 180 MB of build products that `desktop` puts back, copied again with every rollout.
rsync -a --exclude node_modules --exclude /storage/app/private/desktop "$D/" "/root/backups/andock-$STAMP/"
echo "backup: /root/backups/andock-$STAMP ($(du -sh /root/backups/andock-$STAMP | cut -f1))"
rm -rf "$S" && mkdir -p "$S" && tar xzf "/root/andock-server-$STAMP.tar.gz" -C "$S"

run down
trap 'echo "FAILED - site is still in maintenance mode; backup in /root/backups/andock-'"$STAMP"'"' ERR
for dir in $DIRS; do rsync -a --delete "$S/$dir/" "$D/$dir/"; done
rsync -a --delete --exclude storage --exclude .php-ini --exclude .php-version "$S/public/" "$D/public/"
cp "$S/bootstrap/app.php" "$S/bootstrap/providers.php" "$D/bootstrap/"
for file in $FILES; do cp "$S/$file" "$D/$file"; done

cd "$D"
chown -hR "$U":psacln $DIRS public bootstrap/app.php bootstrap/providers.php $FILES
find $DIRS public -type d -exec chmod 755 {} +
find $DIRS public -type f -exec chmod 644 {} +
chmod 644 bootstrap/app.php bootstrap/providers.php $FILES
chown "$U":psaserv "$D" "$D/public" && chmod 750 "$D" "$D/public"
chmod 600 public/.php-ini public/.php-version .env database/database.sqlite

run optimize:clear
run migrate --force
run optimize
run up
trap - ERR
run andock:relay-check || echo "relay-check reported a problem (see above)"
stat -c '%U:%G %a %n' "$D" "$D/public" "$D/.env" "$D/database/database.sqlite"
run migrate:status | tail -4
rm -rf "$S" "/root/andock-server-$STAMP.tar.gz"
REMOTE
    ;;
app)
    MOBIL="$ROOT/../vendor/mobil"
    [ -s "$MOBIL/andock-mobil.apk" ] && [ -s "$MOBIL/version.txt" ] || { echo "no APK in $MOBIL - build it with android/build-release.ps1"; exit 1; }
    SUM=$(sha256sum "$MOBIL/andock-mobil.apk" | cut -d' ' -f1)
    VERSION=$(tr -d '[:space:]' < "$MOBIL/version.txt")
    # The version travels inside a command line; anything but a plain version stops here.
    case "$VERSION" in ''|*[!0-9A-Za-z._-]*) echo "unexpected content in $MOBIL/version.txt"; exit 1 ;; esac
    # The devices page tells the owner to sign in inside the app. A build left over from before that
    # (older than $SIGN_IN, or than the source next to it) has no sign-in, or would go out as something it is not.
    SOURCE=$(sed -n 's/^ *versionName *= *"\([0-9A-Za-z._-]*\)".*/\1/p' "$ROOT/../android/app/build.gradle.kts" 2>/dev/null | head -n 1 || true)
    for NEED in "$SIGN_IN" ${SOURCE:-}; do
        [ "$(printf '%s\n' "$NEED" "$VERSION" | sort -V | head -n 1)" = "$NEED" ] && continue
        echo "the APK in $MOBIL is $VERSION, older than $NEED - build it again with android/build-release.ps1"; exit 1
    done
    scp -o BatchMode=yes "$MOBIL/andock-mobil.apk" "$HOST:/root/andock-mobil.apk"
    ssh -o BatchMode=yes "$HOST" "SUM=$SUM VERSION='$VERSION' bash -s" <<'REMOTE'
set -euo pipefail
D=/var/www/vhosts/follow-flow.de/andock-server
U=$(stat -c %U "$D/public")
T="$D/storage/app/private/mobil"
trap 'rm -f /root/andock-mobil.apk' EXIT
echo "$SUM  /root/andock-mobil.apk" | sha256sum -c -
# Only PHP reads these files, and it runs as the owner of the subscription.
install -d -o "$U" -g psacln -m 750 "$T"
install -o "$U" -g psacln -m 640 /root/andock-mobil.apk "$T/andock-mobil.apk.new"
# Renaming swaps the file in one step, so a download that is running never gets two halves.
mv -f "$T/andock-mobil.apk.new" "$T/andock-mobil.apk"
printf '%s' "$VERSION" > "$T/version.txt" && chown "$U":psacln "$T/version.txt" && chmod 640 "$T/version.txt"
stat -c '%U:%G %a %s %n' "$T" "$T/andock-mobil.apk" "$T/version.txt"
echo "Andock Mobil $VERSION is offered for download"
REMOTE
    ;;
desktop)
    BUNDLE="$ROOT/../src-tauri/target/release/bundle"
    # The version the source names decides which build goes out; an installer left over from an earlier one is not sent.
    VERSION=$(sed -n 's/^ *"version" *: *"\([^"]*\)".*/\1/p' "$ROOT/../src-tauri/tauri.conf.json" 2>/dev/null | head -n 1 || true)
    # The version travels inside file names and a command line, and the server only offers names made of digits and dots.
    case "$VERSION" in ''|.*|*.|*..*|*[!0-9.]*) echo "no plain version (digits and dots) in src-tauri/tauri.conf.json"; exit 1 ;; esac
    EXE="Andock_${VERSION}_x64-setup.exe"; DEB="Andock_${VERSION}_amd64.deb"
    [ -s "$BUNDLE/nsis/$EXE" ] || { echo "no $EXE in $BUNDLE/nsis - build it with npm run build in the repository root"; exit 1; }
    SUM_EXE=$(sha256sum "$BUNDLE/nsis/$EXE" | cut -d' ' -f1)
    # The Linux package is built on another machine; it goes along only when it lies here in the same version.
    SUM_DEB=""; [ -s "$BUNDLE/deb/$DEB" ] && SUM_DEB=$(sha256sum "$BUNDLE/deb/$DEB" | cut -d' ' -f1)
    # The name only tells the version. The date shows whether this is the build that was meant.
    echo "sending $EXE ($(du -h "$BUNDLE/nsis/$EXE" | cut -f1), built $(date -r "$BUNDLE/nsis/$EXE" '+%Y-%m-%d %H:%M' 2>/dev/null || echo unknown))${SUM_DEB:+ and $DEB}"
    scp -o BatchMode=yes "$BUNDLE/nsis/$EXE" "$HOST:/root/$EXE"
    [ -z "$SUM_DEB" ] || scp -o BatchMode=yes "$BUNDLE/deb/$DEB" "$HOST:/root/$DEB"
    ssh -o BatchMode=yes "$HOST" "VERSION='$VERSION' SUM_EXE=$SUM_EXE SUM_DEB=$SUM_DEB bash -s" <<'REMOTE'
set -euo pipefail
D=/var/www/vhosts/follow-flow.de/andock-server
U=$(stat -c %U "$D/public")
T="$D/storage/app/private/desktop"
EXE="Andock_${VERSION}_x64-setup.exe"; DEB="Andock_${VERSION}_amd64.deb"
trap 'rm -f "/root/$EXE" "/root/$DEB"' EXIT
echo "$SUM_EXE  /root/$EXE" | sha256sum -c -
[ -z "$SUM_DEB" ] || echo "$SUM_DEB  /root/$DEB" | sha256sum -c -
# Only PHP reads these files, and it runs as the owner of the subscription.
install -d -o "$U" -g psacln -m 750 "$T"
put() { # file name, pattern of all installers of its platform
    install -o "$U" -g psacln -m 640 "/root/$1" "$T/$1.new"
    # Renaming swaps the file in one step, so a download that is running never gets two halves.
    mv -f "$T/$1.new" "$T/$1"
    # One installer per platform stays: older ones would fill the disk (about 180 MB each), and a higher
    # version left behind would be offered instead of the one that was just rolled out.
    find "$T" -maxdepth 1 -type f \( -name "$2" -o -name "$2.new" \) ! -name "$1" -printf 'removed %f\n' -delete
}
put "$EXE" 'Andock_*_x64-setup.exe'
[ -z "$SUM_DEB" ] || put "$DEB" 'Andock_*_amd64.deb'
stat -c '%U:%G %a %s %n' "$T" "$T"/Andock_*
echo "Andock $VERSION is offered for download${SUM_DEB:+ (Windows and Linux)}"
REMOTE
    ;;
plesk)
    # Plesk deploys the repository andock-server, not this one: without this step a deploy there puts an old
    # state of the app back. The committed server/ becomes one commit on top of it (never forced), then Plesk deploys.
    cd "$ROOT"
    URL=${ANDOCK_PLESK_REPO:-https://github.com/lucasz1991/andock-server.git}
    [ -z "$(git status --porcelain -- .)" ] || { echo "server/ has uncommitted changes: commit them first"; exit 1; }
    git fetch -q "$URL" main
    TREE=$(git rev-parse HEAD:server)
    if [ "$(git rev-parse 'FETCH_HEAD^{tree}')" = "$TREE" ]; then
        echo "andock-server already carries server/ of $(git rev-parse --short HEAD)"
    else
        COMMIT=$(git commit-tree "$TREE" -p FETCH_HEAD -m "Sync with phonydevices/server at $(git rev-parse --short HEAD)")
        git push "$URL" "$COMMIT:refs/heads/main"
    fi
    # Plesk's own steps follow: composer install, npm run build, .env to production, migrate, optimize.
    ssh -o BatchMode=yes "$HOST" 'plesk ext git --fetch -domain andock.follow-flow.de -name andock-server.git && plesk ext git --deploy -domain andock.follow-flow.de -name andock-server.git'
    echo "Plesk deployed $(git rev-parse --short HEAD)"
    ;;
*) echo "usage: $0 pack|upload|apply|app|desktop|plesk"; exit 2 ;;
esac
