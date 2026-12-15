<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LancamentoRequest;
use App\Http\Resources\MovimentoComCentroResource;
use App\Models\Empresa;
use App\Services\LancamentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LancamentoController extends Controller
{
    public function __construct(private LancamentoService $servico) {}

    /**
     * Filtros opcionais: fornecedor_id, inicio e fim (lançamentos que cruzam o intervalo)
     * e situacao do pagamento (a_pagar ou pago).
     */
    public function index(Request $request, Empresa $empresa): JsonResponse
    {
        $filtros = $request->validate([
            'fornecedor_id' => ['nullable', 'uuid'],
            'inicio' => ['nullable', 'date_format:Y-m-d'],
            'fim' => ['nullable', 'date_format:Y-m-d'],
            'situacao' => ['nullable', 'in:a_pagar,pago'],
        ]);

        $lancamentos = $empresa->lancamentos()
            ->with(['centroCusto:id,codigo,nome', 'pagamento.formaPagamento:id,nome', 'pagamento.banco:id,codigo,nome', 'cheque'])
            ->when(($filtros['situacao'] ?? null) === 'pago', fn ($q) => $q->has('pagamento'))
            ->when(($filtros['situacao'] ?? null) === 'a_pagar', fn ($q) => $q->doesntHave('pagamento'))
            ->when($filtros['fornecedor_id'] ?? null, fn ($q, $id) => $q->where('fornecedor_id', $id))
            ->when($filtros['inicio'] ?? null, fn ($q, $data) => $q->where('periodo_fim', '>=', $data))
            ->when($filtros['fim'] ?? null, fn ($q, $data) => $q->where('periodo_inicio', '<=', $data))
            ->orderByDesc('periodo_fim')
            ->orderByDesc('created_at')
            ->get();

        return response()->json(MovimentoComCentroResource::collection($lancamentos)->resolve($request));
    }

    public function store(LancamentoRequest $request, Empresa $empresa): JsonResponse
    {
        $salvo = $this->servico->salvar($empresa, $request->user(), $request->validated());

        return response()->json((new MovimentoComCentroResource($salvo))->resolve($request), 201);
    }

    public function show(Request $request, Empresa $empresa, string $lancamento): JsonResponse
    {
        $modelo = $empresa->lancamentos()->findOrFail($lancamento);

        return response()->json((new MovimentoComCentroResource($modelo))->resolve($request));
    }

    public function update(LancamentoRequest $request, Empresa $empresa, string $lancamento): JsonResponse
    {
        $modelo = $empresa->lancamentos()->findOrFail($lancamento);

        $salvo = $this->servico->salvar($empresa, $request->user(), $request->validated(), $modelo);

        return response()->json((new MovimentoComCentroResource($salvo))->resolve($request));
    }

    public function destroy(Empresa $empresa, string $lancamento): Response
    {
        $this->servico->excluir($empresa, $empresa->lancamentos()->findOrFail($lancamento));

        return response()->noContent();
    }
}
