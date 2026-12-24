<?php

namespace App\Support;

/** Where a problem or crash report stands, as its author reads it on /reports. */
enum ReportStatus: string
{
    case Received = 'received';
    case InProgress = 'in_progress';
    case Fixed = 'fixed';

    public function label(): string
    {
        return __('reports.status.'.$this->value);
    }
}
