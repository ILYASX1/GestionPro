<?php

namespace App\Http\Controllers\Api\Concerns;

use Illuminate\Http\Request;

trait HandlesListing
{
    protected function perPage(Request $request, int $default = 15): int
    {
        $perPage = (int) $request->query('per_page', $default);

        return max(1, min($perPage, 100));
    }

    /**
     * Motif LIKE sûr (échappe les jokers saisis par l'utilisateur).
     */
    protected function like(Request $request): ?string
    {
        $search = trim((string) $request->query('search', ''));

        if ($search === '') {
            return null;
        }

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $search);

        return '%'.$escaped.'%';
    }

    protected function direction(Request $request): string
    {
        return strtolower((string) $request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
    }
}
