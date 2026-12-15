<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ApplicationAudit
{
    public static function record(string $target, int $id, string $action): void
    {
        DB::table('application_audits')->insert(['user_id' => auth()->id(), 'target' => $target, 'target_id' => $id, 'action' => $action, 'created_at' => now()]);
    }
}
