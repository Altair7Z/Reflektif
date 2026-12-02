<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'description'])]
class Role extends Model
{
    public function users(): BelongsToMany
    {
        // Relasi many-to-many melalui pivot role_user
        return $this->belongsToMany(User::class);
    }
}
