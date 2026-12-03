<?php

namespace App\Http\Requests\Produit;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProduitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'administrateur';
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reference' => [
                'required',
                'string',
                'max:50',
                Rule::unique('produits', 'reference')
                    ->where(fn($query) => $query->where('user_id', $this->user()->id)),
            ],
            'nom' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'marque' => ['nullable', 'string', 'max:100'],
            'processeur' => ['nullable', 'string', 'max:100'],
            'ram' => ['nullable', 'string', 'max:50'],
            'stockage' => ['nullable', 'string', 'max:100'],
            'carte_graphique' => ['nullable', 'string', 'max:100'],
            'taille_ecran' => ['nullable', 'string', 'max:50'],
            'prix_unitaire' => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reference.unique' => 'Vous avez déjà un produit avec cette référence.',
        ];
    }
}
