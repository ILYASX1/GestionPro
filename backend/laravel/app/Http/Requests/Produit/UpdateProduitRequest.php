<?php

namespace App\Http\Requests\Produit;

use App\Models\Produit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProduitRequest extends FormRequest
{
    public function authorize(): bool
    {
        $produit = $this->route('produit');

        return $produit instanceof Produit
            && (int) $produit->user_id === (int) $this->user()->id;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Produit $produit */
        $produit = $this->route('produit');

        return [
            'reference' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('produits', 'reference')
                    ->where(fn ($query) => $query->where('user_id', $this->user()->id))
                    ->ignore($produit->id),
            ],
            'nom' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'marque' => ['sometimes', 'nullable', 'string', 'max:100'],
            'processeur' => ['sometimes', 'nullable', 'string', 'max:100'],
            'ram' => ['sometimes', 'nullable', 'string', 'max:50'],
            'stockage' => ['sometimes', 'nullable', 'string', 'max:100'],
            'carte_graphique' => ['sometimes', 'nullable', 'string', 'max:100'],
            'taille_ecran' => ['sometimes', 'nullable', 'string', 'max:50'],
            'prix_unitaire' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999999'],
        ];
    }
}
