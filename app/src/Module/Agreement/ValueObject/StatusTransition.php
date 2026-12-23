<?php

namespace App\Module\Agreement\ValueObject;

enum StatusTransition: string
{
    case START_PRODUCTION = 'start_production';
    case TO_WAREHOUSE = 'to_warehouse';
    case TO_ARCHIVE = 'to_archive';
    case TO_TRASH = 'to_trash';
    case RESTORE = 'restore';

    /**
     * RESTORE has no fixed target - it depends on the line, see AgreementLineStatusPolicy::restoreTarget().
     */
    public function target(): ?AgreementLineStatus
    {
        return match ($this) {
            self::START_PRODUCTION => AgreementLineStatus::MANUFACTURING,
            self::TO_WAREHOUSE => AgreementLineStatus::WAREHOUSE,
            self::TO_ARCHIVE => AgreementLineStatus::ARCHIVED,
            self::TO_TRASH => AgreementLineStatus::DELETED,
            self::RESTORE => null,
        };
    }

    public function grant(): string
    {
        return match ($this) {
            self::START_PRODUCTION => 'production.start',
            self::TO_WAREHOUSE => 'order.status:warehouse',
            self::TO_ARCHIVE => 'order.status:archive',
            self::TO_TRASH => 'order.status:trash',
            self::RESTORE => 'order.status:restore',
        };
    }
}
