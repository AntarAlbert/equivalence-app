<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\AllowedMimeType;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class FileUploader
{
    public function upload(UploadedFile $file, string $directory): string
    {
        if (!$file->isValid()) {
            throw new \RuntimeException('Fichier téléversé invalide.');
        }

        $mimeType = $file->getMimeType();
        if (!in_array($mimeType, AllowedMimeType::values(), true)) {
            throw new \RuntimeException('Type MIME non autorisé.');
        }

        $extension = $file->guessExtension() ?: 'bin';
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $file->move($directory, $filename);

        return $filename;
    }
}
