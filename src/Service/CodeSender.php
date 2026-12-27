<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Equivalence;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class CodeSender
{
    public const int DEFAULT_OTP_TTL_SECONDS = 900;
    public const int DEFAULT_OTP_CODE_LENGTH = 6;

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly EntityManagerInterface $em,
        private readonly string $adminEmail,
        private readonly LoggerInterface $logger,
        private readonly int $otpTtlSeconds = self::DEFAULT_OTP_TTL_SECONDS,
        private readonly int $otpCodeLength = self::DEFAULT_OTP_CODE_LENGTH,
    ) {
    }

    public function sendCode(Equivalence $equivalence): void
    {
        $to = $equivalence->getEmail();
        if (!$to) {
            $this->logger->error('Aucun email associé au dossier', ['dossier_id' => $equivalence->getId()]);
            throw new \RuntimeException('Aucun email associé au dossier.');
        }

        $this->logger->info('Envoi OTP déclenché', ['dossier_id' => $equivalence->getId()]);

        $length = max(4, min(10, $this->otpCodeLength));
        $maxVal = (10 ** $length) - 1;
        $code = str_pad((string) random_int(0, $maxVal), $length, '0', STR_PAD_LEFT);

        $equivalence->setConfirmationCode($code);
        $equivalence->setCodeRequestedAt(new \DateTimeImmutable());
        $this->em->flush();

        $escapedCode = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $validityMinutes = max(1, intdiv($this->otpTtlSeconds, 60));

        $email = (new Email())
            ->from($this->adminEmail)
            ->to($to)
            ->subject('Code de confirmation - Équivalence')
            ->html(sprintf(
                '<p>Votre code de confirmation est : <strong>%s</strong> (valable %d minutes).</p>',
                $escapedCode,
                $validityMinutes
            ));

        $this->mailer->send($email);
        $this->logger->info('Email OTP envoyé avec succès', ['dossier_id' => $equivalence->getId()]);
    }
}
