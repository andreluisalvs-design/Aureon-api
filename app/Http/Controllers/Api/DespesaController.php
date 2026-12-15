<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DespesaRequest;
use App\Http\Resources\MovimentoComCentroResource;
use App\Models\Despesa;
use App\Models\Empresa;
use App\Services\DespesaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DespesaController extends Controller
{
    public function __construct(private DespesaService $servico) {}

    public function index(Request $request, Empresa $empresa): JsonResponse
    {
        $filtros = $request->validate([
            'status' => ['nullable', Rule::in(Despesa::STATUS)],
            'categoria_id' => ['nullable', 'uuid'],
            'fornecedor_id' => ['nullable', 'uuid'],
            'inicio' => ['nullable', 'date_format:Y-m-d'],
            'fim' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $despesas = $empresa->despesas()
            ->with(['centroCusto:id,codigo,nome', 'cheque'])
            ->withExists('fechamento as em_fechamento')
            ->when($filtros['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filtros['categoria_id'] ?? null, fn ($q, $v) => $q->where('categoria_id', $v))
            ->when($filtros['fornecedor_id'] ?? null, fn ($q, $v) => $q->where('fornecedor_id', $v))
            ->when($filtros['inicio'] ?? null, fn ($q, $v) => $q->where('data_competencia', '>=', $v))
            ->when($filtros['fim'] ?? null, fn ($q, $v) => $q->where('data_competencia', '<=', $v))
            ->orderByDesc('data_competencia')
            ->orderByDesc('created_at')
            ->get();

        return response()->json(MovimentoComCentroResource::collection($despesas)->resolve($request));
    }

    public function store(DespesaRequest $request, Empresa $empresa): JsonResponse
    {
        $despesa = $this->servico->salvar($empresa, $request->user(), $request->despesa(), cheque: $request->cheque());

        return response()->json((new MovimentoComCentroResource($despesa))->resolve($request), 201);
    }

    public function show(Request $request, Empresa $empresa, string $despesa): JsonResponse
    {
        $modelo = $empresa->despesas()->with('cheque')->withExists('fechamento as em_fechamento')->findOrFail($despesa);

        return response()->json((new MovimentoComCentroResource($modelo))->resolve($request));
    }

    public function update(DespesaRequest $request, Empresa $empresa, string $despesa): JsonResponse
    {
        $modelo = $empresa->despesas()->findOrFail($despesa);

        $salva = $this->servico->salvar($empresa, $request->user(), $request->despesa(), $modelo, $request->cheque());

        return response()->json((new MovimentoComCentroResource($salva))->resolve($request));
    }
}
