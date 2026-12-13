<?php

namespace App\Enums;

enum ReportStatus: string
{
    case Draft = 'DRAFT';
    case Submitted = 'SUBMITTED';
    case UnderReview = 'UNDER_REVIEW';
    case Approved = 'APPROVED';
    case Rejected = 'REJECTED';
    case Resubmitted = 'RESUBMITTED';

    /** Statuses in which branch users may still change the report content. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Rejected], true);
    }

    /** Statuses waiting for an approver decision. */
    public function isPending(): bool
    {
        return in_array($this, [self::Submitted, self::UnderReview, self::Resubmitted], true);
    }

    /** @return list<string> */
    public static function pendingValues(): array
    {
        return [self::Submitted->value, self::UnderReview->value, self::Resubmitted->value];
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
