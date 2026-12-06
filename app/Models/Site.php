<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Site extends Model
{
    protected $fillable = ['user_id', 'name', 'slug'];
    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function agents(): HasMany { return $this->hasMany(Agent::class); }
    public function devices(): HasMany { return $this->hasMany(Device::class); }
    public function commands(): HasMany { return $this->hasMany(Command::class); }
    public function recordings(): HasMany { return $this->hasMany(Recording::class); }
}
