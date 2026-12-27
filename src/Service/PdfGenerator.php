<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Arrete;
use App\Entity\Equivalence;
use App\Repository\ArreteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

final class PdfGenerator
{
    public function __construct(
        private readonly Environment $twig,
        private readonly ArreteGenerator $arreteGenerator,
        private readonly PadesPdfSealer $padesPdfSealer,
        private readonly QrCodeGenerator $qrCodeGenerator,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly EntityManagerInterface $entityManager,
        private readonly ArreteRepository $arreteRepository,
        private readonly string $tempDir,
        private readonly string $archiveDir,
        private readonly string $officialLogoPath,
    ) {
    }

    /**
     * Génère (ou sert depuis l'archive légale) le PDF/A-3b scellé PAdES-B-B d'un dossier d'équivalence approuvé.
     * Si l'entité Arrete officielle n'existe pas encore pour ce dossier géré par Doctrine, elle est créée et archivée
     * afin que son QR Code 256 bits et son empreinte SHA-256 figurent systématiquement au registre national.
     */
    public function generateArrete(Equivalence $equivalence): BinaryFileResponse
    {
        if ($equivalence->getArrete() !== null) {
            return $this->generateArreteFromArrete($equivalence->getArrete());
        }

        if ($equivalence->getId() !== null && $this->entityManager->contains($equivalence)) {
            $arrete = new Arrete();
            $arrete->setEquivalence($equivalence);
            $arrete->setDateArrete(new \DateTimeImmutable('today'));
            $arrete->setNumeroArrete($this->arreteRepository->getNextNumero((int) date('Y')));
            $arrete->setTitre(sprintf(
                'Arrêté portant équivalence du diplôme de %s %s',
                $equivalence->getNom(),
                $equivalence->getPrenom()
            ));
            $this->entityManager->persist($arrete);
            $this->entityManager->flush();

            return $this->generateArreteFromArrete($arrete);
        }

        $this->ensureDirectoryExists($this->tempDir);

        $verifyUrl = $this->urlGenerator->generate(
            'public_arrete_verify_upload',
            [],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $html = $this->twig->render('pdf/arrete.html.twig', [
            'equivalence' => $equivalence,
            'logoDataUri' => $this->resolveLogoDataUri(),
            'qrCodeDataUri' => $this->qrCodeGenerator->generate($verifyUrl),
            'verifyUrl' => $verifyUrl,
            'verificationRef' => $equivalence->getNumeroDossier(),
        ]);

        $title = sprintf('Arrêté n° %s – CNEAT', $equivalence->getNumeroDossier());
        $pdfABytes = $this->arreteGenerator->generatePdfBytes($html, $title);
        $sealed = $this->padesPdfSealer->sealPdf($pdfABytes, [
            'reason' => sprintf('Extrait d’équivalence CNEAT - Dossier %s', $equivalence->getNumeroDossier()),
        ]);

        $downloadFilename = $this->buildFilename($equivalence);
        $tempFile = $this->createUniqueTempFile();
        if (file_put_contents($tempFile, $sealed->pdfBytes) === false) {
            throw new \RuntimeException('Impossible d’écrire le fichier PDF/A scellé temporaire.');
        }

        $response = new BinaryFileResponse($tempFile);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('X-Document-SHA256', $sealed->sha256);
        $response->headers->set('X-Document-Conformance', $sealed->conformanceProfile);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $downloadFilename);
        $response->deleteFileAfterSend(true);

        return $response;
    }

    /**
     * Génère, scelle cryptographiquement (PAdES-B-B), archive de manière immuable (PDF/A-3b)
     * et sert l'arrêté officiel associé à une entité Arrete.
     */
    public function generateArreteFromArrete(Arrete $arrete, bool $forceRegenerate = false): BinaryFileResponse
    {
        $this->ensureDirectoryExists($this->archiveDir);

        $safeNum = preg_replace('/[^A-Za-z0-9\-_]/', '_', $arrete->getNumeroArrete() ?: 'document');
        $downloadFilename = sprintf('arrete_%s.pdf', $safeNum);

        // Si un original scellé existe déjà et que son empreinte SHA-256 est intacte, le servir tel quel
        if (!$forceRegenerate && $arrete->isSealed() && $arrete->getSignedPdfFilename() !== null) {
            $archivedPath = $this->archiveDir . '/' . basename($arrete->getSignedPdfFilename());
            if (is_file($archivedPath) && hash_file('sha256', $archivedPath) === $arrete->getPdfSha256()) {
                return $this->createPdfResponse($archivedPath, $downloadFilename, (string) $arrete->getPdfSha256(), false);
            }
        }

        if ($arrete->getVerificationToken() === null || $arrete->getVerificationToken() === '') {
            $arrete->setVerificationToken(bin2hex(random_bytes(32)));
        }

        $verifyUrl = $this->urlGenerator->generate(
            'public_arrete_verify',
            ['token' => $arrete->getVerificationToken()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $html = $this->twig->render('pdf/arrete_document.html.twig', [
            'arrete' => $arrete,
            'logoDataUri' => $this->resolveLogoDataUri(),
            'qrCodeDataUri' => $this->qrCodeGenerator->generate($verifyUrl),
            'verifyUrl' => $verifyUrl,
            'verificationToken' => $arrete->getVerificationToken(),
        ]);

        $title = sprintf('Arrêté n° %s', $arrete->getNumeroArrete());
        $pdfABytes = $this->arreteGenerator->generatePdfBytes($html, $title);
        $sealed = $this->padesPdfSealer->sealPdf($pdfABytes, [
            'reason' => sprintf('Arrêté officiel CNEAT n° %s (Loi n° 2014-025)', $arrete->getNumeroArrete()),
        ]);

        // Supprimer l'ancien fichier archivé si régénération après modification
        $this->deleteArchivedFile($arrete);

        $archiveFilename = sprintf(
            'arrete_%s_%s.pdf',
            $arrete->getId() ?? 'new',
            substr($sealed->sha256, 0, 16)
        );
        $archivePath = $this->archiveDir . '/' . $archiveFilename;

        if (file_put_contents($archivePath, $sealed->pdfBytes) === false) {
            throw new \RuntimeException('Impossible d’archiver l’arrêté PDF/A scellé.');
        }

        $arrete
            ->setSignedPdfFilename($archiveFilename)
            ->setPdfSha256($sealed->sha256)
            ->setSealedAt($sealed->sealedAt)
            ->setSignerSubject($sealed->signerSubject);

        if ($arrete->getId() !== null && $this->entityManager->contains($arrete)) {
            $this->entityManager->flush();
        }

        return $this->createPdfResponse($archivePath, $downloadFilename, $sealed->sha256, false);
    }

    public function deleteArchivedFile(Arrete $arrete): void
    {
        if ($arrete->getSignedPdfFilename() === null || $arrete->getSignedPdfFilename() === '') {
            return;
        }

        $oldPath = $this->archiveDir . '/' . basename($arrete->getSignedPdfFilename());
        if (is_file($oldPath)) {
            @unlink($oldPath);
        }
    }

    private function createPdfResponse(string $filePath, string $downloadFilename, string $sha256, bool $deleteAfterSend): BinaryFileResponse
    {
        $response = new BinaryFileResponse($filePath);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('X-Document-SHA256', $sha256);
        $response->headers->set('X-Document-Conformance', 'PDF/A-3b + PAdES-B-B (SHA-256)');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $downloadFilename);
        $response->deleteFileAfterSend($deleteAfterSend);

        return $response;
    }

    private function resolveLogoDataUri(): ?string
    {
        if ($this->officialLogoPath === '' || !is_file($this->officialLogoPath) || !is_readable($this->officialLogoPath)) {
            return null;
        }

        $contents = file_get_contents($this->officialLogoPath);
        if ($contents === false) {
            return null;
        }

        return 'data:image/png;base64,' . base64_encode($contents);
    }

    private function createUniqueTempFile(): string
    {
        $tempFile = tempnam($this->tempDir, 'arrete_');
        if ($tempFile === false) {
            throw new \RuntimeException(sprintf('Impossible de créer un fichier temporaire dans "%s".', $this->tempDir));
        }

        return $tempFile;
    }

    private function ensureDirectoryExists(string $dir): void
    {
        if (is_dir($dir)) {
            return;
        }

        if (!mkdir($concurrentDirectory = $dir, 0775, true) && !is_dir($concurrentDirectory)) {
            throw new \RuntimeException(sprintf('Impossible de créer le répertoire "%s".', $dir));
        }
    }

    private function buildFilename(Equivalence $equivalence): string
    {
        $numeroDossier = preg_replace('/[^A-Za-z0-9\-_]/', '_', $equivalence->getNumeroDossier() ?: 'document');
        return sprintf('arrete_%s.pdf', $numeroDossier);
    }
}
