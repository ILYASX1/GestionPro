<?php

namespace App\Http\Requests\Concerns;

trait DocumentLigneRules
{
    /**
     * @return array<string, array<int, string>>
     */
    protected function documentLigneRules(string $presence = 'required'): array
    {
        return [
            'details' => [$presence, 'array', 'min:1'],
            'details.*.produit_id' => ['nullable', 'integer', 'min:1'],
            'details.*.nom' => ['nullable', 'string', 'max:150'],
            'details.*.reference' => ['nullable', 'string', 'max:50'],
            'details.*.marque' => ['nullable', 'string', 'max:100'],
            'details.*.processeur' => ['nullable', 'string', 'max:100'],
            'details.*.ram' => ['nullable', 'string', 'max:50'],
            'details.*.stockage' => ['nullable', 'string', 'max:100'],
            'details.*.carte_graphique' => ['nullable', 'string', 'max:100'],
            'details.*.taille_ecran' => ['nullable', 'string', 'max:50'],
            'details.*.prix_catalogue' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'details.*.prix_unitaire' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'details.*.quantite' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
