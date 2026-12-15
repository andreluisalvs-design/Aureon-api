<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Services\PagamentoLancamentoService;
use App\Support\DatasPagamento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Pagamento ao produtor de um lançamento: data, forma de pagamento, nº do cheque
 * ou comprovante, banco, cidade e assinatura de quem recebeu.
 */
class PagamentoLancamentoController extends Controller
{
    public function __construct(private readonly PagamentoLancamentoService $servico) {}

    public function show(Empresa $empresa, string $lancamento): JsonResponse
    {
        $pagamento = $empresa->lancamentos()->findOrFail($lancamento)->pagamento()->firstOrFail();

        return response()->json($this->servico->completo($pagamento));
    }

    /** Prévia do valor a pagar: líquido, abatimentos do produtor e valor final. */
    public function calculo(Empresa $empresa, string $lancamento): JsonResponse
    {
        return response()->json($this->servico->calcular($empresa, $empresa->lancamentos()->findOrFail($lancamento)));
    }

    public function update(Request $request, Empresa $empresa, string $lancamento): JsonResponse
    {
        foreach (['numero_documento', 'cidade', 'assinado_por', 'observacoes', 'banco_id', 'cheque_bom_para'] as $campo) {
            if (is_string($request->input($campo)) && trim($request->input($campo)) === '') {
                $request->merge([$campo => null]);
            }
        }

        $dados = $request->validate([
            'data_pagamento' => ['required', ...DatasPagamento::regras()],
            'forma_pagamento_id' => [
                'required', 'uuid',
                Rule::exists('formas_pagamento', 'id')->where('empresa_id', $empresa->id)->where('ativo', true),
            ],
            'numero_documento' => ['nullable', 'string', 'max:60'],
            'banco_id' => ['nullable', 'uuid', Rule::exists('bancos', 'id')->where('ativo', true)],
            'cidade' => ['nullable', 'string', 'max:120'],
            // Assinatura desenhada na tela: {largura, altura, tracos: [[[x, y], ...], ...]}.
            'assinatura' => ['nullable', 'array:largura,altura,tracos', $this->validarAssinatura(...)],
            'assinado_por' => ['nullable', 'string', 'max:160'],
            'observacoes' => ['nullable', 'string', 'max:1000'],
            // Data "bom para" do cheque, quando a forma é cheque (sem ela, vale a data do pagamento).
            'cheque_bom_para' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:data_pagamento', 'before_or_equal:2100-12-31'],
        ], [
            'cheque_bom_para.after_or_equal' => 'O cheque não pode ser para antes da data do pagamento.',
            'cheque_bom_para.before_or_equal' => 'Confira o ano da data do cheque.',
            'forma_pagamento_id.required' => 'Escolha a forma de pagamento.',
            'forma_pagamento_id.exists' => 'Escolha uma forma de pagamento ativa desta empresa.',
            'banco_id.exists' => 'Escolha um banco ativo do catálogo.',
            'assinatura.array' => 'A assinatura precisa ser desenhada na tela.',
            ...DatasPagamento::mensagens('data_pagamento'),
        ]);

        $modelo = $empresa->lancamentos()->findOrFail($lancamento);

        return response()->json($this->servico->registrar($empresa, $request->user(), $modelo, $dados));
    }

    /** Traços só com números e de tamanho limitado: o SVG do recibo é montado a partir deles. */
    private function validarAssinatura(string $atributo, mixed $valor, \Closure $falhar): void
    {
        $numero = fn ($v) => is_int($v) || is_float($v);
        $largura = $valor['largura'] ?? null;
        $altura = $valor['altura'] ?? null;
        $tracos = $valor['tracos'] ?? null;

        $valido = $numero($largura) && $numero($altura) && $largura > 0 && $altura > 0 && $largura <= 2000 && $altura <= 1000
            && is_array($tracos) && array_is_list($tracos) && count($tracos) <= 300
            && array_sum(array_map(fn ($t) => is_array($t) ? count($t) : 0, $tracos)) <= 20000;

        foreach ($valido ? $tracos : [] as $traco) {
            if (! is_array($traco) || ! array_is_list($traco) || $traco === []) {
                $valido = false;
                break;
            }
            foreach ($traco as $ponto) {
                if (! is_array($ponto) || count($ponto) !== 2 || ! $numero($ponto[0] ?? null) || ! $numero($ponto[1] ?? null)) {
                    $valido = false;
                    break 2;
                }
            }
        }

        if (! $valido) {
            $falhar('A assinatura precisa ser desenhada na tela.');
        }
    }

    public function destroy(Empresa $empresa, string $lancamento): Response
    {
        $this->servico->desfazer($empresa, $empresa->lancamentos()->findOrFail($lancamento));

        return response()->noContent();
    }
}
