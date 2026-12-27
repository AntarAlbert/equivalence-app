<?php

declare(strict_types=1);

namespace App\Enum;

enum SituationProfessionnelle: string
{
    case Chomeur = 'chomeur';
    case Prive = 'prive';
    case Fonctionnaire = 'fonctionnaire';

    public function label(): string
    {
        return match ($this) {
            self::Chomeur => 'Chômeur',
            self::Prive => 'Dans le privé',
            self::Fonctionnaire => 'Fonctionnaire',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function choices(): array
    {
        $choices = [];
        foreach (self::cases() as $case) {
            $choices[$case->label()] = $case->value;
        }

        return $choices;
    }
}
