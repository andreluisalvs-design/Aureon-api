<?php

namespace App\Http\Resources;

use App\Enums\Permissao;
use App\Models\Despesa;
use App\Models\Empresa;
use App\Models\Lancamento;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class MovimentoComCentroResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $empresa = $request->route('empresa');
        $dados = $this->resource->attributesToArray();
        if ($this->resource instanceof Lancamento && $this->resource->relationLoaded('pagamento')) {
            // Resumo do pagamento ao produtor (sem a imagem da assinatura).
            $dados['pagamento'] = $this->resource->pagamento?->toArray();
        }
        if ($this->resource->relationLoaded('cheque')) {
            // Cheque emitido no pagamento (sem documento de titular: é da própria empresa).
            $dados['cheque'] = $this->resource->cheque?->toArray();
        }
        if ($empresa instanceof Empresa && $empresa->getKey() === $this->resource->empresa_id
            && Gate::allows('executar', [$empresa, Permissao::VisualizarCentrosCustos])) {
            $centro = $this->resource->loadMissing('centroCusto:id,codigo,nome')->centroCusto;
            $dados['centro_custo_id'] = $centro?->id;
            $dados['centro_custo'] = $centro?->only(['id', 'codigo', 'nome']);

            if ($this->resource instanceof Despesa) {
                $dados['centro_custo_bloqueado'] = $this->resource->centro_custo_bloqueado
                    || $this->resource->status !== 'pendente'
                    || (bool) $this->resource->em_fechamento;
            }
        }

        return $dados;
    }
}
