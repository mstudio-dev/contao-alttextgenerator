<?php

declare(strict_types=1);

namespace Mstudio\ContaoAltTextGenerator\Service;

final readonly class AltTextResult
{
    public function __construct(
        public string $alt,
        public bool $isTextImage = false,
    ) {
    }
}
