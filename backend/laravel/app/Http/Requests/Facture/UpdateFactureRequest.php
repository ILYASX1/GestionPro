<?php

namespace App\Http\Requests\Facture;

use App\Http\Requests\Concerns\DocumentLigneRules;
use App\Models\Facture;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFactureRequest extends FormRequest
{
    use DocumentLigneRules;

    public function authorize(): bool
    {
        $facture = $this->route('facture');

        return $this->user()?->role === 'gestionnaire'
            && $facture instanceof Facture
            && (int) $facture->user_id === (int) $this->user()->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'date_emission' => ['sometimes', 'required', 'date'],
            'date_echeance' => ['sometimes', 'required', 'date'],
            ...$this->documentLigneRules('sometimes'),
        ];
    }
}
