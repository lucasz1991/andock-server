# Andock Control Plane

Das separate Laravel-12-Projekt stellt die serverseitige Steuerung für Andock bereit. Die Desktop-Anwendung verbindet sich ausgehend als Standort-Agent; die bestehende direkte Andock-Kommunikation über TLS/mDNS im lokalen Netz bleibt unabhängig erhalten.

## Lokal starten

1. `server/.env` aus `.env.example` erzeugen und `APP_KEY` mit `php artisan key:generate` setzen.
2. `php artisan migrate --force`
3. `npm run build`
4. `php artisan serve`
5. `/register` öffnen, ein Benutzerkonto anlegen und danach `/login` für die Anmeldung verwenden.

Der Agent wird in Andock über `Control Plane` gekoppelt. Dort kann ein Benutzerkonto registriert oder ein bestehendes Konto mit E-Mail und Passwort verwendet werden. Danach werden Standort und Agent-Name mit dem persönlichen Benutzerkonto verknüpft. Die zentrale Ablage von Aufnahmen ist pro Agent optional.

## API-Kern

- `POST /api/v1/auth/register` und `/login` – Benutzerkonto und persönliche API-Sitzung
- `POST /api/v1/auth/logout` und `GET /me` – Sitzung beenden bzw. Benutzer abfragen
- `POST /api/v1/agents/enroll` – Agent-Kopplung mit persönlicher Benutzer-Sitzung
- `POST /api/v1/agents/{agent}/heartbeat` – Gerätebestand, Netzwerk-Metadaten und Heartbeat; die Antwort trägt `previews` (`true`, solange der Besitzer eine Seite mit Vorschaubildern offen hat)
- `POST /api/v1/agents/{agent}/previews` – Vorschaubild eines Geräts (Multipart: `device_id` als ID oder Seriennummer, `image` als PNG/JPEG bis 1 MB und 1920 × 1920 px, optional `taken_at`); je Route bleibt nur das neueste
- `GET /api/v1/agents/{agent}/commands/next` – nächsten Befehl aus der Queue holen; mit `?wait=20` hält der Server die Anfrage offen, bis ein Befehl eintrifft (siehe Befehlszustellung)
- `GET /api/v1/devices/{device}/preview` – das Vorschaubild dieser Route (auch unter `/web-api`), nur für den Besitzer
- `GET /api/v1/devices/{device}` – Gerät mit zuletzt gemeldeten Daten (`info`, `sensors`, `cameras`), seinen letzten 20 Befehlen und Screenshots
- `POST /api/v1/commands` – Befehl für einen eigenen Agenten einreihen
- `POST /api/v1/commands/{command}/result` – Ergebnis quittieren
- `GET /api/v1/status` – Standorte, Rechner, Geräte und die letzten 50 Befehle; Rechner und Geräte tragen `presence` (`online` bis 45 s nach dem letzten Heartbeat, `delayed` bis 5 min, sonst `offline`) sowie `preview_at` und `preview_device_id` (die Route mit dem neuesten Vorschaubild); `?previews=1` meldet für 120 s, dass Vorschaubilder gebraucht werden
- `PATCH /api/v1/sites/{site}` – Standort umbenennen
- `PATCH /api/v1/agents/{agent}` – Rechner umbenennen oder mit `site_name` einem anderen Standort zuordnen
- `POST /api/v1/recordings` – geprüfter Upload in einem Stück mit SHA-256 (ältere Clients)
- `POST /api/v1/recordings/index` – der Rechner meldet sein lokales Archiv; die Einträge erscheinen als `metadata`
- `POST /api/v1/recordings/uploads`, `PUT …/uploads/{recording}?offset=`, `POST …/uploads/{recording}/complete` – Upload in Teilen (siehe Aufzeichnungen)
- `GET /api/v1/recordings` – Aufnahmen mit den Filtern `site_id`, `agent_id`, `device_id`, `status`, `type` (`image`/`video`), `from`, `to`, `per_page`
- `POST /api/v1/recordings/{recording}/request` – Aufnahme vom Standort anfordern
- `DELETE /api/v1/recordings/{recording}` – zentrale Kopie löschen
- `GET /api/v1/recordings/{recording}/download` – zentrale Aufnahme herunterladen
- `POST /api/v1/events` – der Rechner meldet einen Auslöser der Ereignisaufnahme, beim Start und unter derselben `id` erneut beim Ende
- `GET /api/v1/events` – Ereignisse mit den Filtern `site_id`, `agent_id`, `device_id`, `kind`, `from`, `to`, `per_page`
- `PATCH /api/v1/account` – `notify_events` ein- oder ausschalten
- `POST /api/v1/pairing-codes` – Einmal-Code für die Direktverbindung eines Handys erzeugen (siehe Direktverbindung)
- `POST /api/v1/pair` – das Handy löst seinen Code ein und erhält einen eigenen Zugang (ohne Anmeldung, höchstens 10 Versuche je Minute)
- `POST /api/v1/pair/login` – das Handy koppelt sich ohne Code mit E-Mail-Adresse und Passwort des Kontos und erhält denselben eigenen Zugang (siehe Direktverbindung)
- `DELETE /api/v1/agents/{agent}` – den direkten Zugang eines Handys widerrufen

Benutzer-Anfragen tragen `Authorization: Bearer <user-token>`, Agent-Anfragen weiterhin `Authorization: Bearer <agent-token>`. Jede Benutzer-Sitzung sieht nur die eigenen Standorte, Agenten, Geräte, Befehle und Aufnahmen.

## Weboberfläche

Die Seiten Übersicht, Geräte, Aufzeichnungen, Ereignisse, Aktivität und Einstellungen liegen unter `/dashboard`, `/devices`, `/recordings`, `/events`, `/activity` und `/settings`. Sie rufen dieselben Controller über `/web-api/*` mit der Login-Session und CSRF-Schutz auf; im Seitenquelltext steht kein API-Token. Nach Änderungen an `resources/` ist `npm run build` nötig.

Die Seite „Geräte“ bietet angemeldeten Benutzern die App „Andock Mobil“ zum Laden an und führt in drei Schritten zur Kopplung ohne Code (App laden, in der App anmelden, fertig). Sie erscheint auch bei einem Konto, das noch keinen Rechner hat.

- `GET /app/andock-mobil.apk` liefert die APK als Download (`application/vnd.android.package-archive`, Dateiname `andock-mobil-<Version>.apk`), nur mit Login-Session; ohne APK auf dem Server `404`.
- `GET /app` ist die kurze Adresse, die der QR-Code auf der Seite „Geräte“ nennt: Sie führt nach `/devices`. Ein Gast landet bei beiden Adressen auf `/login` und nach der Anmeldung oder Registrierung auf `/devices`.
- Die APK ist ein Bauprodukt von `android/` und liegt nicht in Git. Der Server sucht sie unter `ANDOCK_MOBIL_APK` (absoluter Pfad; ist der Wert gesetzt, gilt nur er), sonst unter `storage/app/private/mobil/andock-mobil.apk`, sonst in einem Checkout unter `../vendor/mobil/andock-mobil.apk`. Eine `version.txt` daneben nennt die Version. `deploy/deploy.sh app` legt beide Dateien auf den Live-Server (siehe `deploy/README.md`). Fehlt die APK, sagt die Seite das und bietet die Kopplung mit Code an.

Dieselbe Seite bietet in der Karte „Andock am Rechner“ auch die Desktop-App an, also den Client für den Rechner am Standort, und führt in drei Schritten zur Kopplung (Andock laden, installieren und öffnen, in Andock unter „Control Plane“ anmelden). Die Karte steht unter der Liste der Rechner. Solange ein Konto weder Rechner noch Handy hat, zeigen alle anderen Seiten dieselben Schritte in der Karte „Verbinde deinen ersten Rechner“ (Blade-Komponente `desktop-steps`).

- `GET /app/andock/windows` und `GET /app/andock/linux` liefern den Installer als Download mit seinem ursprünglichen Dateinamen (`Andock_<Version>_x64-setup.exe` als `application/octet-stream`, `Andock_<Version>_amd64.deb` als `application/vnd.debian.binary-package`), nur mit Login-Session; ein Gast landet auf `/login` und danach auf `/devices`. Ohne Installer für die Plattform `404`. Die Adresse trägt bewusst keinen Dateinamen und keine Endung: Ein Webserver davor, der `.exe` selbst als statische Datei ausliefert, würde sie sonst nicht an PHP durchreichen.
- Die Installer sind Bauprodukte von `src-tauri/` und liegen nicht in Git. Der Server sucht sie im Verzeichnis `ANDOCK_DESKTOP_DIR` (absoluter Pfad; ist der Wert gesetzt, gilt nur er), sonst in `storage/app/private/desktop`, sonst in einem Checkout unter `../src-tauri/target/release/bundle/nsis` und `…/deb` (nur für die Entwicklung, nicht mit `APP_ENV=production`). Ein Verzeichnis, das PHP nicht lesen darf (Rechte, `open_basedir`), gilt als leer. Es zählen nur Dateien, die genau so heißen, wie Tauri sie schreibt, mit einer Version aus Ziffern und Punkten; alles andere im Verzeichnis wird übergangen. Je Plattform wird die höchste Version angeboten (`App\Support\DesktopApp`). `deploy/deploy.sh desktop` legt sie auf den Live-Server (siehe `deploy/README.md`).
- Der Windows-Installer hat rund 180 MB. Die Antwort wird in Teilen von der Platte gesendet, nie als Ganzes in den Speicher gelesen, und beantwortet Range-Anfragen; ein laufender Download belegt so lange einen PHP-Worker.
- Der Windows-Installer ist nicht signiert (`src-tauri/tauri.conf.json` und `tauri.windows.conf.json` nennen kein Zertifikat). Die Seite weist deshalb darauf hin, dass Windows beim ersten Start vor einem unbekannten Herausgeber warnen kann. Wird der Installer signiert, gehört der Hinweis aus `resources/views/components/desktop-steps.blade.php` entfernt.
- Fehlt der Installer, sagt die Seite das, statt einen Knopf ohne Ziel zu zeigen; liegt nur das Linux-Paket da, nennt sie das Fehlen des Windows-Installers.

Ein im Web angeforderter Screenshot wird vom Rechner am Standort lokal gespeichert und zusätzlich hochgeladen, auch wenn die zentrale Aufnahmeablage ausgeschaltet ist. Er erscheint unter Aufzeichnungen und am Befehl als „Ansehen“.

Die Geräteseite `/devices/{id}` zeigt Akku, Speicher, Arbeitsspeicher, Systemdaten, Sensoren, Kameras und Screenshots. Die Ergebnisse von `device_info`, `sensor_snapshot` und `list_cameras` werden am Gerät gespeichert und bleiben sichtbar, wenn der Rechner offline ist. Sensorwerte setzen das in Andock gekoppelte Sensor-Modul (Termux) voraus.

## Aufzeichnungen

Eine Aufnahme hat einen von vier Zuständen: `metadata` (liegt nur am Standort), `requested` (im Web angefordert), `uploading` und `available` (zentral gespeichert und geprüft). Der Rechner meldet sein Archiv beim Start und danach etwa alle fünf Minuten. Einträge ohne zentrale Kopie verschwinden, sobald die Datei am Standort fehlt.

Die Seite `/recordings` filtert nach Standort, Rechner, Gerät, Art, Speicherort und Tag, zeigt die Aufnahmen eines Tages auf einer Zeitleiste und spielt zentrale Aufnahmen direkt ab (Range-Anfragen, Videos lassen sich spulen). „Anfordern“ reiht den Befehl `upload_recording` ein; er gilt 15 Minuten. Scheitert er, steht die Aufnahme wieder auf `metadata`. „Löschen“ entfernt nur die zentrale Kopie, endgültig und nach Rückfrage; die Datei am Standort bleibt und wird mit der nächsten Archivmeldung wieder gelistet.

Der Upload läuft in Teilen von `ANDOCK_UPLOAD_CHUNK_BYTES` (Standard 4 MiB). Der Server nennt beim Start den Stand `offset`; ein abgebrochener Upload setzt dort fort. Passt ein Teil nicht an den Stand, antwortet der Server mit 409 und dem richtigen `offset`. Erst wenn Größe und SHA-256 stimmen, wird die Datei `available`; bei falscher Prüfsumme wird der Teilstand verworfen. `ANDOCK_MAX_RECORDING_BYTES` begrenzt die Dateigröße (Standard 8 GiB). Der Webserver muss Anfragen in Teilgröße annehmen (`post_max_size`, bei nginx `client_max_body_size`). Unvollständige Teile liegen unter `storage/app/private/uploads` und werden derzeit nicht automatisch aufgeräumt.

## Überwachung und Ereignisse

Regeln und Erkennung laufen weiterhin im Andock-Fenster am Standort. Der Server kennt nur den Stand, den das Fenster meldet, und schickt Änderungen als Befehle:

- Der Heartbeat trägt `monitoring` (je Gerät: `armed`, `recording`, `auto`, `starting`, `problem`, `areas`, `lead`, `tail`) und `vision` (Erkennungseinstellungen des Rechners). Der Stand steht an `devices.monitoring` und `agents.vision`.
- `monitoring_config` (Bereiche, Vor- und Nachlauf), `monitoring_start`, `monitoring_stop` und `vision_config` werden vom Server geprüft und vom Fenster ausgeführt. Antwortet das Fenster nicht innerhalb von 12 Sekunden, schlägt der Befehl fehl.
- Die Überwachung braucht am Standort ein sichtbares Andock-Fenster und belegt dort das Kamera-Livebild des Geräts. Warum sie nicht startet, steht in `problem` und im Tab „Überwachung“ der Geräteseite.
- Ein Ereignis entsteht, wenn ein Bereich auslöst und die Aufnahme startet. Es trägt Auslöser, Bereich, Gerät, Beginn, Ende und den Archivschlüssel der Aufnahme, aber kein Bild. Die Ereignisliste verknüpft es mit der Aufnahme, sobald das Archiv sie gemeldet hat.
- Die Seite „Überwachung“ zeigt je überwachtem Gerät ein Vorschaubild. Es fließt nur, solange sie offen ist: Sie fragt den Status mit `?previews=1` ab, der Heartbeat antwortet dann mit `previews: true`, und Andock schickt etwa alle 15 s ein Bild je scharf geschalteter oder aufnehmender Überwachung. Die Bilder liegen unter `storage/app/private/previews` und verschwinden mit dem Agenten.
- Mit „E-Mail bei einem Ereignis“ unter Einstellungen geht je Gerät höchstens alle 10 Minuten eine Mail an die Kontoadresse. Dafür muss der Mailversand in `.env` eingerichtet sein (`MAIL_MAILER` steht im Auslieferungszustand auf `log`).

## Direktverbindung

Ein Handy kann sich mit der App „Andock Mobil“ (`android/`) selbst beim Server melden: über mobile Daten, ohne Rechner und auch dann, wenn Andock am Standort beendet ist. Es wird dafür ein Agent der Art `phone` (`agents.kind`), der genau ein Gerät meldet: sich selbst (`agents.device_key`).

- **Koppeln mit Anmeldung:** Der einfache Weg ohne Code. Der Besitzer lädt die App im Web unter „Geräte“ und meldet sich in der App mit dem Konto an. `POST pair/login` nimmt `email` und `password`, dazu wahlweise `name`, `model`, `install_id` und `site_id`, und antwortet wie `POST pair` mit `agent_id`, `token`, `device_id`, `name`, `site_name` und `server_time` (`201`, `Cache-Control: no-store`). Das Passwort dient nur dieser einen Prüfung: Es entsteht keine Benutzer-Sitzung, gespeichert oder protokolliert wird es nicht. Regeln:
  - Falsches Passwort und unbekannte Adresse erhalten dieselbe Antwort (`422`) und kosten dieselbe Rechenzeit: Auch für eine unbekannte Adresse wird ein Passwort-Hash geprüft. Nach 5 Fehlversuchen für eine Adresse von einer IP ruht die Anmeldung 15 Minuten (`429`, `Retry-After`); dazu gelten höchstens 10 Anfragen je Minute und IP (`429`). Alle Antworten tragen ein deutsches `message`.
  - Hat das Konto genau einen Standort, gehört das Handy dorthin. Hat es keinen, entsteht „Mein Standort“. Bei mehreren antwortet der Server mit `409` und `sites` (`id`, `name`); die App fragt nach und wiederholt den Aufruf mit `site_id`. Ein fremder Standort ergibt `422`.
  - Meldet sich dieselbe Installation (`install_id`) erneut an, behält sie Agent und `device_id` und bekommt nur ein neues Token; der Standort wird dann nicht erneut erfragt. Mit einer anderen `site_id` zieht sie um: Es entsteht ein neues Gerät, der alte Zugang endet.
  - Die Anmeldung weiß nicht, ob ein Rechner dasselbe Handy schon meldet. Ein Handy, das auch an einem Rechner hängt, wird deshalb mit einem Code von seiner Geräteseite gekoppelt, sonst steht es doppelt in der Liste.
  - Im Audit-Log steht `agent.paired` mit `method: login`.
- **Koppeln mit Code:** `POST pairing-codes` liefert einen Code aus acht unverwechselbaren Zeichen (`ABCD-EFGH`), der zehn Minuten und genau einmal gilt; gespeichert wird nur sein Hash. Der Code gehört zu einem Gerät, das ein Rechner schon meldet (`device` = Zeile der Geräteliste, oder `agent_id` + `device_key` aus Andock am Standort), oder zu einem neuen Gerät an einem Standort (`site_id`). Die Antwort enthält die Serveradresse und den Link `andock://pair?u=…&c=…`, den das Web als QR-Code zeigt. Mit `POST pair` tauscht das Handy den Code gegen `agent_id`, `token` und `device_id`. Erneutes Koppeln desselben Handys ersetzt den alten Zugang.
- **Wege:** Jede Zeile in `devices` ist ein Weg. Zeilen eines Standorts mit derselben `device_id` sind dasselbe Handy; `status` und die Geräteseite zeigen es einmal, mit `routes` (Rechner oder direkt, Netz, Zustand, zuletzt gemeldet). Der Weg über den Rechner hat Vorrang, weil nur er aufzeichnet, überwacht und Screenshots macht. Fällt er aus, trägt der direkte Weg das Gerät; die Daten (`info`, `cameras`) sind die jeweils neuesten aller Wege.
- **Befehle:** `POST commands` schickt einen Befehl an den besten Weg, der ihn kann (`App\Support\Routes::target`). Die App kann `status`, `device_info`, `list_cameras`, `live_start` und `live_stop`; alles andere wartet auf den Rechner. Das Livebild läuft wie beim Rechner über WebRTC, über mobile Daten in kleinerer Auflösung.
- **Meldung:** Das Handy meldet sich wie ein Rechner alle 15 Sekunden (`heartbeat`), darf dabei nur sein eigenes Gerät nennen und erfährt in der Antwort, ob es das Gerät gerade trägt (`route: active`) oder hinter einem Rechner bereitsteht (`standby`). Einmal je Minute schickt es Akku- und Systemdaten mit.
- **Widerrufen:** `DELETE agents/{agent}` löscht den Zugang; das Handy erhält danach `401` und verlangt eine neue Kopplung. Rechner lassen sich so nicht entfernen.

Jede wartende App fragt ohne Long-Poll alle 3 Sekunden nach Befehlen (in Bereitschaft alle 10). Das kostet mobile Daten; mit `ANDOCK_LONG_POLL_SECONDS` (siehe unten) sinkt der Verbrauch deutlich, belegt aber je Handy einen PHP-Worker.

## Befehlszustellung

Der Client meldet sich alle 15 Sekunden und fragt getrennt davon nach Befehlen. Ohne weitere Einstellung fragt er alle 3 Sekunden. Mit `ANDOCK_LONG_POLL_SECONDS=20` in `.env` hält der Server die Anfrage bis zu 20 Sekunden offen und liefert einen Befehl sofort aus. Jeder wartende Rechner belegt in dieser Zeit einen PHP-Worker; der Wert bleibt deshalb 0, solange der Webserver dafür keine Reserve hat (auch bei `php artisan serve`).

## Sicherheitsgrenzen des MVP

- Standort-PCs benötigen keine eingehenden Internet-Ports.
- Benutzer- und Agent-Tokens werden serverseitig nur als SHA-256-Hash gespeichert; der Client speichert seine persönliche Sitzung und das Agent-Token lokal in der App-Konfiguration.
- Befehle werden zeitlich begrenzt, protokolliert und als `queued`, `dispatched`, `succeeded` oder `failed` geführt.
- Lokale Aufnahmen bleiben bei Uploadfehlern erhalten. Automatisches Löschen ist nicht implementiert.
- Internet-Livebild und interaktive Fernsteuerung sind bewusst nicht Teil dieses ersten Ausbaus.

## Livebild

Der Tab „Live“ einer Geräteseite zeigt die Rückkamera eines Handys. Das Bild läuft über WebRTC verschlüsselt und direkt zwischen dem Rechner am Standort und dem Browser; der Server vermittelt nur den Aufbau.

1. Der Browser erzeugt ein Angebot (SDP mit allen Kandidaten) und legt den Befehl `live_start` für das Gerät an. Der Server ergänzt `ice_servers` und lässt den Befehl nach 45 Sekunden verfallen.
2. Der Rechner startet die Kamera (1280×720, 2 Mbit/s; läuft sie dort schon, wird sie mit ihren Werten mitbenutzt), antwortet im Befehlsergebnis mit seinem SDP und sendet das H.264-Bild des Handys unverändert.
3. Der Browser liest die Antwort über `GET commands/{id}`. In Listen (`status`, Geräteseite) fehlt das SDP.

`live_stop` gibt die Kamera sofort frei. Der Rechner beendet das Livebild auch, wenn die Verbindung abreißt, nach 30 Minuten oder wenn jemand am Standort im Andock-Fenster auf „Beenden“ klickt; dort wird jede laufende Betrachtung angezeigt. Je Handy gibt es einen Zuschauer, ein neuer löst den alten ab. Start und Ende stehen als `live.started` und `live.stopped` im Audit-Log.

`ANDOCK_STUN_URLS` nennt STUN-Server (durch Komma getrennt, `stun:host:port`), die Browser und Rechner für den Weg zueinander nutzen. Ohne Eintrag klappt das Livebild nur im selben Netz.

`ANDOCK_TURN_URLS` (durch Komma getrennt, `turn:host:3478`, `turns:host:5349?transport=tcp`) und `ANDOCK_TURN_SECRET` schalten ein Relay dazu, über das das Bild läuft, wenn kein direkter Weg besteht: hinter Mobilfunk, Firmen-Firewalls und symmetrischem NAT. Das Geheimnis ist das `static-auth-secret` eines coturn mit `use-auth-secret`. Der Server leitet daraus je Livebild einen Zugang ab, der nach `ANDOCK_TURN_SECONDS` (Standard 3600, mindestens 600) endet: einen für den Browser (`GET /api/v1/live/ice`, höchstens 30 Abrufe je Minute) und einen für den Rechner am Standort im Befehl `live_start`. Das Geheimnis selbst verlässt den Server nicht. Das Bild bleibt auch über das Relay Ende-zu-Ende verschlüsselt; die Seite zeigt „Direkt verbunden“ oder „Über Relay verbunden“. Der in LiveKit eingebaute TURN eignet sich dafür nicht, er leitet nur an den LiveKit-Server selbst weiter. Am coturn gehören private Zieladressen gesperrt (`denied-peer-ip`) und Kontingente gesetzt (`user-quota`, `total-quota`), sonst wird das Relay missbraucht. `deploy/coturn/install.sh` richtet einen solchen coturn ein (siehe `deploy/coturn/README.md`); `php artisan andock:relay-check` prüft danach, ob Adresse, Port, Firewall und Geheimnis zusammenpassen.

Ton und Handys an anderen Rechnern des Standorts fehlen noch. Ist der Rechner nicht erreichbar und das Handy direkt gekoppelt, liefert die App das Livebild selbst (siehe Direktverbindung).
