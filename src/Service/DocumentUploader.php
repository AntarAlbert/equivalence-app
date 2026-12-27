<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Document;
use App\Enum\AllowedMimeType;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

class DocumentUploader
{
    public const int DEFAULT_MAX_SIZE_BYTES = 10485760;

    private const string DANGEROUS_PDF_PATTERNS = '/\/(?:JavaScript|JS|Launch|RichMedia|SubmitForm|ImportData|GoToE|GoToR)\b/i';

    public function __construct(
        private readonly SluggerInterface $slugger,
        private readonly LoggerInterface $logger,
        private readonly string $uploadDirectory,
        private readonly int $maxSizeBytes = self::DEFAULT_MAX_SIZE_BYTES,
    ) {
    }

    public function upload(
        UploadedFile $file,
        Document $document,
        string $type
    ): void {
        if (!$file->isValid()) {
            throw new \RuntimeException(
                sprintf('Fichier invalide (code %d).', $file->getError())
            );
        }

        $mimeType = $file->getMimeType();
        if (!in_array($mimeType, AllowedMimeType::values(), true)) {
            throw new \RuntimeException('Type de fichier non autorisé (PDF, JPEG ou PNG uniquement).');
        }

        $fileSize = $file->getSize();
        if ($fileSize === false || $fileSize === null) {
            throw new \RuntimeException('Impossible de lire la taille du fichier.');
        }

        if ($fileSize > $this->maxSizeBytes) {
            $maxMo = max(1, intdiv($this->maxSizeBytes, 1024 * 1024));
            throw new \RuntimeException(sprintf('Le fichier dépasse %d Mo.', $maxMo));
        }

        if ($mimeType === AllowedMimeType::Pdf->value) {
            $this->assertSafePdfContent($file->getPathname());
        }

        if (!is_dir($this->uploadDirectory) && !mkdir($concurrentDir = $this->uploadDirectory, 0775, true) && !is_dir($concurrentDir)) {
            throw new \RuntimeException('Impossible de créer le dossier de destination.');
        }

        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeName = (string) $this->slugger->slug($originalName ?: 'document');
        $extension = $file->guessExtension() ?: 'pdf';

        $newFilename = sprintf(
            '%s-%s-%s.%s',
            mb_strtoupper($type, 'UTF-8'),
            $safeName,
            bin2hex(random_bytes(8)),
            $extension
        );

        try {
            $file->move($this->uploadDirectory, $newFilename);
        } catch (FileException $e) {
            $this->logger->error('Erreur upload document', [
                'type' => $type,
                'message' => $e->getMessage(),
            ]);

            throw new \RuntimeException('Erreur lors de l’enregistrement du fichier.');
        }

        $document->setFilename($newFilename);
        $document->setOriginalName($file->getClientOriginalName());
        $document->setPath($newFilename);
        $document->setMimeType($mimeType);
        $document->setSize((int) $fileSize);
        $document->setType($type);
    }

    public function assertSafePdfContent(string $filePath): void
    {
        $raw = @file_get_contents($filePath);
        if ($raw === false || !str_starts_with($raw, '%PDF-')) {
            throw new \RuntimeException('Structure de fichier PDF invalide.');
        }

        if (preg_match(self::DANGEROUS_PDF_PATTERNS, $raw) === 1) {
            throw new \RuntimeException('Le fichier PDF contient des scripts ou actions actives non autorisés.');
        }
    }

    public function deletePhysicalFile(Document $document): void
    {
        $filename = basename($document->getFilename());
        if ($filename === '') {
            return;
        }

        $privatePath = rtrim($this->uploadDirectory, '/\\') . DIRECTORY_SEPARATOR . $filename;
        if (is_file($privatePath)) {
            @unlink($privatePath);
        }
    }
}
