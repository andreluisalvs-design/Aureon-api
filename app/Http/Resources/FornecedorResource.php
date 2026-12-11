<?php

namespace App\Http\Resources;

use App\Enums\Permissao;
use App\Models\Empresa;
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

        return [
            ...$this->resource->attributesToArray(),
            'dados_bancarios' => $this->when($podeVisualizar, fn () => $this->resource->dados_bancarios),
        ];
    }
}
