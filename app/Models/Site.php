<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Site extends Model
{
    protected $fillable = ['user_id', 'name', 'slug'];

    /** The user's site with this name; created on first use. Slugs are unique across all users. */
    public static function forUser(User $user, string $name): self
    {
        $slug = Str::slug($name) ?: 'standort';
        if (self::where('slug', $slug)->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->exists()) {
            $slug .= '-'.$user->id;
        }

        return self::firstOrCreate(['user_id' => $user->id, 'slug' => $slug], ['name' => $name]);
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function agents(): HasMany { return $this->hasMany(Agent::class); }
    public function devices(): HasMany { return $this->hasMany(Device::class); }
    public function commands(): HasMany { return $this->hasMany(Command::class); }
    public function recordings(): HasMany { return $this->hasMany(Recording::class); }
}
