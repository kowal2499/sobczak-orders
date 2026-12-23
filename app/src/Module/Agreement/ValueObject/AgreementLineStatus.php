<?php

namespace App\Module\Agreement\ValueObject;

enum AgreementLineStatus: int
{
    case WAITING = 5;
    case MANUFACTURING = 10;
    case WAREHOUSE = 15;
    case ARCHIVED = 20;
    case DELETED = 25;

    public function label(): string
    {
        return match ($this) {
            self::WAITING => 'Oczekujące',
            self::MANUFACTURING => 'W realizacji',
            self::WAREHOUSE => 'Magazyn',
            self::ARCHIVED => 'Archiwum',
            self::DELETED => 'Kosz',
        };
    }

    public function isFinished(): bool
    {
        return $this === self::WAREHOUSE || $this === self::ARCHIVED;
    }

    /**
     * @return int[]
     */
    public static function activeValues(): array
    {
        return [self::WAITING->value, self::MANUFACTURING->value];
    }

    /**
     * @return int[]
     */
    public static function hiddenByArchiveFilterValues(): array
    {
        return [self::DELETED->value, self::ARCHIVED->value, self::WAREHOUSE->value];
    }
}
