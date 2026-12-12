<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RegraNegocioException;
use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Relatorios\PastaTemporaria;
use App\Services\FechamentoService;
use App\Support\Extenso;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Recibo da venda em PDF: meia folha A4 por via (cliente em cima, empresa embaixo,
 * com linha de corte). Venda paga sai como recibo de pagamento; venda a receber,
 * como comprovante com o vencimento. Os itens são resumidos para caber sempre.
 */
class ReciboVendaController extends Controller
{
    /** Itens que cabem na meia folha; acima disso os últimos viram uma linha só. */
    public const MAX_ITENS = 5;

    private const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    public function show(Request $request, Empresa $empresa, string $venda): Response
    {
        $modelo = $empresa->vendas()->with(['itens.produto:id,nome,unidade', 'cliente:id,codigo,nome', 'formaPagamento:id,nome'])->findOrFail($venda);

        if ($modelo->status === 'cancelado') {
            throw new RegraNegocioException('Venda cancelada não tem recibo.');
        }

        $agora = CarbonImmutable::now(FechamentoService::FUSO);
        $total = (float) $modelo->valor_total;

        $dados = [
            'empresa' => $empresa,
            'cnpj' => $this->cnpj($empresa->cnpj),
            'venda' => $modelo,
            'numero' => str_pad((string) $modelo->numero, 6, '0', STR_PAD_LEFT),
            'cliente' => $modelo->cliente?->nome ?? $modelo->cliente_nome,
            'itens' => $this->resumirItens($modelo->itens),
            'total' => $total,
            'extenso' => Extenso::reais($total),
            'pago' => $modelo->status === 'recebido',
            'emitidoEm' => $agora,
            'emitidoPor' => $request->user()->name,
            'dataPorExtenso' => $agora->day.' de '.self::MESES[$agora->month - 1].' de '.$agora->year,
        ];

        config(['dompdf.options.temp_dir' => PastaTemporaria::caminho()]);

        return Pdf::setOption('isFontSubsettingEnabled', true)
            ->loadView('recibos.venda', $dados)
            ->setPaper('a4', 'portrait')
            ->download("recibo-venda-{$dados['numero']}.pdf");
    }

    /**
     * Até MAX_ITENS linhas; se houver mais, as excedentes viram "e mais N produtos".
     *
     * @return list<array{descricao: string, quantidade: ?string, preco: ?float, valor: float}>
     */
    private function resumirItens($itens): array
    {
        $quantidade = fn ($v, $unidade) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',').' '.$unidade;

        $linhas = $itens->map(fn ($item) => [
            'descricao' => $item->produto?->nome ?? 'Produto',
            'quantidade' => $quantidade($item->quantidade, $item->produto?->unidade ?? 'kg'),
            'preco' => (float) $item->preco_unitario,
            'valor' => (float) $item->valor,
        ])->values();

        if ($linhas->count() <= self::MAX_ITENS) {
            return $linhas->all();
        }

        $resto = $linhas->slice(self::MAX_ITENS - 1);

        return [
            ...$linhas->take(self::MAX_ITENS - 1)->all(),
            ['descricao' => 'E mais '.$resto->count().' produtos', 'quantidade' => null, 'preco' => null, 'valor' => round($resto->sum('valor'), 2)],
        ];
    }

    private function cnpj(?string $cnpj): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $cnpj);

        return strlen($digitos) === 14
            ? vsprintf('%s.%s.%s/%s-%s', [substr($digitos, 0, 2), substr($digitos, 2, 3), substr($digitos, 5, 3), substr($digitos, 8, 4), substr($digitos, 12, 2)])
            : $cnpj;
    }
}
