# Andock Control Plane

Das separate Laravel-12-Projekt stellt die serverseitige Steuerung für Andock bereit. Die Desktop-Anwendung verbindet sich ausgehend als Standort-Agent; die bestehende direkte Andock-Kommunikation über TLS/mDNS im lokalen Netz bleibt unabhängig erhalten.

## Lokal starten

1. `server/.env` aus `.env.example` erzeugen und `ANDOCK_BOOTSTRAP_TOKEN` sowie `ANDOCK_ADMIN_TOKEN` durch lange eigene Werte ersetzen.
2. `php artisan migrate --force`
3. `npm run build`
4. `php artisan serve`
5. `/login` öffnen und mit `ANDOCK_ADMIN_TOKEN` anmelden.

Der Agent wird in Andock über `Control Plane` gekoppelt. Dafür werden Server-URL, Bootstrap-Token, Standort und Agent-Name eingetragen. Die zentrale Ablage von Aufnahmen ist pro Agent optional.

## API-Kern

- `POST /api/v1/agents/enroll` – einmalige Agent-Kopplung mit Bootstrap-Token
- `POST /api/v1/agents/{agent}/heartbeat` – Gerätebestand, Netzwerk-Metadaten und Heartbeat
- `GET /api/v1/agents/{agent}/commands/next` – nächsten Befehl aus der Queue holen
- `POST /api/v1/commands` – Befehl als Administrator einreihen
- `POST /api/v1/commands/{command}/result` – Ergebnis quittieren
- `GET /api/v1/status` – Statusübersicht für das Dashboard
- `POST /api/v1/recordings` – geprüfter Upload mit SHA-256
- `GET /api/v1/recordings` und `/download` – zentrale Aufnahmen ansehen/herunterladen

Agent-Anfragen tragen `Authorization: Bearer <agent-token>`. Dashboard/API-Anfragen tragen `X-Andock-Admin-Token`.

## Sicherheitsgrenzen des MVP

- Standort-PCs benötigen keine eingehenden Internet-Ports.
- Tokens werden serverseitig nur als SHA-256-Hash gespeichert; der Agent speichert sein Token lokal in der App-Konfiguration.
- Befehle werden zeitlich begrenzt, protokolliert und als `queued`, `dispatched`, `succeeded` oder `failed` geführt.
- Lokale Aufnahmen bleiben bei Uploadfehlern erhalten. Automatisches Löschen ist nicht implementiert.
- Internet-Livebild und interaktive Fernsteuerung sind bewusst nicht Teil dieses ersten Ausbaus.
