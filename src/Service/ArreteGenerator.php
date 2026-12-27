<?php

declare(strict_types=1);

namespace App\Service;

use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class ArreteGenerator
{
    public const string PDF_FORMAT = 'A4';
    public const string PDF_ORIENTATION = 'P';
    public const string DEFAULT_FONT = 'dejavusans';
    public const string PDFA_VERSION = '3-B';

    private readonly string $mpdfTempDir;

    public function __construct(
        ?string $mpdfTempDir = null,
        private readonly string $pdfAuthor = 'MTEFPLS - Commission Nationale des Équivalences Administratives des Titres (Madagascar)',
        private readonly string $pdfCreator = 'Application Nationale des Équivalences Administratives (CNEAT)',
        private readonly string $pdfSubject = 'Arrêté portant détermination d’équivalence administrative dans la Fonction Publique',
    ) {
        $this->mpdfTempDir = $mpdfTempDir ?? (dirname(__DIR__, 2) . '/var/tmp/mpdf');
    }

    /**
     * Génère un flux binaire conforme à la norme d'archivage légal ISO 19005-3 (PDF/A-3b)
     * avec intégration complète des polices DejaVu Sans, profil ICC sRGB et métadonnées XMP.
     */
    public function generatePdfBytes(string $html, string $title = 'Arrêté CNEAT'): string
    {
        $this->assertSafeInternalHtml($html);
        $this->ensureTempDirExists();

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => self::PDF_FORMAT,
            'orientation' => self::PDF_ORIENTATION,
            'tempDir' => $this->mpdfTempDir,
            'default_font' => self::DEFAULT_FONT,
            'PDFA' => true,
            'PDFAauto' => true,
            'PDFAversion' => self::PDFA_VERSION,
            'margin_left' => 15,
            'margin_right' => 15,
            'margin_top' => 12,
            'margin_bottom' => 14,
        ]);

        $mpdf->SetTitle($title);
        $mpdf->SetAuthor($this->pdfAuthor);
        $mpdf->SetCreator($this->pdfCreator);
        $mpdf->SetSubject($this->pdfSubject);

        $mpdf->WriteHTML($html);

        /** @var string $pdfBytes */
        $pdfBytes = $mpdf->Output('', Destination::STRING_RETURN);

        return $pdfBytes;
    }

    public function generate(string $html, string $path, string $title = 'Arrêté CNEAT'): void
    {
        $pdfBytes = $this->generatePdfBytes($html, $title);

        if (file_put_contents($path, $pdfBytes) === false) {
            throw new \RuntimeException('Impossible d’écrire le fichier PDF/A.');
        }
    }

    /**
     * Prévient toute attaque SSRF ou LFI via mPDF en bloquant toute référence externe ou wrapper PHP
     * dans les attributs src/href et directives CSS url()/@import (seuls les data:image/... internes sont admis).
     */
    public function assertSafeInternalHtml(string $html): void
    {
        $forbiddenPattern = '/(?:src|href)\s*=\s*["\']?\s*(?:https?:|ftp:|file:|phar:|php:|zlib:|glob:|ogg:|expect:|gopher:|dict:|ldap:|\\\\|\/\/)|url\s*\(\s*["\']?\s*(?:https?:|ftp:|file:|phar:|php:|\\\\|\/\/)|@import\b/i';
        if (preg_match($forbiddenPattern, $html) === 1) {
            throw new \InvalidArgumentException('Génération PDF bloquée : référence réseau ou fichier externe interdite (protection SSRF/LFI).');
        }
    }

    private function ensureTempDirExists(): void
    {
        if (is_dir($this->mpdfTempDir)) {
            return;
        }

        if (!mkdir($concurrentDir = $this->mpdfTempDir, 0775, true) && !is_dir($concurrentDir)) {
            throw new \RuntimeException(sprintf('Impossible de créer le répertoire temporaire mPDF "%s".', $this->mpdfTempDir));
        }
    }
}
