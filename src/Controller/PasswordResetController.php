<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\ForgotPasswordRequestType;
use App\Form\ResetPasswordFormType;
use App\Repository\UserRepository;
use App\Service\PasswordResetTokenGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class PasswordResetController extends AbstractController
{
    public function __construct(
        #[Autowire('%admin_email%')]
        private readonly string $senderEmail,
        #[Autowire('%app.password_reset_ttl%')]
        private readonly int $resetTtlSeconds = 3600,
    ) {
    }

    #[Route('/forgot-password', name: 'app_forgot_password', methods: ['GET', 'POST'])]
    public function requestReset(
        Request $request,
        UserRepository $userRepository,
        PasswordResetTokenGenerator $tokenGenerator,
        UriSigner $uriSigner,
        MailerInterface $mailer,
        LoggerInterface $logger,
        #[Autowire(service: 'limiter.password_reset_limiter')]
        RateLimiterFactory $passwordResetLimiter
    ): Response {
        if ($this->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
            return $this->redirectToRoute('after_login');
        }

        $form = $this->createForm(ForgotPasswordRequestType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $limit = $passwordResetLimiter->create($request->getClientIp() ?? 'anonymous')->consume(1);
            if (!$limit->isAccepted()) {
                $this->addFlash('warning', 'Trop de demandes rapprochées. Veuillez patienter quelques minutes avant de réessayer.');
                return $this->redirectToRoute('app_forgot_password');
            }

            $emailInput = (string) $form->get('email')->getData();
            $user = $userRepository->findOneByNormalizedEmail($emailInput);
            if ($user instanceof User && $user->getId() !== null) {
                $this->sendPasswordResetEmail($user, $tokenGenerator, $uriSigner, $mailer, $logger);
            }

            // Réponse uniforme anti-énumération de comptes
            $this->addFlash(
                'info',
                'Si un compte est associé à cette adresse e-mail, un lien sécurisé de réinitialisation vient de vous être envoyé.'
            );

            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/forgot_password.html.twig', [
            'requestForm' => $form->createView(),
        ]);
    }

    #[Route('/reset-password', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function resetPassword(
        Request $request,
        UriSigner $uriSigner,
        UserRepository $userRepository,
        PasswordResetTokenGenerator $tokenGenerator,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger
    ): Response {
        if ($this->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
            return $this->redirectToRoute('after_login');
        }

        if (!$uriSigner->checkRequest($request)) {
            $this->addFlash('danger', 'Le lien de réinitialisation est invalide ou a été altéré.');
            return $this->redirectToRoute('app_forgot_password');
        }

        $uid = $request->query->getInt('uid', 0);
        $expires = $request->query->getInt('expires', 0);
        $fingerprint = (string) $request->query->get('fp', '');

        if ($expires < time()) {
            $this->addFlash('warning', 'Ce lien de réinitialisation a expiré. Veuillez formuler une nouvelle demande.');
            return $this->redirectToRoute('app_forgot_password');
        }

        $user = $uid > 0 ? $userRepository->find($uid) : null;
        if (!$user instanceof User || !$tokenGenerator->isValid($user, $expires, $fingerprint)) {
            $this->addFlash('danger', 'Ce lien de réinitialisation n’est plus valide (déjà utilisé ou remplacé).');
            return $this->redirectToRoute('app_forgot_password');
        }

        $form = $this->createForm(ResetPasswordFormType::class, null, [
            'action' => $request->getUri(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plainPassword = (string) $form->get('plainPassword')->getData();
            $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));
            if (!$user->isVerified()) {
                $user->setIsVerified(true);
                $user->setVerifiedAt(new \DateTimeImmutable());
            }

            $entityManager->flush();

            $logger->info('Mot de passe réinitialisé avec succès', [
                'user_id' => $user->getId(),
                'ip' => $request->getClientIp(),
            ]);

            $this->addFlash('success', 'Votre mot de passe a été mis à jour. Vous pouvez maintenant vous connecter.');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/reset_password.html.twig', [
            'resetForm' => $form->createView(),
        ]);
    }

    private function sendPasswordResetEmail(
        User $user,
        PasswordResetTokenGenerator $tokenGenerator,
        UriSigner $uriSigner,
        MailerInterface $mailer,
        LoggerInterface $logger
    ): void {
        $to = $user->getEmail();
        if ($to === null || $to === '') {
            return;
        }

        $expiresAt = time() + $this->resetTtlSeconds;
        $fingerprint = $tokenGenerator->computeFingerprint($user, $expiresAt);

        $unsignedUrl = $this->generateUrl(
            'app_reset_password',
            [
                'uid' => $user->getId(),
                'expires' => $expiresAt,
                'fp' => $fingerprint,
            ],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $signedUrl = $uriSigner->sign($unsignedUrl);
        $escapedUrl = htmlspecialchars($signedUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escapedName = htmlspecialchars((string) ($user->getFullName() ?: $to), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $validityMinutes = max(1, intdiv($this->resetTtlSeconds, 60));

        $emailMessage = (new Email())
            ->from($this->senderEmail)
            ->to($to)
            ->subject('Réinitialisation de votre mot de passe — Équivalence CNEAT')
            ->html(sprintf(
                '<p>Bonjour <strong>%s</strong>,</p>'
                . '<p>Une demande de réinitialisation de mot de passe a été effectuée pour votre compte Equivalence SI (CNEAT).</p>'
                . '<p>Pour définir un nouveau mot de passe (lien à usage unique valable %d minutes), cliquez sur le lien suivant :</p>'
                . '<p><a href="%s">%s</a></p>'
                . '<p>Si vous n’êtes pas à l’origine de cette demande, ignorez simplement ce message : votre mot de passe actuel reste inchangé.</p>',
                $escapedName,
                $validityMinutes,
                $escapedUrl,
                $escapedUrl
            ));

        try {
            $mailer->send($emailMessage);
            $logger->info('E-mail de réinitialisation envoyé', ['user_id' => $user->getId()]);
        } catch (\Throwable $e) {
            $logger->error('Échec d’envoi de l’e-mail de réinitialisation', [
                'user_id' => $user->getId(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
