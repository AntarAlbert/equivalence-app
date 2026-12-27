<?php

declare(strict_types=1);

namespace App\Service;

final readonly class SealedPdfResult
{
    public function __construct(
        public string $pdfBytes,
        public string $sha256,
        public \DateTimeImmutable $sealedAt,
        public string $signerSubject,
        public string $certificateFingerprint,
        public string $conformanceProfile = 'PDF/A-3b + PAdES-B-B (SHA-256)',
    ) {
    }
}
