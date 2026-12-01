<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\User;
use App\Services\Concerns\BuildsDocumentLignes;
use App\Support\Money;
use App\Support\Statuts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FactureService
{
    use BuildsDocumentLignes;

    public function __construct(private readonly NumeroService $numeros) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Facture
    {
        if (! empty($data['devis_id'])) {
            $devis = Devis::query()->where('user_id', $user->id)->find((int) $data['devis_id']);

            if (! $devis) {
                throw ValidationException::withMessages([
                    'devis_id' => ['Le devis sélectionné est introuvable ou ne vous appartient pas.'],
                ]);
            }

            return $this->convertir($devis, $user, $data);
        }

        $client = $this->resolveClient($user, (int) $data['client_id']);
        [$lignes, $total] = $this->buildLignes($data['details'], $user);

        $this->ensureEcheance($data['date_emission'], $data['date_echeance']);

        return DB::transaction(function () use ($user, $data, $client, $lignes, $total) {
            $facture = $this->numeros->withFactureNumero(function (string $numero) use ($user, $data, $client, $total) {
                return Facture::create([
                    ...$this->snapshotClient($client),
                    'user_id' => $user->id,
                    'client_id' => $client->id,
                    'devis_id' => null,
                    'numero' => $numero,
                    'date_emission' => $data['date_emission'],
                    'date_echeance' => $data['date_echeance'],
                    'montant' => $total,
                    'statut' => Statuts::FACTURE_EN_ATTENTE,
                ]);
            });

            $facture->details()->createMany($lignes);

            return $facture->load(['client', 'details', 'paiements'])->loadSum('paiements', 'montant');
        });
    }

    /**
     * Conversion d'un devis accepté en facture.
     *
     * @param  array<string, mixed>  $data
     */
    public function convertir(Devis $devis, User $user, array $data = []): Facture
    {
        if ((int) $devis->user_id !== (int) $user->id) {
            abort(403, "Vous n'avez pas accès à ce devis.");
        }

        if ($devis->statut !== Statuts::DEVIS_ACCEPTE) {
            throw ValidationException::withMessages([
                'devis' => ['Seul un devis au statut "Accepté" peut être converti en facture.'],
            ]);
        }

        if (Facture::query()->where('devis_id', $devis->id)->exists()) {
            throw ValidationException::withMessages([
                'devis' => ['Ce devis a déjà été converti en facture.'],
            ]);
        }

        $client = $this->resolveClient($user, (int) $devis->client_id);

        $dateEmission = $data['date_emission'] ?? Carbon::today()->toDateString();
        $dateEcheance = $data['date_echeance'] ?? Carbon::parse($dateEmission)->addDays(30)->toDateString();

        $this->ensureEcheance($dateEmission, $dateEcheance);

        $devis->loadMissing('details');
        $lignes = $devis->details->map(fn ($detail) => [
            'produit_id' => $detail->produit_id,
            'nom' => $detail->nom,
            'reference' => $detail->reference,
            'marque' => $detail->marque,
            'processeur' => $detail->processeur,
            'ram' => $detail->ram,
            'stockage' => $detail->stockage,
            'carte_graphique' => $detail->carte_graphique,
            'taille_ecran' => $detail->taille_ecran,
            'prix_catalogue' => $detail->prix_catalogue,
            'prix_unitaire' => $detail->prix_unitaire,
            'quantite' => $detail->quantite,
        ])->all();

        return DB::transaction(function () use ($user, $devis, $client, $lignes, $dateEmission, $dateEcheance) {
            // Verrou pessimiste : évite une double conversion concurrente.
            $devis = Devis::query()->whereKey($devis->id)->lockForUpdate()->firstOrFail();

            if (Facture::query()->where('devis_id', $devis->id)->exists()) {
                throw ValidationException::withMessages([
                    'devis' => ['Ce devis a déjà été converti en facture.'],
                ]);
            }

            $facture = $this->numeros->withFactureNumero(function (string $numero) use ($user, $devis, $client, $dateEmission, $dateEcheance) {
                return Facture::create([
                    ...$this->snapshotClient($client),
                    'user_id' => $user->id,
                    'client_id' => $client->id,
                    'devis_id' => $devis->id,
                    'numero' => $numero,
                    'date_emission' => $dateEmission,
                    'date_echeance' => $dateEcheance,
                    'montant' => Money::of($devis->montant),
                    'statut' => Statuts::FACTURE_EN_ATTENTE,
                ]);
            });

            $facture->details()->createMany($lignes);

            $devis->update(['statut' => Statuts::DEVIS_CONVERTI]);

            return $facture->load(['client', 'details', 'paiements', 'devis'])
                ->loadSum('paiements', 'montant');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Facture $facture, User $user, array $data): Facture
    {
        $this->ensureModifiable($facture);

        $client = array_key_exists('client_id', $data)
            ? $this->resolveClient($user, (int) $data['client_id'])
            : $facture->client;

        $dateEmission = $data['date_emission'] ?? $facture->date_emission->toDateString();
        $dateEcheance = $data['date_echeance'] ?? $facture->date_echeance->toDateString();

        $this->ensureEcheance($dateEmission, $dateEcheance);

        [$lignes, $total] = array_key_exists('details', $data)
            ? $this->buildLignes($data['details'], $user)
            : [null, Money::of($facture->montant)];

        return DB::transaction(function () use ($facture, $client, $dateEmission, $dateEcheance, $lignes, $total) {
            $facture->update([
                ...$this->snapshotClient($client),
                'client_id' => $client->id,
                'date_emission' => $dateEmission,
                'date_echeance' => $dateEcheance,
                'montant' => $total,
            ]);

            if ($lignes !== null) {
                $facture->details()->delete();
                $facture->details()->createMany($lignes);
            }

            return $facture->fresh(['client', 'details', 'paiements', 'devis'])
                ->loadSum('paiements', 'montant');
        });
    }

    public function changerStatut(Facture $facture, string $statut): Facture
    {
        if (! in_array($statut, [Statuts::FACTURE_ANNULEE, Statuts::FACTURE_EN_ATTENTE], true)) {
            throw ValidationException::withMessages([
                'statut' => [
                    'Les statuts "Payée" et "Partiellement payée" sont calculés automatiquement à partir des paiements.',
                ],
            ]);
        }

        $aDesPaiements = $facture->paiements()->exists();

        if ($statut === Statuts::FACTURE_ANNULEE) {
            if ($facture->statut === Statuts::FACTURE_ANNULEE) {
                throw ValidationException::withMessages([
                    'statut' => ['Cette facture est déjà annulée.'],
                ]);
            }

            if ($aDesPaiements) {
                throw ValidationException::withMessages([
                    'statut' => ['Une facture comportant des paiements ne peut pas être annulée.'],
                ]);
            }

            $facture->update(['statut' => Statuts::FACTURE_ANNULEE]);

            return $facture->load(['client', 'details', 'paiements'])->loadSum('paiements', 'montant');
        }

        // Retour à "En attente" : uniquement depuis une facture annulée sans paiement.
        if ($facture->statut !== Statuts::FACTURE_ANNULEE) {
            throw ValidationException::withMessages([
                'statut' => ['Seule une facture annulée peut être réactivée.'],
            ]);
        }

        if ($aDesPaiements) {
            throw ValidationException::withMessages([
                'statut' => ['Cette facture comporte des paiements, elle ne peut pas être réactivée.'],
            ]);
        }

        $facture->update(['statut' => Statuts::FACTURE_EN_ATTENTE]);

        return $facture->load(['client', 'details', 'paiements'])->loadSum('paiements', 'montant');
    }

    public function ensureModifiable(Facture $facture): void
    {
        if ($facture->statut !== Statuts::FACTURE_EN_ATTENTE) {
            throw ValidationException::withMessages([
                'facture' => ['Seule une facture au statut "En attente" peut être modifiée.'],
            ]);
        }

        if ($facture->paiements()->exists()) {
            throw ValidationException::withMessages([
                'facture' => ['Une facture comportant des paiements ne peut plus être modifiée.'],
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

    private function ensureEcheance(string $dateEmission, string $dateEcheance): void
    {
        if (Carbon::parse($dateEcheance)->lt(Carbon::parse($dateEmission))) {
            throw ValidationException::withMessages([
                'date_echeance' => ["La date d'échéance ne peut pas être antérieure à la date d'émission."],
            ]);
        }
    }

    /**
     * Photo des informations client au moment de la facturation.
     *
     * @return array<string, mixed>
     */
    private function snapshotClient(Client $client): array
    {
        return [
            'client_nom' => $client->nom,
            'client_prenom' => $client->prenom,
            'client_entreprise' => $client->entreprise,
            'client_email' => $client->email,
            'client_telephone' => $client->telephone,
            'client_adresse' => $client->adresse,
        ];
    }
}
