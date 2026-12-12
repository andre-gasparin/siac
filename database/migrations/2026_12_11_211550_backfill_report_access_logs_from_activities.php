<?php

use App\Features\Reports\Enums\ReportAccessMethod;
use App\Features\Reports\Support\UserAgentParser;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('report_access_logs') || ! Schema::hasTable('report_activities')) {
            return;
        }

        DB::table('report_activities')
            ->leftJoin('report_recipients', 'report_recipients.id', '=', 'report_activities.report_recipient_id')
            ->where('report_activities.action', 'public.accessed')
            ->select([
                'report_activities.id',
                'report_activities.team_id',
                'report_activities.report_id',
                'report_activities.report_recipient_id',
                'report_activities.user_id',
                'report_activities.metadata',
                'report_activities.created_at',
                'report_recipients.name as recipient_name',
                'report_recipients.email as recipient_email',
                'report_recipients.user_id as recipient_user_id',
            ])
            ->orderBy('report_activities.id')
            ->chunkById(200, function ($rows): void {
                $inserts = [];

                foreach ($rows as $row) {
                    $metadata = is_string($row->metadata) ? json_decode($row->metadata, true) : null;
                    $meta = is_array($metadata) ? $metadata : [];

                    $ip = is_string($meta['ip'] ?? null) ? mb_substr($meta['ip'], 0, 45) : null;
                    $userAgent = is_string($meta['user_agent'] ?? null) ? mb_substr($meta['user_agent'], 0, 512) : null;
                    $parsed = UserAgentParser::parse($userAgent);
                    $email = $row->recipient_email
                        ?? (is_string($meta['email'] ?? null) ? $meta['email'] : '');
                    $name = $row->recipient_name
                        ?? ($email !== '' ? $email : 'Destinatário');

                    $inserts[] = [
                        'team_id' => $row->team_id,
                        'report_id' => $row->report_id,
                        'report_recipient_id' => $row->report_recipient_id,
                        'user_id' => $row->recipient_user_id ?? $row->user_id,
                        'access_method' => ReportAccessMethod::Token->value,
                        'visitor_name' => $name,
                        'visitor_email' => $email,
                        'ip_address' => $ip,
                        'user_agent' => $userAgent,
                        'device_type' => $parsed['device_type'],
                        'browser' => $parsed['browser'],
                        'os' => $parsed['os'],
                        'referer' => null,
                        'accessed_at' => $row->created_at ?? now(),
                    ];
                }

                if ($inserts !== []) {
                    DB::table('report_access_logs')->insert($inserts);
                }
            }, 'report_activities.id', 'id');
    }

    public function down(): void
    {
        // Intentionally left empty: rolling back table creation removes backfilled data.
    }
};
