# Helferplanung – Freiwillige Feuerwehr Lorsbach e.V.

Online-Tool zur Schichten- und Helferplanung für Vereinsveranstaltungen.  
Helfer tragen sich selbst ein, das Orga-Team sieht alle Kontaktdaten und exportiert die Ergebnisse.

---

## Voraussetzungen

| Anforderung | Mindestversion |
|---|---|
| PHP | 8.0 |
| MySQL / MariaDB | 5.7 / 10.3 |
| Webserver | Apache oder Nginx (IONOS empfohlen) |
| PHP-Funktion `mail()` | muss aktiviert sein (Standard bei IONOS) |

---

## Installationsschritte

### 1. Dateien hochladen

Folgende Dateien per FTP (z. B. FileZilla) in ein Verzeichnis auf dem Server hochladen – empfohlen: ein eigenes Unterverzeichnis, z. B. `helferplanung/`:

```
helferplanung/
├── helferplanung.html        ← Haupt-App (diese URL an Helfer weitergeben)
└── api/
    ├── index.php
    ├── common.php
    └── config.php            ← selbst erstellen, siehe Schritt 2
```

> **Wichtig:** `schema.sql` muss **nicht** auf den Server hochgeladen werden – sie wird nur für die Datenbankeinrichtung gebraucht (Schritt 3).

---

### 2. Konfigurationsdatei anlegen

Die Datei `api/config.sample.php` als `api/config.php` kopieren und mit den eigenen Daten befüllen:

```php
<?php
return [
  // MySQL-Zugangsdaten (im IONOS-Kundenbereich unter „Datenbanken" zu finden)
  'db_host' => 'localhost',
  'db_name' => 'DEIN_DATENBANKNAME',
  'db_user' => 'DEIN_DATENBANK_BENUTZER',
  'db_pass' => 'DEIN_DATENBANK_PASSWORT',

  // Verwalter-Passwort: EIN gemeinsames Passwort für das gesamte Orga-Team
  'admin_password' => 'EIN-SICHERES-VEREINS-PASSWORT',

  // Absender der automatischen Bestätigungs-E-Mails an Helfer
  'mail_from'      => 'helferplanung@feuerwehr-lorsbach.de',
  'mail_from_name' => 'Feuerwehr Lorsbach – Helferplanung',
];
```

> **Sicherheit:** `config.php` enthält Passwörter und darf nie öffentlich zugänglich sein. Sie liegt im `api/`-Ordner, der von außen **nicht** direkt aufrufbar sein sollte (kein direkter Browser-Zugriff nötig).

---

### 3. Datenbank einrichten

#### Option A – phpMyAdmin (empfohlen für IONOS)

1. IONOS-Kundenbereich → **Hosting** → **phpMyAdmin** öffnen
2. Eigene Datenbank anklicken
3. Reiter **„Importieren"** wählen
4. Datei `schema.sql` hochladen → **„OK"** klicken

#### Option B – Kommandozeile

```bash
mysql -h localhost -u DEIN_BENUTZER -p DEIN_DATENBANKNAME < schema.sql
```

Es werden zwei Tabellen angelegt:
- `helfer_events` – Planungen
- `helfer_responses` – Rückmeldungen der Helfer

---

### 4. Test

Die Seite im Browser aufrufen, z. B.:

```
https://www.feuerwehr-lorsbach.de/helferplanung/helferplanung.html
```

- Oben rechts **„Als Verwalter/in anmelden"** mit dem in Schritt 2 gesetzten Passwort
- Neue Testplanung anlegen → Helfer-Link kopieren → im privaten Fenster testen
- Nach einer Testeintragung prüfen, ob die Bestätigungs-E-Mail ankommt

---

## Dateibeschreibung

| Datei | Beschreibung |
|---|---|
| `helferplanung.html` | Komplette Benutzeroberfläche (eine einzige HTML-Datei, kein Build nötig) |
| `api/index.php` | REST-API: Planungen erstellen/bearbeiten, Rückmeldungen speichern, E-Mail-Versand |
| `api/common.php` | Datenbankverbindung, Hilfsfunktionen, E-Mail-Funktion |
| `api/config.sample.php` | Vorlage für `config.php` (mit Kommentaren) |
| `schema.sql` | Datenbankschema (einmalig ausführen) |

---

## Funktionsübersicht

### Verwalter (nach Login)
- Helferplanungen erstellen mit Titel, Beschreibung, Ort und beliebig vielen Schichten
- 9 vorgefertigte Schicht-Vorlagen (Aufbau, Ausschank, Grillstand, Kasse, Abbau …)
- **Helfer-Link** zum Teilen mit der Mannschaft generieren
- Rückmeldungen in Tabellen- oder Kartenansicht einsehen (Klarname, Telefon, E-Mail sichtbar)
- CSV-Export aller Rückmeldungen
- Planung schließen / wieder öffnen / löschen

### Helfer (ohne Login, über geteilten Link)
- Klarname, Anzeigename, Telefon und E-Mail eingeben
- Pro Schicht: **Ja / Vielleicht / Nein** auswählen
- Warnung bei zeitlich überschneidenden Schichten
- Automatische **Bestätigungs-E-Mail** mit Schichtübersicht und persönlichem Bearbeitungslink
- Rückmeldung jederzeit über den persönlichen Link ändern

### Datenschutz
- Klarname, Telefon und E-Mail sind **nur für das Orga-Team** sichtbar
- Andere Helfer sehen nur anonymisierte Füllstände (z. B. „3 Zusagen / 1 vielleicht")

---

## Migration (bestehende Installation)

Falls die Tabellen bereits aus einer früheren Version existieren, folgenden SQL-Block in phpMyAdmin unter **„SQL"** ausführen:

```sql
ALTER TABLE helfer_responses
  ADD COLUMN IF NOT EXISTS real_name VARCHAR(255) NULL AFTER name,
  ADD COLUMN IF NOT EXISTS phone VARCHAR(50) NULL AFTER real_name,
  ADD COLUMN IF NOT EXISTS email VARCHAR(255) NULL AFTER phone;

UPDATE helfer_responses SET real_name = name WHERE real_name IS NULL OR real_name = '';
```

---

## Häufige Probleme

| Problem | Lösung |
|---|---|
| Seite zeigt „Demo-Modus" | `api/config.php` fehlt oder Datenbankverbindung schlägt fehl – Zugangsdaten prüfen |
| Bestätigungs-E-Mail kommt nicht an | `mail_from` in `config.php` auf eine Adresse der eigenen Domain setzen; Spam-Ordner prüfen |
| „Planung nicht gefunden" nach Upload | Browser-Cache leeren (Strg+Shift+R) |
| phpMyAdmin Import schlägt fehl | Zeichensatz auf `utf8mb4` prüfen; `schema.sql` enthält `IF NOT EXISTS`, doppelter Import ist sicher |

---

## Support

Bei Fragen zur Installation steht der Entwickler gerne zur Verfügung.
