<?php

namespace App\Features\Teams\Actions;

use App\Models\MonitoredSystem;
use Illuminate\Support\Facades\DB;

class DeleteMonitoredSystem
{
    public function handle(MonitoredSystem $system): void
    {
        DB::transaction(function () use ($system): void {
            $system->parameters()->delete();
            $system->delete();
        });
    }
}
