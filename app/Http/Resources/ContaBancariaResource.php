<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class ContaBancariaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $integral = $request->user()->ehMaster() || Gate::allows('administrar', $request->route('empresa'));

        return [
            'id' => $this->id,
            'identificacao' => $this->identificacao,
            'empresa_banco_id' => $this->empresa_banco_id,
            'banco' => $this->empresaBanco->banco->nome,
            'tipo' => $this->tipo,
            'ativo' => $this->ativo,
            'agencia' => $integral ? $this->agencia : $this->mascarar($this->agencia),
            'numero' => $integral ? $this->numero : $this->mascarar($this->numero),
            'digito' => $this->when($integral, fn () => $this->digito),
            'titular' => $this->when($integral, fn () => $this->titular),
            'cpf_cnpj' => $integral ? $this->cpf_cnpj : $this->mascarar($this->cpf_cnpj),
            'observacoes' => $this->when($integral, fn () => $this->observacoes),
        ];
    }

    private function mascarar(string $valor): string
    {
        return '••••'.(mb_strlen($valor) > 4 ? mb_substr($valor, -2) : '');
    }
}
