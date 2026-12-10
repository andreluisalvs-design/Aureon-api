<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraNegocioException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CategoriaDespesaRequest;
use App\Models\Empresa;
use Illuminate\Http\JsonResponse;

class CategoriaDespesaController extends Controller
{
    /** Inclui "em_uso": categorias já usadas não mudam de tipo nem de regra. */
    public function index(Empresa $empresa): JsonResponse
    {
        return response()->json(
            $empresa->categoriasDespesas()->withExists('despesas as em_uso')->orderBy('nome')->get()
        );
    }

    public function store(CategoriaDespesaRequest $request, Empresa $empresa): JsonResponse
    {
        return response()->json($empresa->categoriasDespesas()->create($request->validated()), 201);
    }

    public function update(CategoriaDespesaRequest $request, Empresa $empresa, string $categoria): JsonResponse
    {
        $modelo = $empresa->categoriasDespesas()->findOrFail($categoria);
        $modelo->fill($request->validated());

        if ($modelo->isDirty(['tipo', 'regra_abatimento']) && $modelo->despesas()->exists()) {
            throw new RegraNegocioException('Não é permitido alterar a classificação ou a regra de abatimento de uma categoria já utilizada.');
        }

        $modelo->save();

        return response()->json($modelo);
    }
}
