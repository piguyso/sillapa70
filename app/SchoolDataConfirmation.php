<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolDataConfirmation extends Model
{
    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'school_data_confirmations';

    protected $fillable = [
        'event_id',
        'year',
        'schoolgroup_id',
        'school_id',
        'status',
        'director_name',
        'confirmed_at',
        'confirmed_by_user_id',
        'cancelled_at',
        'cancelled_by_user_id',
        'cancel_reason',
        'snapshot_activities_count',
        'snapshot_teams_count',
        'snapshot_students_count',
        'snapshot_teachers_count',
        'confirmed_ip',
    ];

    protected $casts = [
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function isConfirmed(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, 'school_id', 'id');
    }

    public function schoolgroup(): BelongsTo
    {
        return $this->belongsTo(Schoolgroup::class, 'schoolgroup_id', 'id');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id', 'id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id', 'id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(SchoolDataConfirmationLog::class, 'confirmation_id', 'id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
