<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class FornecedorRequest extends RequisicaoEmpresa
{
    public function authorize(): bool
    {
        return ! $this->has('dados_bancarios') || Gate::allows('administrar', $this->empresa());
    }

    protected function prepareForValidation(): void
    {
        $this->textosOpcionais(['linha', 'telefone', 'observacoes']);

        if (is_string($this->input('dados_bancarios'))) {
            $this->textosOpcionais(['dados_bancarios']);
        }
    }

    public function rules(): array
    {
        return [
            'codigo' => [
                'required', 'string', 'max:20',
                Rule::unique('fornecedores')
                    ->where('empresa_id', $this->empresa()->id)
                    ->ignore($this->route('fornecedor')),
            ],
            'nome' => ['required', 'string', 'max:255'],
            'linha' => ['nullable', 'string', 'max:255'],
            'telefone' => ['nullable', 'string', 'max:30'],
            'preco_litro' => ['required', 'numeric', 'min:0', 'max:99999999', 'decimal:0,4'],
            'dados_bancarios' => ['nullable', 'string', 'max:2000'],
            'ativo' => ['required', 'boolean'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['codigo.unique' => 'Já existe um fornecedor com este código.'];
    }
}
