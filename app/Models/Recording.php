<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Recording extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['id', 'site_id', 'agent_id', 'device_id', 'name', 'storage_path', 'mime_type', 'bytes', 'sha256', 'duration', 'recorded_at', 'status', 'upload_progress', 'reason', 'meta'];
    protected function casts(): array { return ['bytes' => 'integer', 'duration' => 'float', 'recorded_at' => 'datetime', 'meta' => 'array']; }
    public function site(): BelongsTo { return $this->belongsTo(Site::class); }
    public function agent(): BelongsTo { return $this->belongsTo(Agent::class); }
}
