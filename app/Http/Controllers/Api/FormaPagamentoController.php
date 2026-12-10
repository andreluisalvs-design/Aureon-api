<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FormaPagamentoRequest;
use App\Models\Empresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class FormaPagamentoController extends Controller
{
    public function index(Empresa $empresa): JsonResponse
    {
        return response()->json($empresa->formasPagamento()->orderBy('nome')->get());
    }

    public function store(FormaPagamentoRequest $request, Empresa $empresa): JsonResponse
    {
        $forma = $empresa->formasPagamento()->make($request->validated());
        // Código interno estável: gerado uma vez e nunca alterado.
        $forma->codigo = Str::slug($forma->nome).'-'.Str::lower(Str::random(6));
        $forma->save();

        return response()->json($forma, 201);
    }

    public function update(FormaPagamentoRequest $request, Empresa $empresa, string $forma): JsonResponse
    {
        $modelo = $empresa->formasPagamento()->findOrFail($forma);
        $modelo->update($request->validated());

        return response()->json($modelo);
    }
}
