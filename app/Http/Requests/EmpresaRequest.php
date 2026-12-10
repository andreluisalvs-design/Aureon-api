<?php

namespace App\Http\Requests;

use App\Rules\Cnpj;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Cadastro de empresas. A autorização (somente master) fica na rota. */
class EmpresaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $cnpj = preg_replace('/\D/', '', (string) $this->input('cnpj'));

        $this->merge([
            'nome' => is_string($this->input('nome')) ? trim($this->input('nome')) : $this->input('nome'),
            'razao_social' => filled($this->input('razao_social')) ? trim((string) $this->input('razao_social')) : null,
            'cnpj' => $cnpj === '' ? null : $cnpj,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:255'],
            'razao_social' => ['nullable', 'string', 'max:255'],
            'cnpj' => ['nullable', new Cnpj, Rule::unique('empresas')->ignore($this->route('empresa'))],
            'ativa' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['cnpj.unique' => 'Já existe uma empresa com este CNPJ.'];
    }
}
