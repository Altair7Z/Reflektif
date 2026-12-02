@props([
    'user' => null,
    'size' => 32,
    'fontSize' => null,
    'extraClass' => '',
    'decorative' => false,
    'id' => null,
])

@php
    $displayName = trim((string) ($user?->name ?? 'P'));
    $initial = $displayName !== '' ? mb_strtoupper(mb_substr($displayName, 0, 1)) : 'P';
    $avatarPath = is_string($user?->avatar) ? trim($user->avatar) : '';

    $avatarUrl = null;
    if ($avatarPath !== '') {
        if (str_starts_with($avatarPath, 'http://') || str_starts_with($avatarPath, 'https://') || str_starts_with($avatarPath, '/')) {
            $avatarUrl = $avatarPath;
        } elseif (\Illuminate\Support\Facades\Storage::disk('public')->exists($avatarPath)) {
            $avatarUrl = asset('storage/'.ltrim($avatarPath, '/'));
        }
    }

    $style = "width: {$size}px; height: {$size}px;";
    if ($fontSize !== null) {
        $style .= " font-size: {$fontSize};";
    }
@endphp

<span @if ($id) id="{{ $id }}" @endif
    class="rf-avatar {{ $extraClass }}" style="{{ $style }}"
    data-avatar-initial="{{ $initial }}"
    @if ($decorative) aria-hidden="true" @endif>
    @if ($avatarUrl !== null)
        <img src="{{ $avatarUrl }}"
            alt="{{ $decorative ? '' : 'Foto profil ' . $displayName }}"
            onerror="this.parentElement.textContent=this.parentElement.dataset.avatarInitial||'P';">
    @else
        {{ $initial }}
    @endif
</span>
