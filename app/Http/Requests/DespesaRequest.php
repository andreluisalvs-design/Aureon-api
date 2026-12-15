<?php

namespace App\Http\Requests;

use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Support\DatasPagamento;
use App\Support\RegrasCheque;
use Illuminate\Validation\Rule;

class DespesaRequest extends RequisicaoEmpresa
{
    protected function prepareForValidation(): void
    {
        $this->textosOpcionais(['beneficiario', 'observacoes', 'fornecedor_id', 'pessoa_id', 'forma_pagamento_id', 'data_vencimento', 'data_pagamento']);
        RegrasCheque::normalizar($this, 'cheque.');
    }

    /** Dados do cheque emitido (opcional), sem o prefixo. */
    public function cheque(): ?array
    {
        return is_array($this->validated('cheque')) ? RegrasCheque::extrair($this->validated(), 'cheque.') : null;
    }

    /** Dados da despesa, sem o cheque. */
    public function despesa(): array
    {
        return array_diff_key($this->validated(), ['cheque' => true]);
    }

    public function rules(): array
    {
        $empresaId = $this->empresa()->id;

        return [
            'categoria_id' => ['required', 'uuid', Rule::exists('categorias_despesas', 'id')->where('empresa_id', $empresaId)],
            'centro_custo_id' => ['nullable', 'uuid'],
            // Abatimento: só produtor, porque é descontado no fechamento do leite.
            'fornecedor_id' => ['nullable', 'uuid', Rule::exists('fornecedores', 'id')->where('empresa_id', $empresaId)->where('tipo', Fornecedor::PRODUTOR)],
            // Favorecido: qualquer pessoa cadastrada na empresa.
            'pessoa_id' => ['nullable', 'uuid', Rule::exists('fornecedores', 'id')->where('empresa_id', $empresaId)],
            'forma_pagamento_id' => ['nullable', 'uuid', Rule::exists('formas_pagamento', 'id')->where('empresa_id', $empresaId)],
            'descricao' => ['required', 'string', 'max:255'],
            'beneficiario' => ['nullable', 'string', 'max:255'],
            'data_competencia' => ['required', 'date_format:Y-m-d'],
            'data_vencimento' => ['nullable', 'date_format:Y-m-d'],
            'data_pagamento' => ['nullable', 'required_if:status,pago', ...DatasPagamento::regras()],
            'valor' => ['required', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'],
            'status' => ['required', Rule::in(Despesa::STATUS)],
            'abatimento_confirmado' => ['sometimes', 'boolean'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'cheque' => ['nullable', 'array'],
            ...(is_array($this->input('cheque')) ? RegrasCheque::regras($this->empresa(), 'emitido', 'cheque.', request: $this) : []),
        ];
    }

    public function messages(): array
    {
        return [
            'data_pagamento.required_if' => 'Informe a data do pagamento.',
            ...DatasPagamento::mensagens('data_pagamento'),
            'fornecedor_id.exists' => 'Selecione um produtor de leite cadastrado nesta empresa.',
            'pessoa_id.exists' => 'Selecione uma pessoa cadastrada nesta empresa.',
            ...RegrasCheque::mensagens('cheque.'),
        ];
    }
}
