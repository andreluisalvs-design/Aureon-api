<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Support\Facades\DB;

class TipoPessoaRequest extends RequisicaoEmpresa
{
    protected function prepareForValidation(): void
    {
        if (is_string($nome = $this->input('nome'))) {
            // Espaços repetidos viram um só ("Técnico   agrícola" → "Técnico agrícola").
            $this->merge(['nome' => trim(preg_replace('/\s+/u', ' ', $nome))]);
        }
    }

    public function rules(): array
    {
        return [
            'nome' => [
                'required', 'string', 'max:60',
                // Nome único na empresa, sem diferenciar maiúsculas (também nas letras acentuadas).
                function (string $atributo, mixed $valor, Closure $falhar) {
                    $repetido = DB::table('tipos_pessoa')
                        ->where('empresa_id', $this->empresa()->id)
                        ->when($this->route('tipo'), fn ($q, $id) => $q->where('id', '<>', $id))
                        ->pluck('nome')
                        ->contains(fn (string $nome) => mb_strtolower($nome) === mb_strtolower((string) $valor));
                    if ($repetido) {
                        $falhar('Já existe um tipo de pessoa com este nome.');
                    }
                },
            ],
            'ativo' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
