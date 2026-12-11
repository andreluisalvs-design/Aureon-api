<?php

namespace App\Http\Requests;

use App\Models\ContaBancaria;
use App\Rules\CpfOuCnpj;
use Illuminate\Validation\Rule;

class ContaBancariaRequest extends RequisicaoEmpresa
{
    protected function prepareForValidation(): void
    {
        $documento = $this->input('cpf_cnpj');
        if (is_string($documento)) {
            $this->merge(['cpf_cnpj' => preg_replace('/[.\/\-\s]/', '', $documento)]);
        }
    }

    public function rules(): array
    {
        $identidade = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'empresa_banco_id' => [$identidade, 'uuid'],
            'identificacao' => ['required', 'string', 'max:120'],
            'agencia' => [$identidade, 'string', 'max:20'],
            'numero' => [$identidade, 'string', 'max:30'],
            'digito' => ['nullable', 'string', 'max:5'],
            'tipo' => ['required', Rule::in(ContaBancaria::TIPOS)],
            'titular' => ['required', 'string', 'max:255'],
            'cpf_cnpj' => ['required', 'string', new CpfOuCnpj],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'ativo' => ['required', 'boolean'],
        ];
    }
}
