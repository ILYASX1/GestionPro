<?php

namespace App\Services;

use App\Models\Devis;
use App\Models\Facture;

/**
 * Génère des numéros de documents uniques et lisibles
 * (ex. DEV-2026-00001 / FAC-2026-00001).
 *
 * Les colonnes "numero" sont UNIQUE en base ; cette classe ne remplace pas
 * la contrainte SQL mais garantit une numérotation séquentielle par année.
 */
class NumeroService
{
    public function devis(): string
    {
        return $this->next('DEV', Devis::class);
    }

    public function facture(): string
    {
        return $this->next('FAC', Facture::class);
    }

    /**
     * @param  class-string<Devis|Facture>  $model
     */
    private function next(string $prefix, string $model): string
    {
        $base = $prefix.'-'.now()->format('Y').'-';
        $dernier = $model::query()
            ->where('numero', 'like', $base.'%')
            ->orderByDesc('numero')
            ->value('numero');

        $sequence = 1;

        if (is_string($dernier) && str_starts_with($dernier, $base)) {
            $sequence = ((int) substr($dernier, strlen($base))) + 1;
        }

        do {
            $numero = $base.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
            $sequence++;
        } while ($model::query()->where('numero', $numero)->exists());

        return $numero;
    }
}
