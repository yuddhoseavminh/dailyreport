<?php

namespace App\Enums;

enum ApprovalAction: string
{
    case Created = 'CREATED';
    case Submitted = 'SUBMITTED';
    case ReviewStarted = 'REVIEW_STARTED';
    case Approved = 'APPROVED';
    case Rejected = 'REJECTED';
    case Resubmitted = 'RESUBMITTED';
    case CorrectionRequested = 'CORRECTION_REQUESTED';
}
