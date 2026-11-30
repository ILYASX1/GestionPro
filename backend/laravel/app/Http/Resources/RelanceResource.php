<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Relance */
class RelanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'facture_id' => $this->facture_id,
            'date_relance' => $this->date_relance?->toDateString(),
            'statut' => $this->statut,
            'facture' => $this->whenLoaded(
                'facture',
                fn () => $this->facture ? [
                    'id' => $this->facture->id,
                    'numero' => $this->facture->numero,
                    'montant' => $this->facture->montant,
                    'statut' => $this->facture->statut,
                    'date_echeance' => $this->facture->date_echeance?->toDateString(),
                    'client_id' => $this->facture->client_id,
                    'client' => $this->facture->relationLoaded('client')
                        ? new ClientResource($this->facture->client)
                        : null,
                ] : null
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
