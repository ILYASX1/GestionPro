<?php

namespace App\Http\Requests\Devis;

use App\Http\Requests\Concerns\DocumentLigneRules;
use App\Support\Statuts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDevisRequest extends FormRequest
{
    use DocumentLigneRules;

    public function authorize(): bool
    {
        return $this->user()?->role === 'gestionnaire';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date'],
            'statut' => ['nullable', Rule::in([Statuts::DEVIS_EN_ATTENTE, Statuts::DEVIS_ENVOYE])],
            ...$this->documentLigneRules('required'),
        ];
    }
}

