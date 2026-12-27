<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Diplome;
use App\Entity\User;
use App\Enum\DiplomeValidationStatus;
use App\Enum\UserRole;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class DiplomeVoter extends Voter
{
    public const VIEW = 'VIEW';
    public const EDIT = 'EDIT';
    public const APPROVE = 'APPROVE';

    public function __construct(
        private readonly Security $security,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::EDIT, self::APPROVE], true)
            && $subject instanceof Diplome;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        /** @var Diplome $diplome */
        $diplome = $subject;

        if ($this->security->isGranted(UserRole::Admin->value) || $this->security->isGranted(UserRole::Commission->value)) {
            return in_array($attribute, [self::VIEW, self::EDIT, self::APPROVE], true);
        }

        if ($this->security->isGranted(UserRole::Etablissement->value)) {
            $proposedBy = $diplome->getProposedBy();
            $etabSource = $diplome->getEtablissementSource();
            $userEtab = $user->getEtablissement();

            $isOwner = ($proposedBy !== null && $proposedBy->getId() === $user->getId())
                || ($etabSource !== null && $userEtab !== null && $etabSource->getId() === $userEtab->getId());

            if (!$isOwner) {
                return false;
            }

            return match ($attribute) {
                self::VIEW => true,
                self::EDIT => $diplome->getValidationStatus() === DiplomeValidationStatus::Pending->value,
                self::APPROVE => false,
                default => false,
            };
        }

        if ($this->security->isGranted(UserRole::Agent->value)) {
            return $attribute === self::VIEW && $diplome->getValidationStatus() === DiplomeValidationStatus::Approved->value;
        }

        return false;
    }
}
