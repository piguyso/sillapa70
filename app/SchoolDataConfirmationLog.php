<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolDataConfirmationLog extends Model
{
    public const ACTION_CONFIRMED = 'confirmed';

    public const ACTION_CANCELLED = 'cancelled';

    public $timestamps = false;

    protected $table = 'school_data_confirmation_logs';

    protected $fillable = [
        'confirmation_id',
        'event_id',
        'schoolgroup_id',
        'school_id',
        'action',
        'director_name',
        'reason',
        'actor_user_id',
        'actor_username',
        'actor_position',
        'ip_address',
        'user_agent',
        'snapshot_summary',
        'created_at',
    ];

    protected $casts = [
        'snapshot_summary' => 'array',
        'created_at' => 'datetime',
    ];

    public function confirmation(): BelongsTo
    {
        return $this->belongsTo(SchoolDataConfirmation::class, 'confirmation_id', 'id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, 'school_id', 'id');
    }

    public function schoolgroup(): BelongsTo
    {
        return $this->belongsTo(Schoolgroup::class, 'schoolgroup_id', 'id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id', 'id');
    }
}
