<?php

namespace App\Services;

use App\Models\Devis;
use App\Models\Facture;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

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
     * Exécute la création d'un devis en tenant le verrou MySQL de sa séquence.
     *
     * @param  callable(string): mixed  $callback
     */
    public function withDevisNumero(callable $callback): mixed
    {
        return $this->withNumero('DEV', Devis::class, $callback);
    }

    /**
     * Exécute la création d'une facture en tenant le verrou MySQL de sa séquence.
     *
     * @param  callable(string): mixed  $callback
     */
    public function withFactureNumero(callable $callback): mixed
    {
        return $this->withNumero('FAC', Facture::class, $callback);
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

    /**
     * Le verrou nommé MySQL couvre à la fois la recherche du dernier numéro et
     * l'insertion faite dans le callback. SQLite sérialise ses écritures durant
     * la transaction de l'appelant ; sa suite de tests ne prouve donc pas ce
     * comportement multi-connexion propre à MySQL.
     *
     * @param  class-string<Devis|Facture>  $model
     * @param  callable(string): mixed  $callback
     */
    private function withNumero(string $prefix, string $model, callable $callback): mixed
    {
        $connection = DB::connection();
        $lockName = 'gestionpro:numero:'.$prefix.':'.now()->format('Y');

        if (! $this->acquire($connection, $lockName)) {
            throw ValidationException::withMessages([
                'numero' => ['La numérotation est momentanément occupée. Veuillez réessayer.'],
            ]);
        }

        try {
            return $callback($this->next($prefix, $model));
        } finally {
            $this->release($connection, $lockName);
        }
    }

    private function acquire(Connection $connection, string $lockName): bool
    {
        if ($connection->getDriverName() !== 'mysql') {
            return true;
        }

        $result = $connection->selectOne('SELECT GET_LOCK(?, ?) AS locked', [$lockName, 10]);

        return (int) ($result->locked ?? 0) === 1;
    }

    private function release(Connection $connection, string $lockName): void
    {
        if ($connection->getDriverName() !== 'mysql') {
            return;
        }

        try {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS released', [$lockName]);
        } catch (Throwable) {
            // MySQL releases named locks with a lost connection.
        }
    }
}
