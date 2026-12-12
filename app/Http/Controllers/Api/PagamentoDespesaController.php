<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\DespesaService;
use App\Support\DatasPagamento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Registro do pagamento de uma despesa salva (administrador e operador). */
class PagamentoDespesaController extends Controller
{
    public function __construct(private readonly DespesaService $servico) {}

    public function update(Request $request, Empresa $empresa, string $despesa): JsonResponse
    {
        $dados = $request->validate([
            'data_pagamento' => ['required', ...DatasPagamento::regras()],
            'forma_pagamento_id' => ['nullable', 'uuid', Rule::exists('formas_pagamento', 'id')->where('empresa_id', $empresa->id)],
        ], DatasPagamento::mensagens('data_pagamento'));
        $modelo = $empresa->despesas()->findOrFail($despesa);

        return response()->json($this->servico->registrarPagamento($empresa, $request->user(), $modelo, $dados));
    }
}
