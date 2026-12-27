<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Génère et valide une empreinte HMAC-SHA256 à usage unique liée au hachage actuel du mot de passe.
 * Dès que le mot de passe est modifié, tout lien de réinitialisation émis précédemment devient automatiquement caduc.
 */
final class PasswordResetTokenGenerator
{
    private const string HMAC_ALGO = 'sha256';
    private const string CONTEXT_PREFIX = 'cneat-pwd-reset-v1';

    public function __construct(
        #[Autowire('%kernel.secret%')]
        private readonly string $appSecret,
    ) {
    }

    public function computeFingerprint(User $user, int $expiresAt): string
    {
        $payload = implode('|', [
            self::CONTEXT_PREFIX,
            (string) ($user->getId() ?? 0),
            mb_strtolower((string) $user->getEmail(), 'UTF-8'),
            (string) $user->getPassword(),
            (string) $expiresAt,
        ]);

        return hash_hmac(self::HMAC_ALGO, $payload, $this->appSecret);
    }

    public function isValid(User $user, int $expiresAt, string $providedFingerprint, ?int $now = null): bool
    {
        $now ??= time();
        if ($providedFingerprint === '' || $expiresAt < $now) {
            return false;
        }

        $expected = $this->computeFingerprint($user, $expiresAt);

        return hash_equals($expected, $providedFingerprint);
    }
}
