<?php

declare(strict_types=1);

namespace App\Enum;

enum DocumentType: string
{
    case Diplome = 'DIPLOME';
    case Releve = 'RELEVE';
    case Cin = 'CIN';

    /**
     * @return array<string, string>
     */
    public static function formFieldMapping(): array
    {
        return [
            'diplomaFile' => self::Diplome->value,
            'transcriptFile' => self::Releve->value,
            'identityFile' => self::Cin->value,
        ];
    }
}
