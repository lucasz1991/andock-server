<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A trigger of the event recording at a site: who saw what, where and for how long. */
class Event extends Model
{
    use HasUuids;

    public const KINDS = ['persons', 'objects', 'faces', 'motion'];

    /** Older clients report no level; their events count as alarms. */
    public const LEVELS = ['alarm', 'hint'];

    protected $fillable = ['id', 'site_id', 'agent_id', 'device_id', 'area', 'kinds', 'started_at', 'ended_at', 'recording_key', 'level', 'acknowledged_at'];

    protected function casts(): array
    {
        return ['kinds' => 'array', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'acknowledged_at' => 'datetime'];
    }

    public function site(): BelongsTo { return $this->belongsTo(Site::class); }
    public function agent(): BelongsTo { return $this->belongsTo(Agent::class); }
}
