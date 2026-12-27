<?php

declare(strict_types=1);

namespace App\Twig;

use App\Enum\DiplomeValidationStatus;
use App\Enum\EquivalenceStatus;
use App\Enum\EquivalenceTransition;
use App\Enum\SituationProfessionnelle;
use App\Enum\UserRole;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\TwigFunction;

final class AppEnumExtension extends AbstractExtension implements GlobalsInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getGlobals(): array
    {
        return [
            'EQ_STATUS' => [
                'DRAFT' => EquivalenceStatus::Draft->value,
                'SUBMITTED' => EquivalenceStatus::Submitted->value,
                'IN_REVIEW' => EquivalenceStatus::InReview->value,
                'IN_COMMITTEE' => EquivalenceStatus::InCommittee->value,
                'APPROVED' => EquivalenceStatus::Approved->value,
                'REJECTED' => EquivalenceStatus::Rejected->value,
            ],
            'EQ_TRANSITION' => [
                'SUBMIT' => EquivalenceTransition::Submit->value,
                'START_REVIEW' => EquivalenceTransition::StartReview->value,
                'SEND_TO_COMMITTEE' => EquivalenceTransition::SendToCommittee->value,
                'APPROVE' => EquivalenceTransition::Approve->value,
                'REJECT' => EquivalenceTransition::Reject->value,
                'ASK_MODIFICATION' => EquivalenceTransition::AskModification->value,
            ],
            'DIPLOME_STATUS' => [
                'PENDING' => DiplomeValidationStatus::Pending->value,
                'APPROVED' => DiplomeValidationStatus::Approved->value,
                'REJECTED' => DiplomeValidationStatus::Rejected->value,
            ],
            'USER_ROLE' => [
                'CANDIDAT' => UserRole::Candidat->value,
                'ETABLISSEMENT' => UserRole::Etablissement->value,
                'AGENT' => UserRole::Agent->value,
                'COMMISSION' => UserRole::Commission->value,
                'ADMIN' => UserRole::Admin->value,
                'SUPER_ADMIN' => UserRole::SuperAdmin->value,
            ],
            'SITUATION_PRO' => [
                'FONCTIONNAIRE' => SituationProfessionnelle::Fonctionnaire->value,
            ],
        ];
    }

    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('equivalence_status_meta', $this->getEquivalenceStatusMeta(...)),
            new TwigFunction('equivalence_status_choices', $this->getEquivalenceStatusChoices(...)),
            new TwigFunction('diplome_status_meta', $this->getDiplomeStatusMeta(...)),
        ];
    }

    /**
     * @return array{color: string, icon: string, label: string}
     */
    public function getEquivalenceStatusMeta(string $status): array
    {
        $enum = EquivalenceStatus::tryFrom($status);
        if ($enum !== null) {
            return [
                'color' => $enum->badgeColor(),
                'icon' => $enum->icon(),
                'label' => $enum->label(),
            ];
        }

        return [
            'color' => 'secondary',
            'icon' => 'question-circle',
            'label' => ucfirst(str_replace('_', ' ', $status)),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getEquivalenceStatusChoices(): array
    {
        $choices = [];
        foreach (EquivalenceStatus::cases() as $case) {
            $choices[$case->value] = $case->label();
        }

        return $choices;
    }

    /**
     * @return array{color: string, icon: string, label: string}
     */
    public function getDiplomeStatusMeta(string $status): array
    {
        $enum = DiplomeValidationStatus::tryFrom($status);
        if ($enum !== null) {
            return [
                'color' => $enum->badgeColor(),
                'icon' => $enum->icon(),
                'label' => $enum->label(),
            ];
        }

        return [
            'color' => 'secondary',
            'icon' => 'bi-question-circle',
            'label' => $status,
        ];
    }
}
