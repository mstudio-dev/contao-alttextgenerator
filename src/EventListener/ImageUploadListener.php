<?php

declare(strict_types=1);

namespace Mstudio\ContaoAltTextGenerator\EventListener;

use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use Contao\FilesModel;
use Contao\Message;
use Contao\StringUtil;
use Contao\Validator;
use Mstudio\ContaoAltTextGenerator\Service\AltTextGenerator;

#[AsHook('postUpload')]
class ImageUploadListener
{
    private const TEXTBILD_HINWEIS = 'Hinweis zu „%s“: Das Bild enthält viel aufgedruckten Text (z. B. Plakat, Flyer oder Einladung). '
        . 'Vorleseprogramme und Suchmaschinen können Schrift im Bild nicht lesen, und auf dem Handy ist sie oft zu klein. '
        . 'Bitte alle wichtigen Angaben (Datum, Uhrzeit, Ort, Programm) als normalen Text in den Beitrag schreiben und ein Foto ohne Schrift verwenden.';

    public function __construct(
        private readonly AltTextGenerator $generator,
        private readonly bool $replaceExistingAlt,
        private readonly bool $warnOnTextImage = true,
    ) {
    }

    public function __invoke(array $files): void
    {
        foreach ($files as $path) {
            if (!is_string($path) || '' === trim($path)) {
                continue;
            }

            $this->processFile($path);
        }
    }

    private function processFile(string $path): void
    {
        $file = FilesModel::findByPath($path);

        if (!$file) {
            return;
        }

        if (!Validator::isImage($path)) {
            return;
        }

        $meta = StringUtil::deserialize($file->meta, true);
        $meta = is_array($meta) ? $meta : [];

        $existingAlt = $meta['de']['alt'] ?? '';
        $hasExistingAlt = is_string($existingAlt) && '' !== trim($existingAlt);

        if (!$this->replaceExistingAlt && $hasExistingAlt) {
            return;
        }

        $result = $this->generator->analyze($path);

        if (null === $result || '' === trim($result->alt)) {
            return;
        }

        $meta['de']['alt'] = $result->alt;
        $file->meta = StringUtil::serialize($meta);
        $file->save();

        if ($this->warnOnTextImage && $result->isTextImage) {
            Message::addInfo(sprintf(self::TEXTBILD_HINWEIS, basename($path)));
        }
    }
}
