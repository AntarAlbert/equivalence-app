<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Document;
use App\Security\Voter\EquivalenceVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/document')]
class DocumentController extends AbstractController
{
    public function __construct(
        private readonly string $uploadDirectory,
    ) {
    }

    #[Route('/download/{id}', name: 'document_download', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function download(Document $document): BinaryFileResponse
    {
        $equivalence = $document->getEquivalence();
        if ($equivalence === null) {
            throw $this->createNotFoundException('Dossier introuvable pour ce document.');
        }

        $this->denyAccessUnlessGranted(EquivalenceVoter::VIEW, $equivalence);

        $filePath = $this->resolveFilePath($document);
        if ($filePath === null) {
            throw $this->createNotFoundException('Le fichier n’existe pas.');
        }

        $safeDownloadName = preg_replace('/[\r\n"\\\\]/', '_', $document->getOriginalName() ?: $document->getFilename()) ?: 'document';

        $response = new BinaryFileResponse($filePath);
        if ($document->getMimeType()) {
            $response->headers->set('Content-Type', $document->getMimeType());
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
        $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_INLINE,
            $safeDownloadName
        );

        return $response;
    }

    private function resolveFilePath(Document $document): ?string
    {
        $filename = basename($document->getFilename());
        if ($filename === '') {
            return null;
        }

        $baseReal = realpath($this->uploadDirectory);
        $privateCandidate = rtrim($this->uploadDirectory, '/\\') . DIRECTORY_SEPARATOR . $filename;
        $candidateReal = is_file($privateCandidate) ? realpath($privateCandidate) : false;

        if (
            $baseReal !== false
            && $candidateReal !== false
            && str_starts_with($candidateReal, $baseReal . DIRECTORY_SEPARATOR)
            && is_readable($candidateReal)
        ) {
            return $candidateReal;
        }

        return null;
    }
}
