<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Equivalence;
use App\Entity\User;
use App\Enum\EquivalenceStatus;
use App\Enum\UserRole;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class EquivalenceVoter extends Voter
{
    public const VIEW = 'VIEW';
    public const EDIT = 'EDIT';
    public const DELETE = 'DELETE';

    public function __construct(
        private readonly Security $security,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::EDIT, self::DELETE], true)
            && $subject instanceof Equivalence;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        /** @var Equivalence $equivalence */
        $equivalence = $subject;

        // ADMIN (avec résolution de la hiérarchie des rôles, y compris ROLE_SUPER_ADMIN)
        if ($this->security->isGranted(UserRole::Admin->value)) {
            return true;
        }

        // COMMISSION et AGENT : consultation de tous les dossiers, instruction uniquement hors brouillon personnel du candidat
        if (
            $this->security->isGranted(UserRole::Commission->value)
            || $this->security->isGranted(UserRole::Agent->value)
        ) {
            return match ($attribute) {
                self::VIEW => true,
                self::EDIT => $equivalence->getStatus() !== EquivalenceStatus::Draft->value,
                default => false,
            };
        }

        // CANDIDAT propriétaire : modification et suppression autorisées uniquement à l'état brouillon (draft)
        if ($this->security->isGranted(UserRole::Candidat->value)) {
            $owner = $equivalence->getUser();
            $isOwner = $owner !== null && $owner->getId() !== null && $owner->getId() === $user->getId();
            if (!$isOwner) {
                return false;
            }

            return match ($attribute) {
                self::VIEW => true,
                self::EDIT, self::DELETE => $equivalence->getStatus() === EquivalenceStatus::Draft->value,
                default => false,
            };
        }

        return false;
    }
}
