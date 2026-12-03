<?php

namespace App\Http\Requests\Devis;

use App\Models\Devis;
use Illuminate\Foundation\Http\FormRequest;

class ConvertDevisRequest extends FormRequest
{
    public function authorize(): bool
    {
        $devis = $this->route('devis');

        return $this->user()?->role === 'gestionnaire'
            && $devis instanceof Devis
            && (int) $devis->user_id === (int) $this->user()->id;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'date_emission' => ['nullable', 'date'],
            'date_echeance' => ['nullable', 'date'],
        ];
    }
}


