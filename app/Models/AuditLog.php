<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $fillable = ['site_id', 'agent_id', 'command_id', 'action', 'actor', 'meta'];
    protected function casts(): array { return ['meta' => 'array']; }
}
