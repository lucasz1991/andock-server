# coturn für das Livebild

Das Livebild läuft direkt zwischen Browser und Standort-Rechner. Wo kein direkter Weg besteht (Mobilfunk, Firmen-Firewall, symmetrisches NAT), reicht ein TURN-Relay die verschlüsselten Pakete weiter. `install.sh` richtet dafür coturn ein.

## Einrichten

Als root auf dem Server, auf dem das Relay laufen soll:

```
sudo bash install.sh --domain andock.follow-flow.de --public-ip 82.165.55.230 --env /pfad/zu/andock/.env
cd /pfad/zu/andock && php artisan config:clear && php artisan andock:relay-check
```

Das Skript

- installiert coturn (apt oder dnf) und schreibt `/etc/turnserver.conf` neu; die alte Datei bleibt als `turnserver.conf.before-andock`,
- lauscht auf UDP und TCP **3479** (3478 gehört auf diesem Server LiveKit) und vergibt Relay-Ports **UDP 49160–49999** (LiveKit nutzt üblicherweise 50000–60000),
- erzeugt ein Geheimnis und trägt es mit `--env` zusammen mit `ANDOCK_STUN_URLS` und `ANDOCK_TURN_URLS` in die `.env` von Andock ein (Kopie: `.env.before-turn`); das Geheimnis wird nie ausgegeben,
- sperrt Weiterleitungen in private und lokale Netze und begrenzt die Zahl der Zugänge (`user-quota=12`, `total-quota=200`, 12 Mbit/s je Sitzung),
- öffnet die Ports in `ufw` oder `firewalld`, wenn eines davon aktiv ist.

Ein zweiter Lauf behält das Geheimnis und schreibt nur die Konfiguration neu.

## Von Hand zu erledigen

- **Firewall des Hosters und Plesk-Firewall:** UDP 3479, TCP 3479 und UDP 49160–49999 freigeben. Von außen war TCP 3479 am 2026-12-08 gefiltert.
- **Prüfen:** `php artisan andock:relay-check` holt mit einem frisch abgeleiteten Zugang eine Relay-Adresse und sagt, ob Adresse, Port, Firewall und Geheimnis zusammenpassen. Danach ein Livebild aus dem Mobilfunknetz starten; die Seite muss „Über Relay verbunden“ zeigen.

## Noch nicht enthalten

- **TLS auf 443 oder 5349** für Netze, die nur HTTPS durchlassen. Dafür braucht coturn Zugriff auf ein Zertifikat der Domain und einen freien Port; 443 belegt der Webserver. Ob der Standort-Rechner TURN über TCP oder TLS nutzen kann, ist nicht geprüft.
- **Überwachung:** coturn schreibt ins Systemprotokoll (`journalctl -u coturn`), Kennzahlen werden nicht erfasst.

## Stand auf andock.follow-flow.de (2026-12-08)

- coturn 4.6.1 (Ubuntu 24.04) läuft mit dieser Konfiguration; das Skript liegt als `/root/andock-coturn-install.sh` auf dem Server.
- Auf dem Server geprüft mit `turnutils_uclient`: abgeleiteter Zugang wird angenommen und leitet Daten weiter, ein falsches Passwort wird abgewiesen, ein privates Ziel mit 403 gesperrt. LiveKit (UDP 3478, 59998, 59999) läuft unverändert.
- `ANDOCK_STUN_URLS`, `ANDOCK_TURN_URLS` und `ANDOCK_TURN_SECRET` stehen in der `.env` von `/var/www/vhosts/follow-flow.de/andock-server`. Der Stand mit Schritt 4.1/4.2 ist dort ausgerollt; `php artisan andock:relay-check` meldet auf dem Server „Zugang angenommen“.
- **Von außen noch nicht erreichbar:** UDP und TCP 3479 laufen in eine Zeitüberschreitung, obwohl auf dem Server keine Firewall aktiv ist. Die Freigabe fehlt in der Firewall des Hosters (UDP 3479, TCP 3479, UDP 49160–49999).
