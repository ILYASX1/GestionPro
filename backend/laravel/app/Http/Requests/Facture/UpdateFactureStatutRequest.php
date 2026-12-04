<?php

namespace App\Http\Requests\Facture;

use App\Models\Facture;
use App\Support\Statuts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFactureStatutRequest extends FormRequest
{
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
            'statut' => ['required', Rule::in(Statuts::factures())],
        ];
    }
}
