<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

// Batasi mass assignment hanya ke atribut agenda yang boleh diisi pengguna;
// kepemilikan dan status sinkronisasi eksternal dikelola server.
#[Fillable([
    'title',
    'period',
    'scheduled_date',
    'scheduled_time',
])]
class Agenda extends Model
{
    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'is_completed' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Memuat ringkasan agenda harian/mingguan dan status koneksi Google milik pengguna.
     *
     * @return array{dailyAgendas: Collection<int, Agenda>, weeklyAgendas: Collection<int, Agenda>, hasGoogleConnection: bool}
     */
    public static function summaryForUser(User $user): array
    {
        $user->loadMissing('googleConnection');

        $agendas = static::query()
            ->where('user_id', $user->id)
            ->orderBy('is_completed')
            ->orderByRaw('CASE WHEN scheduled_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('scheduled_date')
            ->orderByRaw('CASE WHEN scheduled_time IS NULL THEN 1 ELSE 0 END')
            ->orderBy('scheduled_time')
            ->orderByDesc('id')
            ->get();

        return [
            'dailyAgendas' => $agendas->where('period', 'daily')->values(),
            'weeklyAgendas' => $agendas->where('period', 'weekly')->values(),
            'hasGoogleConnection' => $user->googleConnection !== null,
        ];
    }
}
