<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContaBancariaRequest;
use App\Http\Resources\ContaBancariaResource;
use App\Models\Empresa;
use App\Services\CadastrosFinanceirosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContaBancariaController extends Controller
{
    public function __construct(private CadastrosFinanceirosService $servico) {}

    public function index(Request $request, Empresa $empresa): JsonResponse
    {
        $contas = $empresa->contasBancarias()->with('empresaBanco.banco')->orderBy('identificacao')->get();

        return response()->json(ContaBancariaResource::collection($contas)->resolve($request));
    }

    public function show(Request $request, Empresa $empresa, string $conta): JsonResponse
    {
        $modelo = $empresa->contasBancarias()->with('empresaBanco.banco')->findOrFail($conta);

        return response()->json((new ContaBancariaResource($modelo))->resolve($request));
    }

    public function store(ContaBancariaRequest $request, Empresa $empresa): JsonResponse
    {
        $conta = $this->servico->salvarConta($empresa, $request->validated());

        return response()->json((new ContaBancariaResource($conta))->resolve($request), 201);
    }

    public function update(ContaBancariaRequest $request, Empresa $empresa, string $conta): JsonResponse
    {
        $modelo = $this->servico->salvarConta($empresa, $request->validated(), $conta);

        return response()->json((new ContaBancariaResource($modelo))->resolve($request));
    }
}
