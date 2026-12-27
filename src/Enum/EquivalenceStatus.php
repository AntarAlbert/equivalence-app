<?php

declare(strict_types=1);

namespace App\Enum;

enum EquivalenceStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case InReview = 'in_review';
    case InCommittee = 'in_committee';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Submitted => 'Soumis',
            self::InReview => 'En analyse',
            self::InCommittee => 'En commission',
            self::Approved => 'Approuvé',
            self::Rejected => 'Rejeté',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Draft => 'secondary',
            self::Submitted => 'primary',
            self::InReview => 'warning',
            self::InCommittee => 'info',
            self::Approved => 'success',
            self::Rejected => 'danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Draft => 'pencil-square',
            self::Submitted => 'send-check',
            self::InReview => 'search',
            self::InCommittee => 'people',
            self::Approved => 'check-circle',
            self::Rejected => 'x-circle',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }

    /**
     * @return list<string>
     */
    public static function decidedValues(): array
    {
        return [self::Approved->value, self::Rejected->value];
    }

    /**
     * @return list<string>
     */
    public static function editableByStaffValues(): array
    {
        return [self::Draft->value, self::Submitted->value];
    }

    /**
     * @return list<string>
     */
    public static function activeInstructionValues(): array
    {
        return [self::Submitted->value, self::InReview->value, self::InCommittee->value];
    }
}
