<?php

namespace App\Models;

use App\Features\Reports\Enums\ReportAccessMethod;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $team_id
 * @property int $report_id
 * @property int|null $report_recipient_id
 * @property int|null $user_id
 * @property ReportAccessMethod $access_method
 * @property string $visitor_name
 * @property string $visitor_email
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $device_type
 * @property string|null $browser
 * @property string|null $os
 * @property string|null $referer
 * @property CarbonInterface $accessed_at
 * @property-read Team $team
 * @property-read Report $report
 * @property-read ReportRecipient|null $recipient
 * @property-read User|null $user
 */
#[Fillable([
    'team_id',
    'report_id',
    'report_recipient_id',
    'user_id',
    'access_method',
    'visitor_name',
    'visitor_email',
    'ip_address',
    'user_agent',
    'device_type',
    'browser',
    'os',
    'referer',
    'accessed_at',
])]
class ReportAccessLog extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<Report, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    /** @return BelongsTo<ReportRecipient, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(ReportRecipient::class, 'report_recipient_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_method' => ReportAccessMethod::class,
            'accessed_at' => 'datetime',
        ];
    }
}
