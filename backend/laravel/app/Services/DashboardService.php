<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Paiement;
use App\Models\Produit;
use App\Models\User;
use App\Support\Money;
use App\Support\Statuts;

/**
 * Statistiques du tableau de bord, strictement limitées aux données
 * de l'utilisateur authentifié.
 */
class DashboardService
{
    /**
     * @return array<string, mixed>
     */

    public function pour(User $user): array
    {
        $userId = $user->id;
        $isAdmin = $user->role === 'administrateur';

        // Admin: all records. Manager: only their own records.
        $facturesQuery = fn () => Facture::query()
            ->when(!$isAdmin, fn ($query) => $query->where('user_id', $userId));

        $clientsQuery = fn () => Client::query()
            ->when(!$isAdmin, fn ($query) => $query->where('user_id', $userId));

        $produitsQuery = fn () => Produit::query()
            ->when(!$isAdmin, fn ($query) => $query->where('user_id', $userId));

        $devisQuery = fn () => Devis::query()
            ->when(!$isAdmin, fn ($query) => $query->where('user_id', $userId));

        $facturesActives = $facturesQuery()
            ->whereNotIn('statut', [
                Statuts::FACTURE_ANNULEE,
                Statuts::FACTURE_PAYEE
            ])
            ->withSum('paiements', 'montant')
            ->get(['id', 'montant', 'statut', 'date_emission', 'date_echeance']);

        $impaye = '0.00';

        foreach ($facturesActives as $facture) {
            $reste = Money::sub(
                Money::of($facture->montant),
                Money::of($facture->paiements_sum_montant ?? 0)
            );

            if (Money::gt($reste, '0.00')) {
                $impaye = Money::add($impaye, $reste);
            }
        }

        $encaisse = Money::sum(
            Paiement::query()
                ->whereHas('facture', function ($query) use ($userId, $isAdmin) {
                    $query->where('statut', '!=', Statuts::FACTURE_ANNULEE)
                        ->when(!$isAdmin, fn ($q) => $q->where('user_id', $userId));
                })
                ->pluck('montant')
        );

        $recentes = $facturesQuery()
            ->with('client')
            ->withSum('paiements', 'montant')
            ->orderByDesc('date_emission')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $paiementsRecents = Paiement::query()
            ->whereHas('facture', function ($query) use ($userId, $isAdmin) {
                $query->when(!$isAdmin, fn ($q) => $q->where('user_id', $userId));
            })
            ->with(['facture:id,numero,client_id,user_id'])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return [
            'total_clients' => $clientsQuery()->count(),
            'total_produits' => $produitsQuery()->count(),
            'total_devis' => $devisQuery()->count(),
            'total_factures' => $facturesQuery()->count(),
            'total_encaisse' => $encaisse,
            'total_impaye' => $impaye,

            'factures_payees' => $facturesQuery()
                ->where('statut', Statuts::FACTURE_PAYEE)->count(),

            'factures_non_payees' => $facturesQuery()
                ->where('statut', Statuts::FACTURE_EN_ATTENTE)->count(),

            'factures_partiellement_payees' => $facturesQuery()
                ->where('statut', Statuts::FACTURE_PARTIELLE)->count(),

            'factures_annulees' => $facturesQuery()
                ->where('statut', Statuts::FACTURE_ANNULEE)->count(),

            'devis_en_attente' => $devisQuery()
                ->where('statut', Statuts::DEVIS_EN_ATTENTE)->count(),

            // Notifications remain private to the authenticated user.
            'notifications_non_lues' => $user->notifications()
                ->where('lue', false)->count(),

            'recent_factures' => $recentes,
            'recent_paiements' => $paiementsRecents,
        ];
    }

}
