<?php

namespace App\Services;

use App\Models\Facture;
use App\Models\Paiement;
use App\Models\User;
use App\Support\Money;
use App\Support\Statuts;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaiementService
{
    public function __construct(private readonly NotificationGenerationService $notifications) {}

    /**
     * Somme des paiements enregistrés pour une facture.
     */
    public function totalPaye(Facture $facture, ?int $ignorerPaiementId = null): string
    {
        $query = $facture->paiements()->select('montant');

        if ($ignorerPaiementId) {
            $query->whereKeyNot($ignorerPaiementId);
        }

        // Somme en chaînes de caractères : aucune conversion flottante.
        return Money::sum($query->pluck('montant'));
    }

    /**
     * Solde restant dû sur une facture.
     */
    public function montantRestant(Facture $facture, ?int $ignorerPaiementId = null): string
    {
        $restant = Money::sub(Money::of($facture->montant), $this->totalPaye($facture, $ignorerPaiementId));

        return Money::gt($restant, '0.00') ? $restant : '0.00';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Paiement
    {
        $montant = Money::of($data['montant']);
        $this->ensureMontantPositif($montant);

        return DB::transaction(function () use ($user, $data, $montant) {
            // Verrou pessimiste : deux paiements simultanés sur la même
            // facture sont sérialisés, le solde est recalculé sous verrou.
            $facture = $this->verrouillerFacture($user, (int) $data['facture_id']);

            $this->ensureFacturePayable($facture);
            $this->ensureMontantDansSolde($montant, $this->montantRestant($facture));
            $etaitPayee = $facture->statut === Statuts::FACTURE_PAYEE;

            $paiement = Paiement::create([
                'facture_id' => $facture->id,
                ...$this->normaliser($data),
                'montant' => $montant,
            ]);

            $this->recalculerStatut($facture);
            $this->notifications->paiementRecu($paiement->load('facture'));
            $this->gererFacturePayee($facture, $etaitPayee);

            return $paiement->load('facture');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Paiement $paiement, array $data): Paiement
    {
        $montant = Money::of($data['montant'] ?? $paiement->montant);
        $this->ensureMontantPositif($montant);

        return DB::transaction(function () use ($paiement, $data, $montant) {
            $facture = $this->verrouillerFactureParId($paiement->facture_id);

            $this->ensureFacturePayable($facture);
            $this->ensureMontantDansSolde(
                $montant,
                $this->montantRestant($facture, $paiement->id)
            );
            $etaitPayee = $facture->statut === Statuts::FACTURE_PAYEE;

            $paiement->update([
                ...$this->normaliser($data),
                'montant' => $montant,
            ]);

            $this->recalculerStatut($facture);
            $this->gererFacturePayee($facture, $etaitPayee);

            return $paiement->fresh('facture');
        });
    }

    public function delete(Paiement $paiement): void
    {
        DB::transaction(function () use ($paiement) {
            $facture = $this->verrouillerFactureParId($paiement->facture_id);

            $this->ensureFacturePayable($facture);

            $paiement->delete();

            $this->recalculerStatut($facture);
        });
    }

    /**
     * Recalcule le statut de paiement de la facture.
     * Une facture annulée conserve son statut.
     */
    public function recalculerStatut(Facture $facture): Facture
    {
        if ($facture->statut === Statuts::FACTURE_ANNULEE) {
            return $facture;
        }

        $paye = $this->totalPaye($facture);
        $montant = Money::of($facture->montant);

        if (Money::gt($paye, '0.00') && Money::gte($paye, $montant)) {
            $statut = Statuts::FACTURE_PAYEE;
        } elseif (Money::gt($paye, '0.00')) {
            $statut = Statuts::FACTURE_PARTIELLE;
        } else {
            $statut = Statuts::FACTURE_EN_ATTENTE;
        }

        if ($facture->statut !== $statut) {
            $facture->update(['statut' => $statut]);
        }

        return $facture;
    }

    /**
     * Récupère la facture de l'utilisateur en posant un verrou de ligne.
     */
    private function verrouillerFacture(User $user, int $factureId): Facture
    {
        $facture = Facture::query()
            ->where('user_id', $user->id)
            ->whereKey($factureId)
            ->lockForUpdate()
            ->first();

        if (! $facture) {
            throw ValidationException::withMessages([
                'facture_id' => ['La facture sélectionnée est introuvable ou ne vous appartient pas.'],
            ]);
        }

        return $facture;
    }

    private function verrouillerFactureParId(int $factureId): Facture
    {
        return Facture::query()
            ->whereKey($factureId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function ensureFacturePayable(Facture $facture): void
    {
        if ($facture->statut === Statuts::FACTURE_ANNULEE) {
            throw ValidationException::withMessages([
                'facture_id' => ['Une facture annulée ne peut pas recevoir de paiement.'],
            ]);
        }
    }

    private function ensureMontantPositif(string $montant): void
    {
        if (! Money::gt($montant, '0.00')) {
            throw ValidationException::withMessages([
                'montant' => ['Le montant du paiement doit être supérieur à zéro.'],
            ]);
        }
    }

    private function ensureMontantDansSolde(string $montant, string $restant): void
    {
        if (Money::gt($montant, $restant)) {
            throw ValidationException::withMessages([
                'montant' => ["Le montant dépasse le solde restant dû ($restant)."],
            ]);
        }
    }

    private function gererFacturePayee(Facture $facture, bool $etaitPayee): void
    {
        $facture->refresh();

        if (! $etaitPayee && $facture->statut === Statuts::FACTURE_PAYEE) {
            $facture->relances()
                ->where('statut', Statuts::RELANCE_EN_ATTENTE)
                ->update(['statut' => Statuts::RELANCE_ANNULEE]);

            $this->notifications->facturePayee($facture);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normaliser(array $data): array
    {
        return [
            'date' => $data['date'] ?? now()->toDateString(),
            'mode' => $data['mode'] ?? 'Espèces',
        ];
    }
}
