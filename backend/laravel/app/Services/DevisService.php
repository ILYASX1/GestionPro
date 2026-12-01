<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Devis;
use App\Models\User;
use App\Services\Concerns\BuildsDocumentLignes;
use App\Support\Money;
use App\Support\Statuts;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DevisService
{
    use BuildsDocumentLignes;

    public function __construct(private readonly NumeroService $numeros) {}

    /**
     * @param  array<string, mixed>  $data  Données validées par StoreDevisRequest
     */
    public function create(User $user, array $data): Devis
    {
        $client = $this->resolveClient($user, (int) $data['client_id']);
        [$lignes, $total] = $this->buildLignes($data['details'], $user);

        return DB::transaction(function () use ($user, $data, $client, $lignes, $total) {
            $devis = $this->numeros->withDevisNumero(function (string $numero) use ($user, $data, $client, $total) {
                return Devis::create([
                    'user_id' => $user->id,
                    'client_id' => $client->id,
                    'numero' => $numero,
                    'date' => $data['date'],
                    'montant' => $total,
                    'statut' => $data['statut'] ?? Statuts::DEVIS_EN_ATTENTE,
                ]);
            });

            $devis->details()->createMany($lignes);

            return $devis->load(['client', 'details', 'facture']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Devis $devis, User $user, array $data): Devis
    {
        $this->ensureModifiable($devis);

        $client = array_key_exists('client_id', $data)
            ? $this->resolveClient($user, (int) $data['client_id'])
            : $devis->client;

        // Les détails ne sont reconstruits que s'ils sont explicitement fournis.
        [$lignes, $total] = array_key_exists('details', $data)
            ? $this->buildLignes($data['details'], $user)
            : [null, Money::of($devis->montant)];

        return DB::transaction(function () use ($devis, $data, $client, $lignes, $total) {
            $devis->update([
                'client_id' => $client->id,
                'date' => $data['date'] ?? $devis->date,
                'montant' => $total,
            ]);

            if ($lignes !== null) {
                $devis->details()->delete();
                $devis->details()->createMany($lignes);
            }

            return $devis->fresh(['client', 'details', 'facture']);
        });
    }

    public function delete(Devis $devis): void
    {
        if ($devis->facture()->exists()) {
            throw ValidationException::withMessages([
                'devis' => ['Ce devis a déjà été converti en facture et ne peut pas être supprimé.'],
            ]);
        }

        if ($devis->statut === Statuts::DEVIS_CONVERTI) {
            throw ValidationException::withMessages([
                'devis' => ['Un devis converti ne peut pas être supprimé.'],
            ]);
        }

        DB::transaction(function () use ($devis) {
            $devis->details()->delete();
            $devis->delete();
        });
    }

    public function changerStatut(Devis $devis, string $statut): Devis
    {
        if ($statut === Statuts::DEVIS_CONVERTI) {
            throw ValidationException::withMessages([
                'statut' => ['Le statut "Converti" est attribué automatiquement lors de la conversion en facture.'],
            ]);
        }

        if ($devis->facture()->exists()) {
            throw ValidationException::withMessages([
                'statut' => ['Ce devis a déjà été converti en facture : son statut ne peut plus être modifié.'],
            ]);
        }

        $transitions = Statuts::transitionsDevis()[$devis->statut] ?? [];

        if (! in_array($statut, $transitions, true)) {
            throw ValidationException::withMessages([
                'statut' => ["Transition de statut invalide : de \"{$devis->statut}\" vers \"$statut\"."],
            ]);
        }

        $devis->update(['statut' => $statut]);

        return $devis->load(['client', 'details', 'facture']);
    }

    public function ensureModifiable(Devis $devis): void
    {
        if ($devis->facture()->exists()) {
            throw ValidationException::withMessages([
                'devis' => ['Ce devis a déjà été converti en facture et ne peut plus être modifié.'],
            ]);
        }

        if (! in_array($devis->statut, Statuts::devisModifiables(), true)) {
            throw ValidationException::withMessages([
                'devis' => ['Seul un devis au statut "En attente" peut être modifié.'],
            ]);
        }
    }

    private function resolveClient(User $user, int $clientId): Client
    {
        $client = Client::query()
            ->where('user_id', $user->id)
            ->find($clientId);

        if (! $client) {
            throw ValidationException::withMessages([
                'client_id' => ['Le client sélectionné est introuvable ou ne vous appartient pas.'],
            ]);
        }

        return $client;
    }
}
