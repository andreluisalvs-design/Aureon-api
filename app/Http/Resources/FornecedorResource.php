<?php

namespace App\Http\Resources;

use App\Enums\Permissao;
use App\Models\Empresa;
use App\Models\PrecoLitro;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class FornecedorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $empresa = $request->route('empresa');
        $podeVisualizar = $empresa instanceof Empresa
            && $empresa->getKey() === $this->resource->empresa_id
            && Gate::allows('executar', [$empresa, Permissao::VisualizarDadosBancariosFornecedores]);

        $historico = $this->resource->relationLoaded('precosLitro');

        return [
            ...$this->resource->attributesToArray(),
            // Com o histórico carregado, o preço do cadastro é o que vale hoje.
            'preco_litro' => $historico ? $this->resource->precoVigenteEm() : $this->resource->preco_litro,
            'dados_bancarios' => $this->when($podeVisualizar, fn () => $this->resource->dados_bancarios),
            'precos_litro' => $this->when($historico, fn () => $this->resource->precosLitro
                ->map(fn (PrecoLitro $p) => [
                    'id' => $p->id,
                    'preco_litro' => $p->preco_litro,
                    'vigente_desde' => $p->vigente_desde->toDateString(),
                ])->values()->all()),
        ];
    }
}
