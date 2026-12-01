<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $team_id
 * @property int $chart_template_id
 * @property int $version
 * @property string $action
 * @property array<string, mixed> $config
 * @property int|null $saved_by
 * @property Carbon|null $created_at
 * @property-read Team $team
 * @property-read ChartTemplate $chartTemplate
 * @property-read User|null $savedBy
 */
#[Fillable([
    'team_id',
    'chart_template_id',
    'version',
    'action',
    'config',
    'saved_by',
    'created_at',
])]
class ChartTemplateVersion extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * Get the team that owns this chart template version.
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Get the parent chart template.
     *
     * @return BelongsTo<ChartTemplate, $this>
     */
    public function chartTemplate(): BelongsTo
    {
        return $this->belongsTo(ChartTemplate::class);
    }

    /**
     * Get the user who saved this version.
     *
     * @return BelongsTo<User, $this>
     */
    public function savedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saved_by');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'config' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
