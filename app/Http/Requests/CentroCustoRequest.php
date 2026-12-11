<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class CentroCustoRequest extends RequisicaoEmpresa
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('codigo'))) {
            $this->merge(['codigo' => mb_strtoupper(trim($this->input('codigo')))]);
        }
    }

    public function rules(): array
    {
        return [
            'conta_bancaria_id' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'uuid'],
            'codigo' => [
                'required', 'string', 'max:30',
                Rule::unique('centros_custos')->where('empresa_id', $this->empresa()->id)->ignore($this->route('centro')),
            ],
            'nome' => ['required', 'string', 'max:120'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'ativo' => ['required', 'boolean'],
        ];
    }
}
