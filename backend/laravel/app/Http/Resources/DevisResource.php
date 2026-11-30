<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Devis */
class DevisResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'numero' => $this->numero,
            'date' => $this->date?->toDateString(),
            'montant' => $this->montant,
            'statut' => $this->statut,
            'client_id' => $this->client_id,
            'client' => new ClientResource($this->whenLoaded('client')),
            'details' => DevisDetailResource::collection($this->whenLoaded('details')),
            'facture' => $this->whenLoaded(
                'facture',
                fn () => $this->facture ? new FactureResource($this->facture) : null
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
