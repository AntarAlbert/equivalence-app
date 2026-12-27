<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\UserRole;
use App\Form\RegistrationFormType;
use App\Repository\UserRepository;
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

final class RegistrationController extends AbstractController
{
    public function __construct(
        #[Autowire('%admin_email%')]
        private readonly string $senderEmail,
        #[Autowire('%app.email_verification_ttl%')]
        private readonly int $verificationTtlSeconds = 86400,
    ) {
    }

    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em,
        UriSigner $uriSigner,
        MailerInterface $mailer,
        LoggerInterface $logger,
        #[Autowire(service: 'limiter.registration_limiter')]
        RateLimiterFactory $registrationLimiter
    ): Response {
        if ($this->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
            return $this->redirectToRoute('after_login');
        }

        if ($request->isMethod('POST')) {
            $limit = $registrationLimiter->create($request->getClientIp() ?? 'anonymous')->consume(1);
            if (!$limit->isAccepted()) {
                $this->addFlash('danger', 'Trop de tentatives d’inscription depuis votre adresse. Veuillez réessayer ultérieurement.');
                return $this->redirectToRoute('app_register', [], Response::HTTP_SEE_OTHER);
            }
        }

        $user = new User();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $nom = mb_strtoupper(trim((string) $user->getNom()), 'UTF-8');
            $prenom = trim((string) $user->getPrenom());

            $user->setNom($nom);
            $user->setPrenom($prenom);
            $user->setFullName(trim($nom . ' ' . $prenom));
            $user->setRoles([UserRole::Candidat->value]);
            $user->setIsVerified(false);

            $plainPassword = (string) $form->get('plainPassword')->getData();
            $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));

            $em->persist($user);
            $em->flush();

            $this->sendVerificationEmail($user, $uriSigner, $mailer, $logger);

            $this->addFlash(
                'success',
                'Votre compte a été créé. Un lien d’activation valable 24 heures vient d’être envoyé à votre adresse e-mail.'
            );

            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/register.html.twig', [
            'registrationForm' => $form->createView(),
        ]);
    }

    #[Route('/register/verify', name: 'app_verify_email', methods: ['GET'])]
    public function verifyUserEmail(
        Request $request,
        UriSigner $uriSigner,
        UserRepository $userRepository,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        if (!$uriSigner->checkRequest($request)) {
            $this->addFlash('danger', 'Le lien de vérification est invalide ou a été altéré.');
            return $this->redirectToRoute('app_login');
        }

        $expires = $request->query->getInt('expires', 0);
        if ($expires < time()) {
            $this->addFlash('warning', 'Ce lien d’activation a expiré. Demandez un nouveau lien ci-dessous.');
            return $this->redirectToRoute('app_login');
        }

        $uid = $request->query->getInt('uid', 0);
        $emailHash = (string) $request->query->get('hash', '');
        $user = $uid > 0 ? $userRepository->find($uid) : null;

        if ($user === null || !hash_equals(hash('sha256', (string) $user->getEmail()), $emailHash)) {
            $this->addFlash('danger', 'Utilisateur introuvable ou lien de confirmation obsolète.');
            return $this->redirectToRoute('app_login');
        }

        if (!$user->isVerified()) {
            $user->setIsVerified(true);
            $user->setVerifiedAt(new \DateTimeImmutable());
            $em->flush();

            $logger->info('Compte candidat vérifié par e-mail', ['user_id' => $user->getId()]);
        }

        $this->addFlash('success', 'Votre adresse e-mail est confirmée. Vous pouvez maintenant vous connecter.');

        return $this->redirectToRoute('app_login');
    }

    #[Route('/register/resend', name: 'app_verify_resend', methods: ['POST'])]
    public function resendVerification(
        Request $request,
        UserRepository $userRepository,
        UriSigner $uriSigner,
        MailerInterface $mailer,
        LoggerInterface $logger,
        #[Autowire(service: 'limiter.verification_resend_limiter')]
        RateLimiterFactory $verificationResendLimiter
    ): Response {
        if (!$this->isCsrfTokenValid('resend_verification', (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_login');
        }

        $limit = $verificationResendLimiter->create($request->getClientIp() ?? 'anonymous')->consume(1);
        if (!$limit->isAccepted()) {
            $this->addFlash('warning', 'Veuillez patienter quelques minutes avant de demander un nouveau lien d’activation.');
            return $this->redirectToRoute('app_login');
        }

        $email = mb_strtolower(trim((string) $request->request->get('email', '')), 'UTF-8');
        if ($email !== '') {
            $user = $userRepository->findOneBy(['email' => $email]);
            if ($user instanceof User && !$user->isVerified()) {
                $this->sendVerificationEmail($user, $uriSigner, $mailer, $logger);
            }
        }

        // Message neutre anti-énumération de comptes
        $this->addFlash(
            'info',
            'Si un compte en attente d’activation correspond à cette adresse, un nouveau lien de confirmation vient d’être envoyé.'
        );

        return $this->redirectToRoute('app_login');
    }

    private function sendVerificationEmail(
        User $user,
        UriSigner $uriSigner,
        MailerInterface $mailer,
        LoggerInterface $logger
    ): void {
        $to = $user->getEmail();
        if ($to === null || $to === '') {
            return;
        }

        $unsignedUrl = $this->generateUrl(
            'app_verify_email',
            [
                'uid' => $user->getId(),
                'hash' => hash('sha256', $to),
                'expires' => time() + $this->verificationTtlSeconds,
            ],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $signedUrl = $uriSigner->sign($unsignedUrl);
        $escapedUrl = htmlspecialchars($signedUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escapedName = htmlspecialchars((string) ($user->getFullName() ?: $to), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $emailMessage = (new Email())
            ->from($this->senderEmail)
            ->to($to)
            ->subject('Activation de votre compte candidat — Équivalence CNEAT')
            ->html(sprintf(
                '<p>Bonjour <strong>%s</strong>,</p>'
                . '<p>Merci pour votre inscription sur la plateforme nationale de gestion des équivalences administratives (CNEAT).</p>'
                . '<p>Pour activer votre compte (lien valable 24 heures), cliquez sur le lien suivant :</p>'
                . '<p><a href="%s">%s</a></p>',
                $escapedName,
                $escapedUrl,
                $escapedUrl
            ));

        try {
            $mailer->send($emailMessage);
            $logger->info('E-mail de vérification envoyé', ['user_id' => $user->getId()]);
        } catch (\Throwable $e) {
            $logger->error('Échec d’envoi de l’e-mail d’activation', [
                'user_id' => $user->getId(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
