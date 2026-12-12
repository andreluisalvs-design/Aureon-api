<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraNegocioException;
use App\Http\Controllers\Controller;
use App\Http\Requests\FornecedorRequest;
use App\Http\Resources\FornecedorResource;
use App\Models\Empresa;
use App\Models\Fornecedor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FornecedorController extends Controller
{
    /** Filtros opcionais: somente_ativos, busca e tipo (ex.: tipo=produtor). */
    public function index(Request $request, Empresa $empresa): JsonResponse
    {
        $request->validate(['tipo' => ['nullable', Rule::in(Fornecedor::TIPOS)]]);

        $fornecedores = $empresa->fornecedores()
            ->when($request->query('tipo'), fn ($q, $tipo) => $q->where('tipo', $tipo))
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
        $modelo->fill($request->validated());

        // Um produtor com lançamentos ou abatimentos não pode virar outro tipo:
        // esses vínculos só valem para produtor de leite.
        if ($modelo->isDirty('tipo') && $modelo->getOriginal('tipo') === Fornecedor::PRODUTOR
            && ($modelo->lancamentos()->exists() || $modelo->despesasAbatidas()->exists())) {
            throw new RegraNegocioException('Este produtor tem lançamentos ou despesas a abater e não pode mudar de tipo.');
        }

        $modelo->save();

        return response()->json((new FornecedorResource($modelo))->resolve($request));
    }
}
