<?php

namespace App\Services\Concerns;

use App\Models\Produit;
use App\Models\User;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

/**
 * Construit les lignes d'un document (devis ou facture) à partir de la
 * payload reçue, en recalculant systématiquement les prix côté serveur.
 *
 * Les prix et informations produits ne sont jamais repris tels quels depuis
 * le client : seul le prix_unitaire (remise éventuelle) peut être imposé.
 */
trait BuildsDocumentLignes
{
    /**
     * @param  array<int, array<string, mixed>>  $lignes
     * @return array{0: array<int, array<string, mixed>>, 1: string}
     */
    protected function buildLignes(array $lignes, User $user): array
    {
        $produitIds = collect($lignes)
            ->pluck('produit_id')
            ->filter()
            ->unique()
            ->values();

        $produits = Produit::query()
            ->where('user_id', $user->id)
            ->whereIn('id', $produitIds)
            ->get()
            ->keyBy('id');

        $rows = [];
        $total = '0.00';

        foreach (array_values($lignes) as $index => $ligne) {
            $produitId = $ligne['produit_id'] ?? null;
            $produit = $produitId ? $produits->get((int) $produitId) : null;

            if ($produitId && ! $produit) {
                throw ValidationException::withMessages([
                    "details.$index.produit_id" => [
                        'Le produit sélectionné est introuvable ou ne vous appartient pas.',
                    ],
                ]);
            }

            $quantite = (int) ($ligne['quantite'] ?? 0);

            if ($quantite < 1) {
                throw ValidationException::withMessages([
                    "details.$index.quantite" => ['La quantité doit être au moins égale à 1.'],
                ]);
            }

            $nom = trim((string) ($ligne['nom'] ?? ($produit->nom ?? '')));

            if ($nom === '') {
                throw ValidationException::withMessages([
                    "details.$index.nom" => ['Le libellé de la ligne est obligatoire.'],
                ]);
            }

            $prixUnitaireSaisi = $ligne['prix_unitaire'] ?? null;

            if ($prixUnitaireSaisi !== null && $prixUnitaireSaisi !== '') {
                $prixUnitaire = Money::of($prixUnitaireSaisi);
            } elseif ($produit) {
                $prixUnitaire = Money::of($produit->prix_unitaire);
            } else {
                throw ValidationException::withMessages([
                    "details.$index.prix_unitaire" => ['Le prix unitaire est obligatoire.'],
                ]);
            }

            $prixCatalogue = $produit
                ? Money::of($produit->prix_unitaire)
                : Money::of($ligne['prix_catalogue'] ?? $prixUnitaire);

            $total = Money::add($total, Money::mul($prixUnitaire, $quantite));

            $rows[] = [
                'produit_id' => $produit?->id,
                'nom' => mb_substr($nom, 0, 150),
                'reference' => $produit?->reference ?? ($ligne['reference'] ?? null),
                'marque' => $produit?->marque ?? ($ligne['marque'] ?? null),
                'processeur' => $produit?->processeur ?? ($ligne['processeur'] ?? null),
                'ram' => $produit?->ram ?? ($ligne['ram'] ?? null),
                'stockage' => $produit?->stockage ?? ($ligne['stockage'] ?? null),
                'carte_graphique' => $produit?->carte_graphique ?? ($ligne['carte_graphique'] ?? null),
                'taille_ecran' => $produit?->taille_ecran ?? ($ligne['taille_ecran'] ?? null),
                'prix_catalogue' => $prixCatalogue,
                'prix_unitaire' => $prixUnitaire,
                'quantite' => $quantite,
            ];
        }

        return [$rows, $total];
    }
}
