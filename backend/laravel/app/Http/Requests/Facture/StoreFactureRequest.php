<?php

namespace App\Http\Requests\Facture;

use App\Http\Requests\Concerns\DocumentLigneRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreFactureRequest extends FormRequest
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
        $rules = $this->documentLigneRules('required');
        $rules['details'] = ['required_without:devis_id', 'array', 'min:1'];

        return [
            'client_id' => ['required_without:devis_id', 'integer', 'min:1'],
            'devis_id' => ['nullable', 'integer', 'min:1'],
            'date_emission' => ['required_without:devis_id', 'date'],
            'date_echeance' => ['required_without:devis_id', 'date'],
            ...$rules,
        ];
    }
}
