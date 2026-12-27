<?php

declare(strict_types=1);

namespace App\Enum;

enum EquivalenceDecision: string
{
    case Accepted = 'ACCEPTE';
    case Rejected = 'REJETE';

    public const string DEFAULT_CLASSEMENT = 'ÉQUIVALENT';
}
