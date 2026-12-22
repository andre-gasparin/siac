<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $team_id
 * @property int $legacy_system_unit_id
 * @property string $legacy_parameter_id
 * @property int|null $parameter_id
 * @property bool $is_enabled
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 * @property-read Parameter|null $parameter
 * @property-read User|null $updater
 */
#[Fillable([
    'team_id',
    'legacy_system_unit_id',
    'legacy_parameter_id',
    'parameter_id',
    'is_enabled',
    'updated_by',
])]
class LegacyParameterMapping extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = [
        'is_enabled' => true,
    ];

    /**
     * Get the team that owns this mapping.
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Get the mapped parameter in the current system.
     *
     * @return BelongsTo<Parameter, $this>
     */
    public function parameter(): BelongsTo
    {
        return $this->belongsTo(Parameter::class);
    }

    /**
     * Get the user who last updated this mapping.
     *
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'legacy_system_unit_id' => 'integer',
            'is_enabled' => 'boolean',
        ];
    }
}
