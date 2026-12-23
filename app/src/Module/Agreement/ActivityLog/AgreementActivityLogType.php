<?php

namespace App\Module\Agreement\ActivityLog;

use App\Module\Agreement\ValueObject\StatusTransition;

enum AgreementActivityLogType: string
{
    case AGREEMENT_CREATED = 'agreement.created';
    case AGREEMENT_UPDATED = 'agreement.updated';
    case AGREEMENT_LINE_CREATED = 'agreement_line.created';
    case AGREEMENT_LINE_ARCHIVED = 'agreement_line.archived';
    case AGREEMENT_LINE_SENT_TO_WAREHOUSE = 'agreement_line.sent_to_warehouse';
    case AGREEMENT_LINE_RESTORED = 'agreement_line.restored';
    case AGREEMENT_LINE_DELETED = 'agreement_line.deleted';
    case AGREEMENT_LINE_PRODUCTION_STARTED = 'agreement_line.production_started';
    case AGREEMENT_LINE_PRODUCTION_STATUS_CHANGED = 'agreement_line.production_status_changed';
    case AGREEMENT_LINE_PRODUCTION_DATE_START_CHANGED = 'agreement_line.production_date_start_changed';
    case AGREEMENT_LINE_PRODUCTION_DATE_END_CHANGED = 'agreement_line.production_date_end_changed';

    public static function forTransition(StatusTransition $transition): self
    {
        return match ($transition) {
            StatusTransition::TO_WAREHOUSE => self::AGREEMENT_LINE_SENT_TO_WAREHOUSE,
            StatusTransition::TO_ARCHIVE => self::AGREEMENT_LINE_ARCHIVED,
            StatusTransition::TO_TRASH => self::AGREEMENT_LINE_DELETED,
            StatusTransition::RESTORE => self::AGREEMENT_LINE_RESTORED,
            StatusTransition::START_PRODUCTION => self::AGREEMENT_LINE_PRODUCTION_STARTED,
        };
    }
}
