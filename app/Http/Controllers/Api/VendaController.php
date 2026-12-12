<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Models\Venda;
use App\Services\VendaService;
use App\Support\DatasPagamento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Vendas de produtos (queijos, creme...) a clientes. */
class VendaController extends Controller
{
    public function __construct(private readonly VendaService $servico) {}

    /** Filtros opcionais: status, cliente_id, inicio e fim (data da venda). */
    public function index(Request $request, Empresa $empresa): JsonResponse
    {
        $filtros = $request->validate([
            'status' => ['nullable', Rule::in(Venda::STATUS)],
            'cliente_id' => ['nullable', 'uuid'],
            'inicio' => ['nullable', 'date_format:Y-m-d'],
            'fim' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $vendas = $empresa->vendas()
            ->with(['itens.produto:id,codigo,nome,unidade', 'cliente:id,codigo,nome', 'formaPagamento:id,nome'])
            ->when($filtros['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filtros['cliente_id'] ?? null, fn ($q, $v) => $q->where('cliente_id', $v))
            ->when($filtros['inicio'] ?? null, fn ($q, $v) => $q->where('data_venda', '>=', $v))
            ->when($filtros['fim'] ?? null, fn ($q, $v) => $q->where('data_venda', '<=', $v))
            ->orderByDesc('data_venda')
            ->orderByDesc('numero')
            ->get();

        return response()->json($vendas);
    }

    public function show(Empresa $empresa, string $venda): JsonResponse
    {
        return response()->json($this->servico->completa($empresa->vendas()->findOrFail($venda)));
    }

    public function store(Request $request, Empresa $empresa): JsonResponse
    {
        $venda = $this->servico->salvar($empresa, $request->user(), $this->validar($request, $empresa));

        return response()->json($venda, 201);
    }

    public function update(Request $request, Empresa $empresa, string $venda): JsonResponse
    {
        $modelo = $empresa->vendas()->findOrFail($venda);

        return response()->json($this->servico->salvar($empresa, $request->user(), $this->validar($request, $empresa), $modelo));
    }

    /** Registra o pagamento de uma venda a receber: data e, se quiser, a forma de pagamento. */
    public function receber(Request $request, Empresa $empresa, string $venda): JsonResponse
    {
        if ($request->input('forma_pagamento_id') === '') {
            $request->merge(['forma_pagamento_id' => null]);
        }
        $dados = $request->validate([
            'data_recebimento' => ['required', ...DatasPagamento::regras()],
            'forma_pagamento_id' => ['nullable', 'uuid', Rule::exists('formas_pagamento', 'id')->where('empresa_id', $empresa->id)],
        ], ['data_recebimento.required' => 'Informe a data do pagamento.', ...DatasPagamento::mensagens('data_recebimento')]);

        return response()->json($this->servico->receber($empresa, $empresa->vendas()->findOrFail($venda), $dados));
    }

    public function cancelar(Empresa $empresa, string $venda): JsonResponse
    {
        return response()->json($this->servico->cancelar($empresa, $empresa->vendas()->findOrFail($venda)));
    }

    private function validar(Request $request, Empresa $empresa): array
    {
        foreach (['cliente_id', 'cliente_nome', 'forma_pagamento_id', 'data_vencimento', 'data_recebimento', 'observacoes'] as $campo) {
            $valor = $request->input($campo);
            if (is_string($valor)) {
                $request->merge([$campo => trim($valor) === '' ? null : trim($valor)]);
            }
        }

        return $request->validate([
            'data_venda' => ['required', 'date_format:Y-m-d'],
            'data_vencimento' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:data_venda'],
            'cliente_id' => ['nullable', 'uuid', Rule::exists('fornecedores', 'id')->where('empresa_id', $empresa->id)],
            'cliente_nome' => ['nullable', 'string', 'max:160'],
            'forma_pagamento_id' => ['nullable', 'uuid', Rule::exists('formas_pagamento', 'id')->where('empresa_id', $empresa->id)],
            'status' => ['required', Rule::in(['a_receber', 'recebido'])],
            'data_recebimento' => ['nullable', 'required_if:status,recebido', ...DatasPagamento::regras(), 'after_or_equal:data_venda'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'itens' => ['required', 'array', 'min:1', 'max:50'],
            'itens.*.produto_id' => ['required', 'uuid', 'distinct', Rule::exists('produtos', 'id')->where('empresa_id', $empresa->id)],
            'itens.*.quantidade' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,3'],
            'itens.*.preco_unitario' => ['required', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
        ], [
            'itens.required' => 'Inclua pelo menos um produto na venda.',
            'itens.min' => 'Inclua pelo menos um produto na venda.',
            'itens.*.produto_id.distinct' => 'Este produto já está na venda.',
            'itens.*.produto_id.exists' => 'Escolha um produto cadastrado nesta empresa.',
            'itens.*.quantidade.gt' => 'Informe a quantidade vendida.',
            'data_recebimento.required_if' => 'Informe a data do pagamento.',
            'data_vencimento.after_or_equal' => 'O vencimento não pode ser antes da data da venda.',
            ...DatasPagamento::mensagens('data_recebimento'),
            'data_recebimento.after_or_equal' => 'O pagamento não pode ser antes da data da venda.',
        ]);
    }
}
