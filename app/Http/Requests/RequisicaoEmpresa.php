<?php

namespace App\Http\Requests;

use App\Models\Empresa;
use Illuminate\Foundation\Http\FormRequest;

/** Base das requisições sob /empresas/{empresa}. A autorização fica nas rotas. */
abstract class RequisicaoEmpresa extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function empresa(): Empresa
    {
        return $this->route('empresa');
    }

    /** Limpa espaços e converte texto vazio em null nos campos opcionais. */
    protected function textosOpcionais(array $campos): void
    {
        $this->merge(collect($campos)
            ->filter(fn ($campo) => $this->has($campo))
            ->mapWithKeys(fn ($campo) => [$campo => filled($valor = $this->input($campo)) ? trim($valor) : null])
            ->all());
    }
}
