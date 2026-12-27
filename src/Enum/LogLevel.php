<?php

declare(strict_types=1);

namespace App\Enum;

enum LogLevel: string
{
    case Critical = 'CRITICAL';
    case Error = 'ERROR';
    case Warning = 'WARNING';
    case Notice = 'NOTICE';
    case Info = 'INFO';
    case Debug = 'DEBUG';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}
