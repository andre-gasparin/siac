<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $report_comment_id
 * @property int|null $edited_by_user_id
 * @property int|null $edited_by_recipient_id
 * @property string $body
 * @property Carbon|null $previous_created_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ReportComment $comment
 * @property-read User|null $editorUser
 * @property-read ReportRecipient|null $editorRecipient
 */
#[Fillable([
    'report_comment_id',
    'edited_by_user_id',
    'edited_by_recipient_id',
    'body',
    'previous_created_at',
])]
class ReportCommentRevision extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'previous_created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ReportComment, $this> */
    public function comment(): BelongsTo
    {
        return $this->belongsTo(ReportComment::class, 'report_comment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function editorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by_user_id');
    }

    /** @return BelongsTo<ReportRecipient, $this> */
    public function editorRecipient(): BelongsTo
    {
        return $this->belongsTo(ReportRecipient::class, 'edited_by_recipient_id');
    }
}
