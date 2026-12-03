<?php

namespace App\Http\Requests\Client;

use App\Models\Client;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        $client = $this->route('client');

        return $client instanceof Client
            && (
                $this->user()->role === 'administrateur'
                || (int) $client->user_id === (int) $this->user()->id
            );
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $rules = [
            'nom' => ['sometimes', 'required', 'string', 'max:100'],
            'prenom' => ['sometimes', 'required', 'string', 'max:100'],
            'entreprise' => ['sometimes', 'nullable', 'string', 'max:150'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'telephone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'adresse' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];

        if ($this->user()->role === 'administrateur') {
            $rules['user_id'] = [   
                'sometimes',
                'required',
                Rule::exists('users', 'id')->where(function ($query) {
                    $query->where('role', 'gestionnaire')
                        ->whereNull('deleted_at');
                }),
            ];
        }

        return $rules;
    }
}
