<?php

namespace App\Services;

use App\Models\Facture;
use App\Models\Notification;
use App\Models\Paiement;
use App\Support\Money;
use App\Support\Statuts;

class NotificationGenerationService
{
    public function paiementRecu(Paiement $paiement): bool
    {
        $facture = $paiement->facture;

        if (! $facture) {
            return false;
        }

        return $this->creer(
            $facture,
            'paiement_recu',
            'Paiement reçu',
            'Un paiement de '.Money::of($paiement->montant).' a été enregistré pour la facture '.$facture->numero.'.',
            'paiement-recu:'.$paiement->id,
        );
    }

    public function facturePayee(Facture $facture): bool
    {
        return $this->creer(
            $facture,
            'facture_payee',
            'Facture payée',
            'La facture '.$facture->numero.' est maintenant entièrement payée.',
            'facture-payee:'.$facture->id,
        );
    }

    public function genererEcheances(): int
    {
        $today = today();
        $created = 0;

        Facture::query()
            ->whereNotIn('statut', [Statuts::FACTURE_ANNULEE, Statuts::FACTURE_PAYEE])
            ->whereDate('date_echeance', '<=', $today->copy()->addDays(7))
            ->chunkById(100, function ($factures) use (&$created, $today): void {
                foreach ($factures as $facture) {
                    if ($facture->date_echeance->lt($today)) {
                        $created += (int) $this->creer($facture, 'facture_en_retard', 'Facture en retard', 'La facture '.$facture->numero.' est échue depuis le '.$facture->date_echeance->toDateString().'.', 'facture-en-retard:'.$facture->id.':'.$facture->date_echeance->toDateString());

                        continue;
                    }

                    $created += (int) $this->creer($facture, 'echeance_proche', 'Échéance de facture proche', 'La facture '.$facture->numero.' arrive à échéance le '.$facture->date_echeance->toDateString().'.', 'echeance-proche:'.$facture->id.':'.$facture->date_echeance->toDateString());
                }
            });

        return $created;
    }

    private function creer(Facture $facture, string $type, string $titre, string $message, string $deduplicationKey): bool
    {
        return Notification::query()->insertOrIgnore([
            'user_id' => $facture->user_id,
            'client_id' => $facture->client_id,
            'facture_id' => $facture->id,
            'type' => $type,
            'deduplication_key' => $deduplicationKey,
            'titre' => $titre,
            'message' => $message,
            'lue' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }
}
