<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Command extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['id', 'site_id', 'agent_id', 'device_id', 'type', 'payload', 'status', 'expires_at', 'started_at', 'completed_at', 'result', 'error'];
    protected function casts(): array { return ['payload' => 'array', 'result' => 'array', 'expires_at' => 'datetime', 'started_at' => 'datetime', 'completed_at' => 'datetime']; }
    public function site(): BelongsTo { return $this->belongsTo(Site::class); }
    public function agent(): BelongsTo { return $this->belongsTo(Agent::class); }
}
