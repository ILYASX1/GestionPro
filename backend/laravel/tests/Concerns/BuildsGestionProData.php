<?php

namespace Tests\Concerns;

use App\Models\Client;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Paiement;
use App\Models\Produit;
use App\Models\User;
use App\Support\Money;

trait BuildsGestionProData
{
    protected function makeUser(string $role = 'gestionnaire', array $attributes = []): User
    {
        return User::create([
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'password',
            'role' => $role,
            ...$attributes,
        ]);
    }

    protected function makeClient(User $user, array $attributes = []): Client
    {
        return Client::create([
            'user_id' => $user->id,
            'nom' => 'Dupont',
            'prenom' => 'Jean',
            'entreprise' => 'GestionPro SARL',
            'email' => 'jean.dupont@example.com',
            'telephone' => '0612345678',
            'adresse' => '1 rue de la Paix, Paris',
            ...$attributes,
        ]);
    }

    protected function makeProduit(User $user, array $attributes = []): Produit
    {
        return Produit::create([
            'user_id' => $user->id,
            'reference' => 'REF-'.fake()->unique()->numerify('#####'),
            'nom' => 'Ordinateur portable',
            'description' => 'Portable de test',
            'marque' => 'Dell',
            'processeur' => 'Intel Core i5',
            'ram' => '16 Go',
            'stockage' => '512 Go SSD',
            'carte_graphique' => 'Intel Iris',
            'taille_ecran' => '15.6"',
            'prix_unitaire' => 1000.00,
            ...$attributes,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $details
     * @param  array<string, mixed>  $attributes
     */
    protected function makeDevis(User $user, Client $client, array $details = [], array $attributes = []): Devis
    {
        if ($details === []) {
            $details = [[
                'nom' => 'Prestation',
                'prix_catalogue' => 500.00,
                'prix_unitaire' => 500.00,
                'quantite' => 2,
            ]];
        }

        $montant = '0.00';

        foreach ($details as $detail) {
            $montant = Money::add(
                $montant,
                Money::mul(Money::of($detail['prix_unitaire']), (int) $detail['quantite'])
            );
        }

        $devis = Devis::create([
            'user_id' => $user->id,
            'client_id' => $client->id,
            'numero' => 'DEV-TEST-'.fake()->unique()->numerify('#####'),
            'date' => now()->toDateString(),
            'montant' => $montant,
            'statut' => 'En attente',
            ...$attributes,
        ]);

        $devis->details()->createMany($details);

        return $devis;
    }

    /**
     * @param  array<int, array<string, mixed>>  $details
     * @param  array<string, mixed>  $attributes
     */
    protected function makeFacture(User $user, Client $client, array $details = [], array $attributes = []): Facture
    {
        if ($details === []) {
            $details = [[
                'nom' => 'Prestation',
                'prix_catalogue' => 500.00,
                'prix_unitaire' => 500.00,
                'quantite' => 2,
            ]];
        }

        $montant = '0.00';

        foreach ($details as $detail) {
            $montant = Money::add(
                $montant,
                Money::mul(Money::of($detail['prix_unitaire']), (int) $detail['quantite'])
            );
        }

        $facture = Facture::create([
            'user_id' => $user->id,
            'client_id' => $client->id,
            'devis_id' => null,
            'numero' => 'FAC-TEST-'.fake()->unique()->numerify('#####'),
            'date_emission' => now()->toDateString(),
            'date_echeance' => now()->addDays(30)->toDateString(),
            'montant' => $montant,
            'statut' => 'En attente',
            'client_nom' => $client->nom,
            'client_prenom' => $client->prenom,
            'client_entreprise' => $client->entreprise,
            'client_email' => $client->email,
            'client_telephone' => $client->telephone,
            'client_adresse' => $client->adresse,
            ...$attributes,
        ]);

        $facture->details()->createMany($details);

        return $facture;
    }

    protected function makePaiement(Facture $facture, float $montant): Paiement
    {
        return Paiement::create([
            'facture_id' => $facture->id,
            'montant' => $montant,
            'date' => now()->toDateString(),
            'mode' => 'Virement',
        ]);
    }
}
