<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Device extends Model
{
    protected $fillable = ['site_id', 'agent_id', 'device_id', 'serial', 'name', 'model', 'state', 'connection', 'host', 'payload', 'seen_at', 'info', 'info_at', 'sensors', 'sensors_at', 'cameras', 'cameras_at', 'monitoring', 'monitoring_at', 'preview_path', 'preview_at'];
    /** Where the preview lies on disk is the server's business; clients fetch it through its own address. */
    protected $hidden = ['preview_path'];
    protected function casts(): array { return ['payload' => 'array', 'seen_at' => 'datetime', 'info' => 'array', 'info_at' => 'datetime', 'sensors' => 'array', 'sensors_at' => 'datetime', 'cameras' => 'array', 'cameras_at' => 'datetime', 'monitoring' => 'array', 'monitoring_at' => 'datetime', 'preview_at' => 'datetime']; }
    /** Commands address a device by its serial; older ones by the reported id. */
    public static function forCommand(Command $command): ?self
    {
        return self::where('agent_id', $command->agent_id)
            ->where(fn ($query) => $query->where('serial', $command->device_id)->orWhere('device_id', $command->device_id))
            ->first();
    }

    public function site(): BelongsTo { return $this->belongsTo(Site::class); }
    public function agent(): BelongsTo { return $this->belongsTo(Agent::class); }
}
