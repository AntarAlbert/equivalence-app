<?php

declare(strict_types=1);

namespace App\Enum;

enum SessionExpiryReason: string
{
    case Idle = 'idle';
    case MaxLifetime = 'max';

    public const string QUERY_FLAG = 'session';
    public const string QUERY_FLAG_VALUE = 'expired';
    public const string QUERY_REASON = 'reason';

    public function label(): string
    {
        return match ($this) {
            self::Idle => 'Votre session a expiré après une période d’inactivité.',
            self::MaxLifetime => 'Votre session a atteint sa durée maximale autorisée.',
        };
    }

    public function canBeExtended(): bool
    {
        return $this === self::Idle;
    }
}
