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
- `POST /api/v1/agents/{agent}/heartbeat` – Gerätebestand, Netzwerk-Metadaten und Heartbeat
- `GET /api/v1/agents/{agent}/commands/next` – nächsten Befehl aus der Queue holen
- `POST /api/v1/commands` – Befehl für einen eigenen Agenten einreihen
- `POST /api/v1/commands/{command}/result` – Ergebnis quittieren
- `GET /api/v1/status` – Statusübersicht für das Dashboard
- `POST /api/v1/recordings` – geprüfter Upload mit SHA-256
- `GET /api/v1/recordings` und `/download` – zentrale Aufnahmen ansehen/herunterladen

Benutzer-Anfragen tragen `Authorization: Bearer <user-token>`, Agent-Anfragen weiterhin `Authorization: Bearer <agent-token>`. Jede Benutzer-Sitzung sieht nur die eigenen Standorte, Agenten, Geräte, Befehle und Aufnahmen.

## Sicherheitsgrenzen des MVP

- Standort-PCs benötigen keine eingehenden Internet-Ports.
- Benutzer- und Agent-Tokens werden serverseitig nur als SHA-256-Hash gespeichert; der Client speichert seine persönliche Sitzung und das Agent-Token lokal in der App-Konfiguration.
- Befehle werden zeitlich begrenzt, protokolliert und als `queued`, `dispatched`, `succeeded` oder `failed` geführt.
- Lokale Aufnahmen bleiben bei Uploadfehlern erhalten. Automatisches Löschen ist nicht implementiert.
- Internet-Livebild und interaktive Fernsteuerung sind bewusst nicht Teil dieses ersten Ausbaus.
