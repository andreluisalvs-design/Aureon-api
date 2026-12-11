<?php

namespace App\Http\Requests;

use App\Models\Despesa;
use Illuminate\Validation\Rule;

class DespesaRequest extends RequisicaoEmpresa
{
    protected function prepareForValidation(): void
    {
        $this->textosOpcionais(['beneficiario', 'observacoes', 'fornecedor_id', 'forma_pagamento_id', 'data_vencimento', 'data_pagamento']);
    }

    public function rules(): array
    {
        $empresaId = $this->empresa()->id;

        return [
            'categoria_id' => ['required', 'uuid', Rule::exists('categorias_despesas', 'id')->where('empresa_id', $empresaId)],
            'centro_custo_id' => ['nullable', 'uuid'],
            'fornecedor_id' => ['nullable', 'uuid', Rule::exists('fornecedores', 'id')->where('empresa_id', $empresaId)],
            'forma_pagamento_id' => ['nullable', 'uuid', Rule::exists('formas_pagamento', 'id')->where('empresa_id', $empresaId)],
            'descricao' => ['required', 'string', 'max:255'],
            'beneficiario' => ['nullable', 'string', 'max:255'],
            'data_competencia' => ['required', 'date_format:Y-m-d'],
            'data_vencimento' => ['nullable', 'date_format:Y-m-d'],
            'data_pagamento' => ['nullable', 'required_if:status,pago', 'date_format:Y-m-d'],
            'valor' => ['required', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'],
            'status' => ['required', Rule::in(Despesa::STATUS)],
            'abatimento_confirmado' => ['sometimes', 'boolean'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['data_pagamento.required_if' => 'Informe a data do pagamento.'];
    }
}
