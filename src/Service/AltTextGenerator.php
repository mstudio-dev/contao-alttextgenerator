<?php

declare(strict_types=1);

namespace Mstudio\ContaoAltTextGenerator\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

class AltTextGenerator
{
    private const PROVIDERS = [
        'mistral' => [
            'url' => 'https://api.mistral.ai/v1/chat/completions',
            'models' => ['mistral-medium-latest', 'ministral-14b-latest'],
        ],
        'openai' => [
            'url' => 'https://api.openai.com/v1/chat/completions',
            'models' => ['gpt-4.1-mini'],
        ],
    ];

    private const PROMPT = <<<'TXT'
Schreibe einen Alternativtext auf Deutsch für dieses Bild auf einer Website.

Regeln:
- Ein sachlicher Satz, höchstens 125 Zeichen, ohne Einleitung wie „Bild von“ oder „Foto zeigt“.
- Beschreibe nur, was eindeutig im Bild zu sehen ist (Personen, Tätigkeit, Ort, wichtige Gegenstände). Bist du unsicher, formuliere allgemeiner statt zu raten.
- Nenne keine Namen und rate nicht, wer jemand ist. Keine Angaben zu Herkunft, Religion, Gesundheit oder Aussehen von Personen.
- Ist das Bild vor allem Text (Plakat, Flyer, Einladung, Urkunde), gib die Kernaussage des Textes wieder.
- Antworte ausschließlich mit JSON: {"alt": "…", "textbild": true|false}
- „textbild“ ist true nur, wenn das Bild Informationen als längeren Text vermittelt, den Besucher lesen sollen: Sätze, Aufzählungen, Termine oder Tabellen mit mehr als etwa zehn Wörtern (Flyer, Plakat, Einladung, Aushang, Programm, Screenshot, beschriftete Grafik).
  false bei Logos, Wappen, Emblemen, Schildern mit wenigen Wörtern sowie bei Fotos, auf denen Text nur nebenbei zu sehen ist.
TXT;

    private const MAX_IMAGE_EDGE = 1024;
    private const MAX_ALT_LENGTH = 125;

    private string $projectDir;

    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly string $provider,
        private readonly ?string $mistralApiKey,
        private readonly ?string $openaiApiKey,
        private readonly ?string $model,
        string $projectDir,
    ) {
        $this->projectDir = rtrim($projectDir, '/');
    }

    /**
     * Abwärtskompatible Methode: liefert nur den bereinigten Alt-Text.
     */
    public function generate(string $path): string
    {
        return $this->analyze($path)?->alt ?? '';
    }

    /**
     * Erzeugt Alt-Text und erkennt optional Bilder mit viel aufgedrucktem Text (Plakate, Flyer).
     */
    public function analyze(string $path): ?AltTextResult
    {
        $providerConfig = self::PROVIDERS[$this->provider] ?? null;
        $apiKey = trim((string) ($this->provider === 'openai' ? $this->openaiApiKey : $this->mistralApiKey));

        if (null === $providerConfig || '' === $apiKey) {
            return null;
        }

        $absolutePath = $this->projectDir . '/' . ltrim($path, '/');

        if (!is_file($absolutePath)) {
            return null;
        }

        $dataUrl = $this->buildDataUrl($absolutePath);

        if (null === $dataUrl) {
            return null;
        }

        $models = null !== $this->model && '' !== trim($this->model)
            ? [trim($this->model)]
            : $providerConfig['models'];

        $imagePart = 'openai' === $this->provider
            ? ['type' => 'image_url', 'image_url' => ['url' => $dataUrl, 'detail' => 'low']]
            : ['type' => 'image_url', 'image_url' => $dataUrl];

        $lastModel = end($models);

        foreach ($models as $model) {
            try {
                $response = $this->client->request(
                    'POST',
                    $providerConfig['url'],
                    [
                        'timeout' => 45,
                        'headers' => [
                            'Authorization' => 'Bearer ' . $apiKey,
                        ],
                        'json' => [
                            'model' => $model,
                            'temperature' => 0.2,
                            'max_tokens' => 200,
                            'response_format' => ['type' => 'json_object'],
                            'messages' => [[
                                'role' => 'user',
                                'content' => [
                                    [
                                        'type' => 'text',
                                        'text' => self::PROMPT,
                                    ],
                                    $imagePart,
                                ],
                            ]],
                        ],
                    ]
                );

                $statusCode = $response->getStatusCode();

                // Modell im Tarif gesperrt (403) oder ausgelastet (429) → nächstes Ausweichmodell nutzen
                if (in_array($statusCode, [403, 429], true) && $model !== $lastModel) {
                    continue;
                }

                if (200 !== $statusCode) {
                    return null;
                }

                $data = $response->toArray(false);
                $rawContent = $this->extractMessageContent($data['choices'][0]['message']['content'] ?? '');

                if ('' === $rawContent) {
                    return null;
                }

                return $this->parseResponse($rawContent);
            } catch (Throwable) {
                if ($model !== $lastModel) {
                    continue;
                }

                return null;
            }
        }

        return null;
    }

    /**
     * Verkleinert Bilder nach Möglichkeit per GD auf max. 1024 px (entfernt EXIF/GPS-Metadaten
     * und spart Tokens). Ohne GD oder bei nicht unterstütztem Format wird das Original verwendet.
     */
    private function buildDataUrl(string $absolutePath): ?string
    {
        $mimeType = mime_content_type($absolutePath);

        if (!is_string($mimeType) || !str_starts_with($mimeType, 'image/')) {
            return null;
        }

        // SVGs sind Vektordaten — nicht als Vision-Bild an die KI schicken
        if ('image/svg+xml' === $mimeType) {
            return null;
        }

        if (function_exists('imagecreatefromstring') && function_exists('imagescale')) {
            $raw = file_get_contents($absolutePath);
            if (false !== $raw) {
                $src = @imagecreatefromstring($raw);
                if (false !== $src) {
                    $width = imagesx($src);
                    $height = imagesy($src);
                    $target = $src;

                    if ($width > self::MAX_IMAGE_EDGE || $height > self::MAX_IMAGE_EDGE) {
                        if ($width >= $height) {
                            $scaled = imagescale($src, self::MAX_IMAGE_EDGE);
                        } else {
                            $newWidth = max(1, (int) round($width * (self::MAX_IMAGE_EDGE / $height)));
                            $scaled = imagescale($src, $newWidth, self::MAX_IMAGE_EDGE);
                        }
                        if (false !== $scaled) {
                            $target = $scaled;
                        }
                    }

                    ob_start();
                    $outMime = 'image/jpeg';
                    $encoded = false;
                    if (function_exists('imagewebp')) {
                        $encoded = @imagewebp($target, null, 72);
                        $outMime = 'image/webp';
                    }
                    if (!$encoded && function_exists('imagejpeg')) {
                        ob_clean();
                        $encoded = @imagejpeg($target, null, 78);
                        $outMime = 'image/jpeg';
                    }
                    $bytes = ob_get_clean();

                    if ($target !== $src) {
                        imagedestroy($target);
                    }
                    imagedestroy($src);

                    if ($encoded && is_string($bytes) && '' !== $bytes) {
                        return sprintf('data:%s;base64,%s', $outMime, base64_encode($bytes));
                    }
                }
            }
        }

        $imageData = file_get_contents($absolutePath);

        if (false === $imageData) {
            return null;
        }

        return sprintf('data:%s;base64,%s', $mimeType, base64_encode($imageData));
    }

    private function extractMessageContent(mixed $content): string
    {
        if (is_string($content)) {
            return trim($content);
        }

        if (is_array($content)) {
            $parts = [];
            foreach ($content as $part) {
                if (isset($part['text']) && is_string($part['text'])) {
                    $parts[] = $part['text'];
                }
            }

            return trim(implode(' ', $parts));
        }

        return '';
    }

    private function parseResponse(string $rawContent): ?AltTextResult
    {
        $decoded = json_decode($rawContent, true);
        $isTextImage = false;

        if (is_array($decoded) && isset($decoded['alt']) && is_string($decoded['alt'])) {
            $alt = $decoded['alt'];
            $isTextImage = ($decoded['textbild'] ?? false) === true;
        } else {
            // Fallback, falls ein Modell kein gültiges JSON liefert
            $alt = $rawContent;
        }

        $alt = $this->cleanAltText($alt);

        if ('' === $alt) {
            return null;
        }

        return new AltTextResult($alt, $isTextImage);
    }

    private function cleanAltText(string $text): string
    {
        $text = trim($text);

        if (preg_match('/^["„“»'](.*)["“”«']$/su', $text, $m) && 0 === preg_match('/["„“”»«]/u', $m[1])) {
            $text = trim($m[1]);
        }

        $text = (string) preg_replace('/^(Alternativtext|Alt-Text|Beschreibung)\s*:\s*/iu', '', $text);
        $text = (string) preg_replace('/^(Ein |Das )?(Bild|Foto) (von|zeigt|mit) /iu', '', $text);
        $text = trim($text);

        if ('' === $text) {
            return '';
        }

        $first = mb_strtoupper(mb_substr($text, 0, 1));
        $text = $first . mb_substr($text, 1);

        return mb_substr($text, 0, self::MAX_ALT_LENGTH);
    }
}
