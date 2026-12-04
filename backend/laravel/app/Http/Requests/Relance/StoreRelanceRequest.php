<?php

namespace App\Http\Requests\Relance;

use App\Support\Statuts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRelanceRequest extends FormRequest
{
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
            'facture_id' => ['required', 'integer', 'min:1'],
            'date_relance' => ['required', 'date'],
            'statut' => ['nullable', Rule::in(Statuts::relances())],
        ];
    }
}


