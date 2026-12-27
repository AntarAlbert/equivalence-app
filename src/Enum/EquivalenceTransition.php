<?php

declare(strict_types=1);

namespace App\Enum;

enum EquivalenceTransition: string
{
    case Submit = 'submit';
    case StartReview = 'start_review';
    case SendToCommittee = 'send_to_committee';
    case Approve = 'approve';
    case Reject = 'reject';
    case AskModification = 'ask_modification';

    public function requiresCandidateOtp(): bool
    {
        return $this === self::Submit;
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
    public static function notifiedValues(): array
    {
        return [
            self::Submit->value,
            self::StartReview->value,
            self::AskModification->value,
            self::Approve->value,
            self::Reject->value,
        ];
    }
}
