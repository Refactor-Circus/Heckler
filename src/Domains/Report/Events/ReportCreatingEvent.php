<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The ReportModel `creating` Eloquent event.
 */
final class ReportCreatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public ReportModel $report) {}

    public function model(): Model
    {
        return $this->report;
    }

    public function hook(): string
    {
        return 'creating';
    }
}
