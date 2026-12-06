<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agent extends Model
{
    protected $fillable = ['site_id', 'agent_id', 'name', 'token_hash', 'last_seen_at', 'last_error', 'capabilities', 'meta'];
    protected function casts(): array { return ['last_seen_at' => 'datetime', 'capabilities' => 'array', 'meta' => 'array']; }
    public function site(): BelongsTo { return $this->belongsTo(Site::class); }
    public function devices(): HasMany { return $this->hasMany(Device::class); }
}
