<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\AllowedMimeType;
use App\Repository\ArreteRepository;
use App\Service\PadesPdfSealer;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/verifier-arrete')]
final class ArreteVerificationController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.verify_pdf_max_bytes%')]
        private readonly int $maxVerifyFileBytes = 15728640,
    ) {
    }

    #[Route('', name: 'public_arrete_verify_upload', methods: ['GET', 'POST'])]
    public function verifyPortal(
        Request $request,
        PadesPdfSealer $sealer,
        ArreteRepository $arreteRepository,
        LoggerInterface $logger,
        #[Autowire(service: 'limiter.arrete_verify_limiter')]
        RateLimiterFactory $arreteVerifyLimiter
    ): Response {
        $fileVerification = null;
        $matchedArrete = null;
        $statusCode = Response::HTTP_OK;

        if ($request->isMethod('POST')) {
            $limit = $arreteVerifyLimiter->create($request->getClientIp() ?? 'anonymous')->consume(1);
            if (!$limit->isAccepted()) {
                $this->addFlash('danger', 'Trop de demandes de vérification rapprochées. Veuillez patienter quelques minutes.');
                $statusCode = Response::HTTP_TOO_MANY_REQUESTS;
            } elseif (!$this->isCsrfTokenValid('verify_pdf_seal', (string) $request->request->get('_token'))) {
                $this->addFlash('danger', 'Jeton de sécurité CSRF invalide.');
                return $this->redirectToRoute('public_arrete_verify_upload');
            } else {
                $uploadedFile = $request->files->get('pdf_file');
                if (!$uploadedFile instanceof UploadedFile || !$uploadedFile->isValid()) {
                    $this->addFlash('warning', 'Veuillez sélectionner un fichier PDF valide à vérifier.');
                } elseif (($uploadedFile->getSize() ?? 0) > $this->maxVerifyFileBytes) {
                    $maxMo = max(1, intdiv($this->maxVerifyFileBytes, 1024 * 1024));
                    $this->addFlash('danger', sprintf('Le fichier dépasse la taille maximale autorisée (%d Mo).', $maxMo));
                } elseif ($uploadedFile->getMimeType() !== AllowedMimeType::Pdf->value) {
                    $this->addFlash('danger', 'Format non autorisé : seuls les fichiers PDF authentiques (application/pdf) sont acceptés.');
                } else {
                    $pdfBytes = file_get_contents($uploadedFile->getPathname());
                    if ($pdfBytes === false) {
                        $this->addFlash('danger', 'Impossible de lire le fichier téléversé.');
                    } else {
                        $fileVerification = $sealer->verifyPdf($pdfBytes);
                        $fileVerification['filename'] = $uploadedFile->getClientOriginalName();
                        $matchedArrete = $arreteRepository->findOneBy(['pdfSha256' => $fileVerification['sha256']]);

                        if (!$fileVerification['valid']) {
                            $logger->warning('Échec de vérification cryptographique PAdES sur le portail public', [
                                'ip' => $request->getClientIp(),
                                'sha256' => $fileVerification['sha256'],
                                'reason' => $fileVerification['error'],
                            ]);
                        }
                    }
                }
            }
        }

        $response = $this->render(
            'arrete_verification/verify.html.twig',
            [
                'mode' => 'portal',
                'arrete' => $matchedArrete,
                'fileVerification' => $fileVerification,
                'searchedToken' => null,
            ],
            new Response('', $statusCode)
        );

        return $this->applyNoLeakHeaders($response);
    }

    #[Route('/{token}', name: 'public_arrete_verify', methods: ['GET'], requirements: ['token' => '[a-f0-9]{32,64}'])]
    public function verifyByToken(
        string $token,
        Request $request,
        ArreteRepository $arreteRepository,
        LoggerInterface $logger,
        #[Autowire(service: 'limiter.arrete_verify_limiter')]
        RateLimiterFactory $arreteVerifyLimiter
    ): Response {
        $limit = $arreteVerifyLimiter->create($request->getClientIp() ?? 'anonymous')->consume(1);
        if (!$limit->isAccepted()) {
            $this->addFlash('danger', 'Trop de consultations rapprochées. Veuillez patienter quelques minutes.');
            $response = $this->render(
                'arrete_verification/verify.html.twig',
                [
                    'mode' => 'portal',
                    'arrete' => null,
                    'fileVerification' => null,
                    'searchedToken' => null,
                ],
                new Response('', Response::HTTP_TOO_MANY_REQUESTS)
            );

            return $this->applyNoLeakHeaders($response);
        }

        $arrete = $arreteRepository->findOneBy(['verificationToken' => $token]);
        if ($arrete === null) {
            $logger->warning('Tentative de vérification QR avec jeton inconnu', [
                'ip' => $request->getClientIp(),
                'token_prefix' => mb_substr($token, 0, 8, 'UTF-8') . '…',
            ]);
        }

        $response = $this->render(
            'arrete_verification/verify.html.twig',
            [
                'mode' => 'token',
                'arrete' => $arrete,
                'fileVerification' => null,
                'searchedToken' => null,
            ],
            new Response('', $arrete !== null ? Response::HTTP_OK : Response::HTTP_NOT_FOUND)
        );

        return $this->applyNoLeakHeaders($response);
    }

    private function applyNoLeakHeaders(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
