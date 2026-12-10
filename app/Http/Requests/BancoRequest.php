<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BancoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $digitos = preg_replace('/\D/', '', (string) $this->input('codigo'));

        $this->merge([
            'codigo' => $digitos === '' ? null : str_pad($digitos, 3, '0', STR_PAD_LEFT),
            'nome' => is_string($this->input('nome')) ? trim($this->input('nome')) : $this->input('nome'),
        ]);
    }

    public function rules(): array
    {
        return [
            'codigo' => ['required', 'regex:/^\d{3}$/', Rule::unique('bancos')->ignore($this->route('banco'))],
            'nome' => ['required', 'string', 'max:255'],
            'ativo' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'codigo.regex' => 'O código do banco deve ter 3 dígitos.',
            'codigo.unique' => 'Já existe um banco com este código.',
        ];
    }
}
