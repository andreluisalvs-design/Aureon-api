<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\DespesaService;
use App\Support\DatasPagamento;
use App\Support\RegrasCheque;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Registro do pagamento de uma despesa salva (administrador e operador). */
class PagamentoDespesaController extends Controller
{
    public function __construct(private readonly DespesaService $servico) {}

    public function update(Request $request, Empresa $empresa, string $despesa): JsonResponse
    {
        RegrasCheque::normalizar($request, 'cheque.');
        $dados = $request->validate([
            'data_pagamento' => ['required', ...DatasPagamento::regras()],
            'forma_pagamento_id' => ['nullable', 'uuid', Rule::exists('formas_pagamento', 'id')->where('empresa_id', $empresa->id)],
            'cheque' => ['nullable', 'array'],
            ...(is_array($request->input('cheque')) ? RegrasCheque::regras($empresa, 'emitido', 'cheque.', request: $request) : []),
        ], [...DatasPagamento::mensagens('data_pagamento'), ...RegrasCheque::mensagens('cheque.')]);
        $modelo = $empresa->despesas()->findOrFail($despesa);
        $cheque = is_array($dados['cheque'] ?? null) ? RegrasCheque::extrair($dados, 'cheque.') : null;

        return response()->json($this->servico->registrarPagamento($empresa, $request->user(), $modelo, $dados, $cheque));
    }
}
