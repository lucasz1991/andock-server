<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PairingCode extends Model
{
    /** Letters and digits that cannot be mistaken for each other when read aloud or typed. */
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const LENGTH = 8;

    public const SECONDS = 600;

    protected $fillable = ['site_id', 'user_id', 'agent_id', 'device_key', 'name', 'code_hash', 'expires_at', 'used_at'];

    protected function casts(): array { return ['expires_at' => 'datetime', 'used_at' => 'datetime']; }

    /** What a person typed, reduced to the characters of a code. */
    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public static function hash(string $code): string
    {
        return hash('sha256', self::normalize($code));
    }

    public static function generate(): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];

        return $code;
    }

    public function site(): BelongsTo { return $this->belongsTo(Site::class); }
}
