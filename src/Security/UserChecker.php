<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class UserChecker implements UserCheckerInterface
{
    private const array STAFF_ROLES = [
        'ROLE_SUPER_ADMIN',
        'ROLE_ADMIN',
        'ROLE_COMMISSION',
        'ROLE_AGENT',
        'ROLE_ETABLISSEMENT',
    ];

    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof User) {
            return;
        }

        if ($user->isVerified()) {
            return;
        }

        // Ne jamais bloquer les comptes institutionnels existants créés avant l'activation e-mail
        foreach (self::STAFF_ROLES as $staffRole) {
            if (in_array($staffRole, $user->getRoles(), true)) {
                return;
            }
        }

        throw new CustomUserMessageAccountStatusException(
            'Votre compte candidat n’est pas encore activé. Veuillez cliquer sur le lien de vérification envoyé par e-mail.'
        );
    }

    public function checkPostAuth(UserInterface $user): void
    {
    }
}
