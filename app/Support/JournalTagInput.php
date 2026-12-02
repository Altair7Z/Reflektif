<?php

namespace App\Support;

use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class JournalTagInput
{
    /**
     * Mengumpulkan dan menormalkan nama tag manual dari input `tag_names[]` maupun `custom_tags`.
     * Mengembalikan null jika klien tidak mengirimkan kedua field tersebut (untuk PATCH parsial).
     *
     * @return array<int, string>|null
     */
    public static function extractFromRequest(Request $request): ?array
    {
        $hasArray = $request->has('tag_names');
        $rawCustom = $request->input('custom_tags');
        $hasCustom = is_string($rawCustom) && trim($rawCustom) !== '';

        if (! $hasArray && ! $hasCustom) {
            return null;
        }

        $rawTokens = [];

        if (is_array($request->input('tag_names'))) {
            foreach ($request->input('tag_names') as $item) {
                if (is_string($item)) {
                    $rawTokens[] = $item;
                }
            }
        }

        if ($hasCustom) {
            foreach (preg_split('/[,\n\r]+/', $rawCustom) ?: [] as $chunk) {
                foreach (preg_split('/\s+/', trim($chunk)) ?: [] as $token) {
                    $rawTokens[] = $token;
                }
            }
        }

        $normalized = [];
        foreach ($rawTokens as $token) {
            $clean = ltrim(trim($token), '#');
            $clean = preg_replace('/\s+/', '-', $clean) ?? $clean;
            $clean = Str::lower(trim($clean));

            if ($clean !== '') {
                $normalized[] = $clean;
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * Menolak tag manual baru yang namanya sengaja dinonaktifkan oleh admin/moderator.
     *
     * @param  array<int, string>  $existingTagNamesLower
     */
    public static function validateActiveTagNames(Validator $validator, mixed $tagNames, array $existingTagNamesLower = []): void
    {
        if (! is_array($tagNames) || $tagNames === []) {
            return;
        }

        $lowered = array_values(array_unique(array_map(
            fn (mixed $name): string => Str::lower((string) $name),
            $tagNames
        )));

        $existingTags = Tag::query()
            ->where(function ($query) use ($lowered): void {
                foreach ($lowered as $idx => $name) {
                    if ($idx === 0) {
                        $query->whereRaw('LOWER(name) = ?', [$name]);
                    } else {
                        $query->orWhereRaw('LOWER(name) = ?', [$name]);
                    }
                }
            })
            ->get(['id', 'name', 'is_active'])
            ->keyBy(fn (Tag $tag): string => Str::lower($tag->name));

        foreach ($tagNames as $idx => $name) {
            $key = Str::lower((string) $name);
            $matched = $existingTags->get($key);

            if ($matched !== null && ! $matched->is_active && ! in_array($key, $existingTagNamesLower, true)) {
                $validator->errors()->add(
                    "tag_names.{$idx}",
                    "Tag \"{$name}\" sedang dinonaktifkan oleh admin dan tidak dapat ditambahkan."
                );
            }
        }
    }
}
