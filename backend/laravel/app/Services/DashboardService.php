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

        $facturesActives = Facture::query()
            ->where('user_id', $userId)
            ->whereNotIn('statut', [Statuts::FACTURE_ANNULEE, Statuts::FACTURE_PAYEE])
            ->withSum('paiements', 'montant')
            ->get(['id', 'montant', 'statut', 'date_emission', 'date_echeance']);

        $impaye = '0.00';

        foreach ($facturesActives as $facture) {
            $reste = Money::sub(Money::of($facture->montant), Money::of($facture->paiements_sum_montant ?? 0));

            if (Money::gt($reste, '0.00')) {
                $impaye = Money::add($impaye, $reste);
            }
        }

        // Somme en chaînes (bcmath) : l'agrégat SQL renvoie un flottant sur
        // certains pilotes, ce qui réintroduirait une conversion flottante.
        $encaisse = Money::sum(
            Paiement::query()
                ->whereHas('facture', function ($query) use ($userId) {
                    $query->where('user_id', $userId)
                        ->where('statut', '!=', Statuts::FACTURE_ANNULEE);
                })
                ->pluck('montant')
        );

        $recentes = Facture::query()
            ->where('user_id', $userId)
            ->with('client')
            ->withSum('paiements', 'montant')
            ->orderByDesc('date_emission')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $paiementsRecents = Paiement::query()
            ->whereHas('facture', fn ($query) => $query->where('user_id', $userId))
            ->with(['facture:id,numero,client_id,user_id'])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return [
            'total_clients' => Client::query()->where('user_id', $userId)->count(),
            'total_produits' => Produit::query()->where('user_id', $userId)->count(),
            'total_devis' => Devis::query()->where('user_id', $userId)->count(),
            'total_factures' => Facture::query()->where('user_id', $userId)->count(),
            'total_encaisse' => $encaisse,
            'total_impaye' => $impaye,
            'factures_payees' => Facture::query()->where('user_id', $userId)
                ->where('statut', Statuts::FACTURE_PAYEE)->count(),
            'factures_non_payees' => Facture::query()->where('user_id', $userId)
                ->where('statut', Statuts::FACTURE_EN_ATTENTE)->count(),
            'factures_partiellement_payees' => Facture::query()->where('user_id', $userId)
                ->where('statut', Statuts::FACTURE_PARTIELLE)->count(),
            'factures_annulees' => Facture::query()->where('user_id', $userId)
                ->where('statut', Statuts::FACTURE_ANNULEE)->count(),
            'devis_en_attente' => Devis::query()->where('user_id', $userId)
                ->where('statut', Statuts::DEVIS_EN_ATTENTE)->count(),
            'notifications_non_lues' => $user->notifications()->where('lue', false)->count(),
            'recent_factures' => $recentes,
            'recent_paiements' => $paiementsRecents,
        ];
    }
}
