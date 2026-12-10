<?php

namespace App\Http\Requests;

use App\Models\CategoriaDespesa;
use Illuminate\Validation\Rule;

class CategoriaDespesaRequest extends RequisicaoEmpresa
{
    protected function prepareForValidation(): void
    {
        // Só categorias de fornecedor têm regra de abatimento.
        $this->merge([
            'nome' => is_string($this->input('nome')) ? trim($this->input('nome')) : $this->input('nome'),
            'regra_abatimento' => $this->input('tipo') === 'fornecedor'
                ? ($this->input('regra_abatimento') ?? 'nenhum')
                : 'nenhum',
        ]);
    }

    public function rules(): array
    {
        return [
            'nome' => [
                'required', 'string', 'max:120',
                Rule::unique('categorias_despesas')
                    ->where('empresa_id', $this->empresa()->id)
                    ->where('tipo', $this->input('tipo'))
                    ->ignore($this->route('categoria')),
            ],
            'tipo' => ['required', Rule::in(CategoriaDespesa::TIPOS)],
            'regra_abatimento' => ['required', Rule::in(CategoriaDespesa::REGRAS)],
            'ativo' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['nome.unique' => 'Já existe uma categoria com este nome e classificação.'];
    }
}
