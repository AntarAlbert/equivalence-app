<?php

declare(strict_types=1);

namespace App\Enum;

enum MentionDiplome: string
{
    case Passable = 'Passable';
    case AssezBien = 'Assez Bien';
    case Bien = 'Bien';
    case TresBien = 'Très Bien';
    case Honorable = 'Honorable';
    case TresHonorable = 'Très Honorable';

    /**
     * @return array<string, string>
     */
    public static function choices(): array
    {
        $choices = [];
        foreach (self::cases() as $case) {
            $choices[$case->value] = $case->value;
        }

        return $choices;
    }

    public static function normalize(?string $raw): ?string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return null;
        }

        $lower = mb_strtolower($trimmed, 'UTF-8');
        foreach (self::cases() as $case) {
            if (mb_strtolower($case->value, 'UTF-8') === $lower) {
                return $case->value;
            }
        }

        // Tolérance sans accents courants depuis les exports CSV
        return match ($lower) {
            'tres bien', 'tb' => self::TresBien->value,
            'assez bien', 'ab' => self::AssezBien->value,
            'tres honorable', 'th' => self::TresHonorable->value,
            'b' => self::Bien->value,
            'p' => self::Passable->value,
            default => mb_substr($trimmed, 0, 255, 'UTF-8'),
        };
    }
}
