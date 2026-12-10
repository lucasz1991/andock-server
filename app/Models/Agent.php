<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Agent extends Model
{
    /** A computer with Andock reports the devices attached to it. */
    public const COMPUTER = 'computer';

    /** A phone with "Andock Mobil" reports itself, without a computer in between. */
    public const PHONE = 'phone';

    protected $fillable = ['site_id', 'agent_id', 'name', 'token_hash', 'last_seen_at', 'last_error', 'capabilities', 'meta', 'vision', 'kind', 'device_key', 'install_id'];
    protected $attributes = ['kind' => self::COMPUTER];
    protected $hidden = ['token_hash', 'install_id'];
    protected function casts(): array { return ['last_seen_at' => 'datetime', 'capabilities' => 'array', 'meta' => 'array', 'vision' => 'array']; }
    protected static function booted(): void
    {
        // The device rows go with the agent by cascade; their preview files would stay behind on disk.
        static::deleting(function (self $agent): void {
            $paths = Device::where('agent_id', $agent->id)->whereNotNull('preview_path')->pluck('preview_path')->all();
            if ($paths) rescue(fn () => Storage::disk('local')->delete($paths), report: false);
        });
    }
    public function isPhone(): bool { return $this->kind === self::PHONE; }
    public function site(): BelongsTo { return $this->belongsTo(Site::class); }
    public function devices(): HasMany { return $this->hasMany(Device::class); }
}
