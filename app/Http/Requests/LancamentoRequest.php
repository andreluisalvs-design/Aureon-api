<?php

namespace App\Http\Requests;

use App\Models\Fornecedor;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LancamentoRequest extends RequisicaoEmpresa
{
    /** Linhas e débitos do demonstrativo que podem vir vazios (valem zero). */
    private const OPCIONAIS = [
        'litros_excesso', 'preco_excesso', 'litros_acido', 'preco_acido',
        'creditos', 'funrural', 'frete', 'fornecimentos', 'descontos',
    ];

    protected function prepareForValidation(): void
    {
        $this->textosOpcionais(['observacoes']);
        $this->merge(collect(self::OPCIONAIS)
            ->mapWithKeys(fn (string $campo) => [$campo => $this->input($campo) ?? 0])
            ->all());
    }

    public function rules(): array
    {
        return [
            'fornecedor_id' => [
                'required', 'uuid',
                // Lançamento de leite só vincula pessoa do tipo produtor.
                Rule::exists('fornecedores', 'id')->where('empresa_id', $this->empresa()->id)->where('tipo', Fornecedor::PRODUTOR),
                // Produtor inativo não recebe lançamento novo; os antigos continuam editáveis.
                function (string $atributo, mixed $valor, \Closure $falhar) {
                    if (! $this->route('lancamento') && is_string($valor) && Str::isUuid($valor) && Fornecedor::whereKey($valor)->where('ativo', false)->exists()) {
                        $falhar('Este produtor está inativo. Reative-o no cadastro de pessoas para lançar.');
                    }
                },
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
            'litros_excesso' => ['numeric', 'min:0', 'max:99999999999', 'decimal:0,3'],
            'preco_excesso' => ['numeric', 'min:0', 'max:99999999', 'decimal:0,4'],
            'litros_acido' => ['numeric', 'min:0', 'max:99999999999', 'decimal:0,3'],
            'preco_acido' => ['numeric', 'min:0', 'max:99999999', 'decimal:0,4'],
            'creditos' => ['numeric', 'min:0', 'max:999999999999', 'decimal:0,2'],
            'funrural' => ['numeric', 'min:0', 'max:999999999999', 'decimal:0,2'],
            'frete' => ['numeric', 'min:0', 'max:999999999999', 'decimal:0,2'],
            // Preenchido = frete por litro entregue; a API calcula o valor do frete.
            'frete_por_litro' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,4'],
            'fornecimentos' => ['numeric', 'min:0', 'max:999999999999', 'decimal:0,2'],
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
