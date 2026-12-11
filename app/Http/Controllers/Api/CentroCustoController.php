<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CentroCustoRequest;
use App\Models\CentroCusto;
use App\Models\Empresa;
use App\Services\CadastrosFinanceirosService;
use Illuminate\Http\JsonResponse;

class CentroCustoController extends Controller
{
    public function __construct(private CadastrosFinanceirosService $servico) {}

    public function index(Empresa $empresa): JsonResponse
    {
        $centros = $empresa->centrosCustos()->with('contaBancaria:id,identificacao')->orderBy('codigo')->get();

        return response()->json($centros->map($this->dados(...)));
    }

    public function show(Empresa $empresa, string $centro): JsonResponse
    {
        return response()->json($this->dados($empresa->centrosCustos()->with('contaBancaria:id,identificacao')->findOrFail($centro)));
    }

    public function store(CentroCustoRequest $request, Empresa $empresa): JsonResponse
    {
        return response()->json($this->dados($this->servico->salvarCentro($empresa, $request->validated())), 201);
    }

    public function update(CentroCustoRequest $request, Empresa $empresa, string $centro): JsonResponse
    {
        return response()->json($this->dados($this->servico->salvarCentro($empresa, $request->validated(), $centro)));
    }

    private function dados(CentroCusto $centro): array
    {
        return [
            'id' => $centro->id,
            'codigo' => $centro->codigo,
            'nome' => $centro->nome,
            'descricao' => $centro->descricao,
            'ativo' => $centro->ativo,
            'conta_bancaria_id' => $centro->conta_bancaria_id,
            'conta' => $centro->contaBancaria->identificacao,
        ];
    }
}
