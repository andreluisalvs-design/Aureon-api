<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\Fechamento;
use App\Services\FechamentoService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class FechamentoController extends Controller
{
    public function __construct(private FechamentoService $servico) {}

    public function index(Request $request, Empresa $empresa): JsonResponse
    {
        $fechamentos = $empresa->fechamentos()->with('responsavel:id,name,master')->orderByDesc('competencia')->get();

        return response()->json($this->ocultarMaster($fechamentos, $request));
    }

    public function show(Request $request, Empresa $empresa, string $fechamento): JsonResponse
    {
        $fechamento = $empresa->fechamentos()
            ->with([
                'responsavel:id,name,master',
                'fornecedores' => fn ($q) => $q->orderBy('fornecedor_nome'),
                'fornecedores.lancamentos' => fn ($q) => $q->orderBy('periodo_inicio'),
                'fornecedores.despesas' => fn ($q) => $q->orderBy('data_competencia'),
            ])
            ->findOrFail($fechamento);

        return response()->json($this->ocultarMaster(collect([$fechamento]), $request)->first());
    }

    /**
     * Só o master vê que um fechamento foi feito por um master; para os demais o
     * responsável sai vazio. O campo master nunca vai na resposta.
     *
     * @param  Collection<int, Fechamento>  $fechamentos
     * @return Collection<int, Fechamento>
     */
    private function ocultarMaster(Collection $fechamentos, Request $request): Collection
    {
        $verMaster = $request->user()->ehMaster();

        return $fechamentos->each(function (Fechamento $fechamento) use ($verMaster): void {
            $responsavel = $fechamento->responsavel;

            if ($responsavel === null) {
                return;
            }

            if ($responsavel->master && ! $verMaster) {
                $fechamento->setRelation('responsavel', null);

                return;
            }

            $responsavel->makeHidden('master');
        });
    }

    /** Prévia + pendências da competência (?competencia=AAAA-MM-01). */
    public function previa(Request $request, Empresa $empresa): JsonResponse
    {
        $competencia = $this->competencia($request);
        [$inicio, $fim] = $this->servico->periodo($competencia);

        return response()->json([
            'competencia' => $competencia->toDateString(),
            'periodo_inicio' => $inicio,
            'periodo_fim' => $fim,
            'fornecedores' => $this->servico->previa($empresa, $competencia),
            'pendencias' => $this->servico->validar($empresa, $competencia),
        ]);
    }

    public function store(Request $request, Empresa $empresa): JsonResponse
    {
        $fechamento = $this->servico->efetivar($empresa, $this->competencia($request), $request->user());

        return response()->json($fechamento, 201);
    }

    private function competencia(Request $request): CarbonImmutable
    {
        $dados = $request->validate([
            'competencia' => ['required', 'date_format:Y-m-d', 'regex:/-01$/'],
        ], [
            'competencia.regex' => 'Informe o primeiro dia do mês.',
        ]);

        return CarbonImmutable::createFromFormat('!Y-m-d', $dados['competencia']);
    }
}
