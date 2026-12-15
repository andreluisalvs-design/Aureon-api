<?php

namespace App\Http\Controllers\Api;

use App\Enums\Permissao;
use App\Http\Controllers\Controller;
use App\Models\Cheque;
use App\Models\Empresa;
use App\Services\ChequeService;
use App\Support\DatasPagamento;
use App\Support\RegrasCheque;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Cadastro e conferência de cheques recebidos e emitidos. */
class ChequeController extends Controller
{
    public function __construct(private readonly ChequeService $servico) {}

    /** Filtros opcionais: tipo, situacao, inicio e fim (data "bom para"), pessoa_id, venda_id. */
    public function index(Request $request, Empresa $empresa): JsonResponse
    {
        $filtros = $request->validate([
            'tipo' => ['nullable', Rule::in(Cheque::TIPOS)],
            'situacao' => ['nullable', Rule::in(['a_compensar', 'compensado', 'devolvido'])],
            'inicio' => ['nullable', 'date_format:Y-m-d'],
            'fim' => ['nullable', 'date_format:Y-m-d'],
            'pessoa_id' => ['nullable', 'uuid'],
            'venda_id' => ['nullable', 'uuid'],
        ]);

        $cheques = $empresa->cheques()
            ->with($this->relacoes())
            ->when($filtros['tipo'] ?? null, fn ($q, $v) => $q->where('tipo', $v))
            ->when($filtros['situacao'] ?? null, fn ($q, $v) => match ($v) {
                'compensado' => $q->whereNotNull('compensado_em'),
                'devolvido' => $q->whereNotNull('devolvido_em'),
                default => $q->whereNull('compensado_em')->whereNull('devolvido_em'),
            })
            ->when($filtros['inicio'] ?? null, fn ($q, $v) => $q->where('data_bom_para', '>=', $v))
            ->when($filtros['fim'] ?? null, fn ($q, $v) => $q->where('data_bom_para', '<=', $v))
            ->when($filtros['pessoa_id'] ?? null, fn ($q, $v) => $q->where('pessoa_id', $v))
            ->when($filtros['venda_id'] ?? null, fn ($q, $v) => $q->where('venda_id', $v))
            ->orderBy('data_bom_para')
            ->orderBy('numero')
            ->get();

        $completo = $this->documentoCompleto($empresa);

        return response()->json($cheques->each(fn (Cheque $c) => $c->exibirDocumento($completo))->values());
    }

    public function show(Empresa $empresa, string $cheque): JsonResponse
    {
        return response()->json($this->resposta($empresa, $this->servico->completo($empresa->cheques()->findOrFail($cheque))));
    }

    /** Cadastro avulso de um cheque recebido, com ou sem venda. */
    public function store(Request $request, Empresa $empresa): JsonResponse
    {
        RegrasCheque::normalizar($request);
        $dados = $request->validate([
            ...RegrasCheque::regras($empresa, 'recebido', request: $request),
            'venda_id' => ['nullable', 'uuid', Rule::exists('vendas', 'id')->where('empresa_id', $empresa->id)],
        ], RegrasCheque::mensagens());

        $cheque = $this->servico->registrarRecebido($empresa, $request->user(), [
            ...RegrasCheque::extrair($dados),
            'venda_id' => $dados['venda_id'] ?? null,
        ]);

        return response()->json($this->resposta($empresa, $cheque), 201);
    }

    public function update(Request $request, Empresa $empresa, string $cheque): JsonResponse
    {
        $modelo = $empresa->cheques()->findOrFail($cheque);
        // Sem a permissão (ou sem mudar o campo), o documento chega mascarado: mantém o gravado.
        $documento = $request->input('titular_documento');
        if (! $this->documentoCompleto($empresa) || ! is_string($documento) || str_contains($documento, '*')) {
            $request->merge(['titular_documento' => $modelo->titular_documento]);
        }
        RegrasCheque::normalizar($request);
        $dados = $request->validate(RegrasCheque::regras($empresa, $modelo->tipo, request: $request), RegrasCheque::mensagens());

        return response()->json($this->resposta($empresa, $this->servico->atualizar($empresa, $modelo, RegrasCheque::extrair($dados))));
    }

    /** {compensado: bool, data?: Y-m-d}. Desmarcar volta a venda para "a receber". */
    public function compensacao(Request $request, Empresa $empresa, string $cheque): JsonResponse
    {
        $dados = $request->validate([
            'compensado' => ['required', 'boolean'],
            'data' => ['nullable', 'required_if:compensado,true', ...DatasPagamento::regras()],
        ], ['data.required_if' => 'Informe a data da compensação.', ...DatasPagamento::mensagens('data', 'compensação')]);

        $modelo = $empresa->cheques()->findOrFail($cheque);
        $data = filter_var($dados['compensado'], FILTER_VALIDATE_BOOLEAN) ? $dados['data'] : null;

        return response()->json($this->resposta($empresa, $this->servico->compensar($empresa, $modelo, $data)));
    }

    /** {devolvido: bool, data?: Y-m-d, motivo?: string}. */
    public function devolucao(Request $request, Empresa $empresa, string $cheque): JsonResponse
    {
        $dados = $request->validate([
            'devolvido' => ['required', 'boolean'],
            'data' => ['nullable', 'required_if:devolvido,true', ...DatasPagamento::regras()],
            'motivo' => ['nullable', 'string', 'max:200'],
        ], ['data.required_if' => 'Informe a data da devolução.', ...DatasPagamento::mensagens('data', 'devolução')]);

        $modelo = $empresa->cheques()->findOrFail($cheque);
        $devolvido = filter_var($dados['devolvido'], FILTER_VALIDATE_BOOLEAN);

        return response()->json($this->resposta($empresa, $this->servico->devolver(
            $empresa,
            $modelo,
            $devolvido ? $dados['data'] : null,
            $devolvido ? (trim((string) ($dados['motivo'] ?? '')) ?: null) : null,
        )));
    }

    public function destroy(Empresa $empresa, string $cheque): JsonResponse
    {
        $this->servico->excluir($empresa, $empresa->cheques()->findOrFail($cheque));

        return response()->json(null, 204);
    }

    private function documentoCompleto(Empresa $empresa): bool
    {
        return Gate::allows('executar', [$empresa, Permissao::VisualizarDocumentosCheques]);
    }

    private function resposta(Empresa $empresa, Cheque $cheque): Cheque
    {
        return $cheque->exibirDocumento($this->documentoCompleto($empresa));
    }

    private function relacoes(): array
    {
        return [
            'banco:id,codigo,nome',
            'pessoa:id,codigo,nome',
            'venda:id,numero,valor_total,status,data_venda',
            'despesa:id,descricao,valor,status',
            'lancamento:id,fornecedor_id,periodo_inicio,periodo_fim',
            'lancamento.fornecedor:id,codigo,nome',
        ];
    }
}
