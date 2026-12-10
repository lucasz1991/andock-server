# Ausrollen auf andock.follow-flow.de

Der Server hält unter `/var/www/vhosts/follow-flow.de/andock-server` eine Kopie von `server/` (kein Git-Checkout). PHP läuft als Benutzer des Abonnements mit `/opt/plesk/php/8.3/bin/php`; Webroot ist `public/`.

So lief das Ausrollen am 2026-12-08:

1. Lokal `npm run build` und `php artisan test`.
2. Paket aus `app`, `bootstrap/app.php`, `bootstrap/providers.php`, `config`, `database/migrations|factories|seeders`, `public` (ohne `storage`), `resources`, `routes`, `tests`, `deploy` und den Dateien im Wurzelverzeichnis. Nie dabei: `.env`, `vendor`, `node_modules`, `storage`, `database/*.sqlite`, `bootstrap/cache`.
3. Auf dem Server: Sicherung des Verzeichnisses nach `/root/backups/` (nur root), `php artisan down`, Verzeichnisse mit `rsync -a --delete` abgleichen, Besitzer und Rechte setzen, `php artisan optimize:clear`, `migrate --force`, `optimize`, `up`, `andock:relay-check`.

`deploy/deploy.sh` führt genau diese Schritte aus (`pack`, `upload`, `apply`; Server über `ANDOCK_DEPLOY_HOST`). So lief das zweite Ausrollen am 2026-12-08 mit den Migrationen für Ereignis-Stufen und Direktverbindung.

## Ausrollen über Plesk

In Plesk ist für `andock.follow-flow.de` unter „Git“ das Repository `lucasz1991/andock-server` eingetragen (Zweig `main`, Ziel `/andock-server`, mit Nachschritten: `.env` auf production, `composer install`, `npm run build`, `migrate`, `optimize`). Es ist **nicht** dieses Repository: Ein Deploy in Plesk bringt genau den Stand von `andock-server` auf den Server. Am 2026-12-10 stand dort noch ein früher Stand der App; ein Klick auf „Deploy“ hat damit den laufenden Server überschrieben (alte Anmeldeseite, `/web-api` und die Downloads mit 404, `APP_ENV=local`). Datenbank und `storage/` blieben unberührt.

`ANDOCK_DEPLOY_HOST=root@<server> deploy/deploy.sh plesk` legt den committeten Stand von `server/` als neuen Commit auf `andock-server/main` (nie mit Force, die alte Geschichte bleibt) und startet danach den Deploy in Plesk. Nach jeder Änderung an `server/` diesen Schritt ausführen, dann ist der Knopf in Plesk ungefährlich. Er ersetzt `pack`/`upload`/`apply`, legt aber keine Sicherung unter `/root/backups/` an und schaltet keinen Wartungsmodus. Ein Push nach `andock-server` allein löst nichts aus: Der Webhook ist bei GitHub nicht eingetragen.

## App „Andock Mobil“ bereitstellen

Die Seite „Geräte“ bietet die App zum Laden an, sobald sie auf dem Server liegt. Die APK ist ein Bauprodukt (`powershell -File android/build-release.ps1` schreibt `vendor/mobil/andock-mobil.apk` und `version.txt` im Wurzelverzeichnis des Repositorys) und gehört nicht zum Paket von `pack`.

`ANDOCK_DEPLOY_HOST=root@<server> deploy/deploy.sh app` lädt beide Dateien nach `storage/app/private/mobil/` der Live-Installation: Prüfsumme vergleichen, Verzeichnis mit 750 und Dateien mit 640 für `<Benutzer>:psacln` anlegen, die APK in einem Schritt austauschen. Der Schritt braucht weder Wartungsmodus noch `pack`/`upload`/`apply` und ist nach jedem neuen Build der App zu wiederholen. Er bricht ab, bevor er etwas überträgt, wenn die APK älter ist als 0.4.0 (die erste Version mit Anmeldung in der App; die Seite „Geräte“ leitet genau dazu an) oder älter als `versionName` in `android/app/build.gradle.kts`: dann zuerst mit `android/build-release.ps1` neu bauen. `storage/` bleibt beim Ausrollen unberührt, die App also auch.

Liegt die APK woanders, nennt `ANDOCK_MOBIL_APK` in `.env` den absoluten Pfad (danach `php artisan optimize`). Der Webserver muss `/app/andock-mobil.apk` an PHP durchreichen; liefert er `.apk` als statische Datei selbst aus, antwortet er dort mit 404.

## Andock für den Rechner bereitstellen

Die Seite „Geräte“ und die Karte „Verbinde deinen ersten Rechner“ bieten die Desktop-App zum Laden an, sobald ihr Installer auf dem Server liegt. Dafür sind zwei Schritte nötig, in dieser Reihenfolge oder umgekehrt: einmal der Code (`pack`, `upload`, `apply`) und die Dateien (`desktop`). Ohne den Code gibt es die Adressen `/app/andock/windows` und `/app/andock/linux` nicht; ohne die Dateien sagt die Seite, dass noch kein Installer bereitliegt.

Die Installer sind Bauprodukte und gehören nicht zum Paket von `pack`: `npm run build` im Wurzelverzeichnis des Repositorys schreibt unter Windows `src-tauri/target/release/bundle/nsis/Andock_<Version>_x64-setup.exe` (rund 180 MB), unter Linux `src-tauri/target/release/bundle/deb/Andock_<Version>_amd64.deb`.

`ANDOCK_DEPLOY_HOST=root@<server> deploy/deploy.sh desktop` liest die Version aus `src-tauri/tauri.conf.json`, verlangt den Windows-Installer genau dieser Version und nimmt das Linux-Paket derselben Version mit, wenn es im Checkout liegt (es entsteht auf einem Linux-Rechner und muss vorher dorthin kopiert werden). Der Schritt nennt Größe und Baudatum des Installers, überträgt mit `scp`, vergleicht auf dem Server die SHA-256-Prüfsummen, legt das Verzeichnis `storage/app/private/desktop/` mit 750 und die Dateien mit 640 für `<Benutzer>:psacln` an und tauscht jede Datei in einem Schritt aus. Danach löscht er dort alle anderen Installer derselben Plattform, auch einen mit höherer Version: Angeboten wird, was zuletzt ausgerollt wurde, und die Platte läuft nicht voll. Ein Linux-Paket auf dem Server bleibt liegen, wenn der Schritt nur den Windows-Installer überträgt. Der Schritt braucht weder Wartungsmodus noch `pack`/`upload`/`apply` und ist nach jedem neuen Build zu wiederholen. `storage/` bleibt beim Ausrollen des Codes unberührt, die Installer also auch. Die Sicherung, die `apply` nach `/root/backups/` schreibt, lässt `storage/app/private/desktop/` aus: Sonst käme mit jedem Ausrollen des Codes eine weitere Kopie von rund 180 MB dazu. Nach dem Zurückspielen einer Sicherung ist deshalb `desktop` zu wiederholen.

Die Version steht im Dateinamen; ein Build, der nach Änderungen am Quelltext ohne neue Versionsnummer liegen geblieben ist, lässt sich daran nicht erkennen. Deshalb vor dem Schritt neu bauen oder das genannte Baudatum prüfen.

Liegen die Installer woanders, nennt `ANDOCK_DESKTOP_DIR` in `.env` das Verzeichnis als absoluten Pfad (danach `php artisan optimize`). PHP muss es lesen dürfen: Es gehört dem Benutzer des Abonnements und liegt innerhalb von `open_basedir` (bei Plesk in der Regel das Verzeichnis des Abonnements und `/tmp`). Ein Verzeichnis, das PHP nicht lesen darf, gilt als leer; die Seite sagt dann, dass kein Installer bereitliegt. Die Adressen tragen keine Dateiendung, damit nginx sie nicht selbst als statische Datei beantwortet. Nach dem ersten Ausrollen einmal angemeldet den ganzen Windows-Installer laden und die Größe vergleichen: Die Antwort kommt von PHP, und Zeitgrenzen des Webservers davor (nginx, Apache, PHP-FPM) könnten einen langen Download über eine langsame Leitung abschneiden.

Worauf zu achten ist:

- **`public/` gehört `<Benutzer>:psaserv` mit Rechten 750.** `rsync -a` aus einem unter Windows gepackten Archiv überschreibt Besitzer und Rechte des Zielverzeichnisses; danach zurücksetzen.
- **In `public/` gehört nur, was im Repository unter `server/public/` liegt** (plus `storage`-Link, `.php-ini`, `.php-version`). Bis zum 2026-12-08 lag dort eine alte Kopie des ganzen Projekts und war von außen abrufbar.
- **`.env` und `database/database.sqlite` haben Rechte 600.**
- `composer.lock` war unverändert; ändert es sich, zusätzlich `composer install --no-dev -o` als Benutzer des Abonnements.
