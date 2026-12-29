# Contao Alt Text Generator

Automatisches Erzeugen eines deutschen ALT-Textes beim Upload von Bildern in Contao 5.x – standardmäßig über **Mistral (EU)**, optional über OpenAI – inklusive Hinweis für die Redaktion, wenn ein Plakat oder Flyer mit viel Schrift hochgeladen wurde.

## Voraussetzungen

- PHP 8.2+
- PHP-Extensions: `fileinfo`, `mbstring` (empfohlen: `gd` zum Verkleinern und Entfernen von EXIF/GPS-Daten vor dem Versand)

## Installation

1. Paket installieren:

   ```bash
   composer require mstudio-dev/contao-alttextgenerator
   ```

2. API-Key in `.env.local` hinterlegen (Standard: Mistral EU):

   ```dotenv
   MISTRAL_API_KEY=dein_mistral_key
   ```

   *(Bei `provider: openai` stattdessen `OPENAI_API_KEY=...` setzen. Ist kein Schlüssel gesetzt, bleibt die Erweiterung still inaktiv.)*

3. Cache leeren:

   ```bash
   vendor/bin/contao-console cache:clear
   ```

## Konfiguration

Optional in `config/config.yaml` (alle Werte haben sinnvolle Standards):

```yaml
mstudio_contao_alt_text_generator:
  provider: mistral          # mistral (Standard, EU) oder openai
  model: null                # null = Anbieter-Standard mit Ausweichmodell
  replace_existing_alt: false
  warn_on_text_image: true   # Backend-Hinweis bei Plakaten/Flyern mit viel Text
```

### Standard-Modelle

- **Mistral (EU):** `mistral-medium-latest`, automatisches Ausweichmodell `ministral-14b-latest` bei HTTP 403/429
- **OpenAI:** `gpt-4.1-mini`

## Verhalten

- **Hook:** `postUpload` (Contao 5)
- **Datensparsamkeit:** Ist `ext-gd` verfügbar, wird nur eine auf max. 1024 px verkleinerte Kopie ohne EXIF-/GPS-Metadaten übertragen. SVGs werden übersprungen.
- **ALT-Text:** Sachlicher deutscher Satz (max. 125 Zeichen, ohne „Bild von…“), gespeichert unter Sprache `de`. Vorhandene Alt-Texte werden bei `replace_existing_alt: false` nicht überschrieben.
- **Text-im-Bild-Hinweis:** Erkennt die KI ein Bild mit viel aufgedrucktem Text (Plakat, Flyer, Einladung), erscheint im Backend ein freundlicher Hinweis („Keine Bilder mit Schrift“), ohne den Upload zu blockieren.

## Datenschutz

Bei produktivem Einsatz von Mistral (EU) den Anbieter in der Datenschutzerklärung nennen, den AV-Vertrag abschließen und im Mistral-Konto das Training mit API-Daten abwählen.
