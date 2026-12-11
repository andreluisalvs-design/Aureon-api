<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FornecedorRequest;
use App\Http\Resources\FornecedorResource;
use App\Models\Empresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FornecedorController extends Controller
{
    public function index(Request $request, Empresa $empresa): JsonResponse
    {
        $fornecedores = $empresa->fornecedores()
            ->when($request->boolean('somente_ativos'), fn ($q) => $q->where('ativo', true))
            ->when($request->query('busca'), function ($q, $busca) {
                $q->where(fn ($q) => $q->whereLike('nome', "%{$busca}%")->orWhereLike('codigo', "%{$busca}%"));
            })
            ->orderBy('nome')
            ->get();

        return response()->json(FornecedorResource::collection($fornecedores)->resolve($request));
    }

    public function store(FornecedorRequest $request, Empresa $empresa): JsonResponse
    {
        $fornecedor = $empresa->fornecedores()->create($request->validated());

        return response()->json((new FornecedorResource($fornecedor))->resolve($request), 201);
    }

    public function show(Request $request, Empresa $empresa, string $fornecedor): JsonResponse
    {
        return response()->json((new FornecedorResource($empresa->fornecedores()->findOrFail($fornecedor)))->resolve($request));
    }

    public function update(FornecedorRequest $request, Empresa $empresa, string $fornecedor): JsonResponse
    {
        $modelo = $empresa->fornecedores()->findOrFail($fornecedor);
        $modelo->update($request->validated());

        return response()->json((new FornecedorResource($modelo))->resolve($request));
    }
}
