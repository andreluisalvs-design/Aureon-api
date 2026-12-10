<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Support\Facades\DB;

class FormaPagamentoRequest extends RequisicaoEmpresa
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nome'))) {
            $this->merge(['nome' => trim($this->input('nome'))]);
        }
    }

    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'max:120', function (string $atributo, mixed $valor, Closure $falhar) {
                $existe = DB::table('formas_pagamento')
                    ->where('empresa_id', $this->empresa()->id)
                    ->whereRaw('lower(btrim(nome)) = lower(btrim(?))', [$valor])
                    ->when($this->route('forma'), fn ($q, $id) => $q->where('id', '<>', $id))
                    ->exists();

                if ($existe) {
                    $falhar('Já existe uma forma de pagamento com este nome.');
                }
            }],
            'ativo' => ['required', 'boolean'],
        ];
    }
}
