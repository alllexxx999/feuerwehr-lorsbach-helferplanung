# Feuerwehr Lorsbach – Helferplanung

Online-Tool zur Helfer- und Schichtenplanung für Veranstaltungen der **Freiwilligen Feuerwehr Lorsbach e.V.**

## Dateien

- **`helferplanung.html`** – Frontend (single-page, kein Build-Schritt)
- **`api/index.php`** – REST-API (PHP + MySQL)
- **`api/common.php`** – Datenbankverbindung & Hilfsfunktionen
- **`api/config.sample.php`** – Konfigurationsvorlage (als `config.php` kopieren und anpassen)
- **`schema.sql`** – Datenbankschema

## Setup

```bash
cp api/config.sample.php api/config.php
# config.php mit Datenbankzugangsdaten befüllen
mysql -u root -p feuerwehr < schema.sql
```

Dann `helferplanung.html` und `api/` auf den Webserver deployen.
