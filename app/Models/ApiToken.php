<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A token for the desktop timer. The plain token is shown once when it is created;
 * only its SHA-256 hash is stored.
 */
class ApiToken extends Model
{
    public const PREFIX = 'iwt_';

    protected $fillable = ['name'];

    protected $hidden = ['token_hash'];

    protected $casts = ['last_used_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Creates a token for the user.
     *
     * @return array{0: ApiToken, 1: string} the stored token and the plain text to show once
     */
    public static function issue(User $user, string $name): array
    {
        $plain = self::PREFIX.Str::random(48);
        $token = new self(['name' => $name]);
        $token->user()->associate($user);
        $token->token_hash = hash('sha256', $plain);
        $token->save();

        return [$token, $plain];
    }

    public static function findByPlainText(string $plain): ?self
    {
        if (! str_starts_with($plain, self::PREFIX) || strlen($plain) > 200) {
            return null;
        }

        return self::with('user')->where('token_hash', hash('sha256', $plain))->first();
    }
}
