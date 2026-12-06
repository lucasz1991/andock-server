<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Device extends Model
{
    protected $fillable = ['site_id', 'agent_id', 'device_id', 'serial', 'name', 'model', 'state', 'connection', 'host', 'payload', 'seen_at'];
    protected function casts(): array { return ['payload' => 'array', 'seen_at' => 'datetime']; }
    public function site(): BelongsTo { return $this->belongsTo(Site::class); }
    public function agent(): BelongsTo { return $this->belongsTo(Agent::class); }
}
