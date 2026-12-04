<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $team_id
 * @property int $report_id
 * @property int $report_item_id
 * @property int|null $user_id
 * @property int|null $report_recipient_id
 * @property string $body
 * @property Carbon|null $notified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 * @property-read ReportRecipient|null $recipient
 * @property-read Collection<int, ReportCommentRevision> $revisions
 */
#[Fillable(['team_id', 'report_id', 'report_item_id', 'user_id', 'report_recipient_id', 'body', 'notified_at'])]
class ReportComment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'notified_at' => 'datetime',
        ];
    }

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

    /** @return BelongsTo<ReportItem, $this> */
    public function reportItem(): BelongsTo
    {
        return $this->belongsTo(ReportItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ReportRecipient, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(ReportRecipient::class, 'report_recipient_id');
    }

    /** @return HasMany<ReportCommentRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(ReportCommentRevision::class);
    }
}
