<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Token OAuth disimpan terenkripsi dan disembunyikan dari serialisasi model
#[Fillable([
    'user_id',
    'google_user_id',
    'access_token_encrypted',
    'refresh_token_encrypted',
    'expires_at',
])]
#[Hidden([
    'access_token_encrypted',
    'refresh_token_encrypted',
])]
class GoogleConnection extends Model
{
    protected function casts(): array
    {
        return [
            'access_token_encrypted' => 'encrypted',
            'refresh_token_encrypted' => 'encrypted',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
