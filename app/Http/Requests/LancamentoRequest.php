<?php

namespace App\Http\Requests;

use App\Models\Fornecedor;
use Illuminate\Validation\Rule;

class LancamentoRequest extends RequisicaoEmpresa
{
    protected function prepareForValidation(): void
    {
        $this->textosOpcionais(['observacoes']);
        $this->merge([
            'creditos' => $this->input('creditos') ?? 0,
            'descontos' => $this->input('descontos') ?? 0,
        ]);
    }

    public function rules(): array
    {
        return [
            'fornecedor_id' => [
                'required', 'uuid',
                // Lançamento de leite só vincula pessoa do tipo produtor.
                Rule::exists('fornecedores', 'id')->where('empresa_id', $this->empresa()->id)->where('tipo', Fornecedor::PRODUTOR),
                Rule::unique('lancamentos')
                    ->where('periodo_inicio', $this->input('periodo_inicio'))
                    ->where('periodo_fim', $this->input('periodo_fim'))
                    ->ignore($this->route('lancamento')),
            ],
            'periodo_inicio' => ['required', 'date_format:Y-m-d'],
            'centro_custo_id' => ['nullable', 'uuid'],
            'periodo_fim' => ['required', 'date_format:Y-m-d', 'after_or_equal:periodo_inicio'],
            'quantidade_litros' => ['required', 'numeric', 'min:0', 'max:99999999999', 'decimal:0,3'],
            'preco_litro' => ['required', 'numeric', 'min:0', 'max:99999999', 'decimal:0,4'],
            'creditos' => ['numeric', 'min:0', 'max:999999999999', 'decimal:0,2'],
            'descontos' => ['numeric', 'min:0', 'max:999999999999', 'decimal:0,2'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'fornecedor_id.unique' => 'Já existe um lançamento para este fornecedor e período.',
            'fornecedor_id.exists' => 'Selecione um produtor de leite cadastrado nesta empresa.',
            'periodo_fim.after_or_equal' => 'Verifique o período informado.',
        ];
    }
}
