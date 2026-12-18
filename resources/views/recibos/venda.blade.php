@php
    /** @var \App\Models\Venda $venda */
    $moeda = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $data = fn ($d) => $d ? \Carbon\CarbonImmutable::parse($d)->format('d/m/Y') : '—';
    $empresaNome = $empresa->razao_social ?: $empresa->nome;
    $vias = ['Via do cliente', 'Via da empresa'];
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Recibo da venda {{ $numero }}</title>
<style>
    /* A4 = 297mm: margens de 8mm + duas vias de 132mm + 6mm da linha de corte (com folga). */
    @page { margin: 8mm 12mm; }
    * { box-sizing: border-box; }
    body { margin: 0; color: #1f2d25; font-family: 'DejaVu Sans', sans-serif; font-size: 9px; line-height: 1.35; }

    /* Cada via é uma tabela de altura fixa: conteúdo em cima, assinatura e rodapé embaixo. */
    table.via { width: 100%; height: 132mm; border-collapse: collapse; page-break-inside: avoid; }
    table.via > tbody > tr > td.conteudo { padding: 3mm 1mm 0; vertical-align: top; }
    table.via > tbody > tr > td.base { height: 22mm; padding: 0 1mm 1mm; vertical-align: bottom; }
    .corte { height: 0; margin: 3mm 0; border-top: 1px dashed #9aa59e; text-align: center; }
    .corte span { position: relative; top: -6px; padding: 0 8px; background: #fff; color: #8a958d; font-size: 7px; }

    .cabecalho { width: 100%; border-collapse: collapse; margin-bottom: 7px; }
    .cabecalho td { padding: 0; vertical-align: middle; }
    .marca { width: 30px; height: 30px; border: 1.5px solid #c9a24a; border-radius: 7px; background: #17392e; color: #d7be88; font-family: 'DejaVu Serif', serif; font-size: 16px; font-weight: bold; text-align: center; line-height: 28px; }
    .empresa { padding-left: 8px !important; }
    .empresa strong { display: block; color: #17392e; font-size: 11px; }
    .empresa span { color: #5f6f66; font-size: 7.5px; }
    .numero { text-align: right; }
    .numero span { display: block; color: #9a7a2c; font-size: 6.5px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
    .numero strong { display: block; color: #17392e; font-size: 13px; letter-spacing: 1px; }
    .numero small { color: #5f6f66; font-size: 7px; }

    .titulo { margin: 0 0 7px; padding: 6px 10px; border-left: 4px solid #c9a24a; background: #17392e; color: #fffefa; }
    .titulo h1 { margin: 0; font-family: 'DejaVu Serif', serif; font-size: 12px; }

    .grade { width: 100%; border-collapse: collapse; margin-bottom: 7px; border: 1px solid #e4e0d2; background: #f7f4ea; }
    .grade td { padding: 4px 8px; vertical-align: top; }
    .rotulo { display: block; color: #9a7a2c; font-size: 6.5px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
    .valor { display: block; margin-top: 1px; font-size: 9px; font-weight: bold; }

    table.itens { width: 100%; border-collapse: collapse; margin-bottom: 7px; border: 1px solid #e4e0d2; }
    table.itens th { padding: 3px 8px; background: #f1ede0; color: #3d4b43; font-size: 6.5px; letter-spacing: .5px; text-align: right; text-transform: uppercase; }
    table.itens th:first-child, table.itens td:first-child { text-align: left; }
    table.itens td { padding: 3px 8px; border-bottom: 1px solid #ece8da; text-align: right; white-space: nowrap; }
    table.itens tr.total td { background: #e9f0ea; color: #17392e; font-size: 10.5px; font-weight: bold; border-bottom: 0; }

    .texto { margin: 0 0 6px; font-size: 9px; }
    .extenso { font-style: italic; }
    .situacao { display: inline-block; padding: 1px 6px; border-radius: 3px; font-size: 7.5px; font-weight: bold; }
    .situacao-pago { background: #e9f0ea; color: #17392e; }
    .situacao-aberto { background: #fbf6e6; color: #6b5420; }

    .assinatura { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
    .assinatura td { padding: 0; vertical-align: bottom; font-size: 8px; }
    .linha { border-top: 1px solid #1f2d25; padding-top: 3px; text-align: center; }
    .linha small { display: block; color: #5f6f66; font-size: 7px; }
    .rodape { color: #8a958d; font-size: 6.5px; }
</style>
</head>
<body>
@foreach ($vias as $indice => $via)
    @if ($indice > 0)
        <div class="corte"><span>✂ recorte aqui</span></div>
    @endif
    <table class="via"><tr><td class="conteudo">
        <table class="cabecalho">
            <tr>
                <td style="width: 32px"><div class="marca">A</div></td>
                <td class="empresa">
                    <strong>{{ $empresaNome }}</strong>
                    <span>{{ $empresa->nome }}@if ($cnpj) · CNPJ {{ $cnpj }}@endif</span>
                </td>
                <td class="numero">
                    <span>{{ $pago ? 'Recibo' : 'Venda' }} nº</span>
                    <strong>{{ $numero }}</strong>
                    <small>{{ $via }}</small>
                </td>
            </tr>
        </table>

        <div class="titulo">
            <h1>{{ $pago ? 'Recibo de pagamento' : 'Comprovante de venda' }}</h1>
        </div>

        <table class="grade">
            <tr>
                <td style="width: 40%"><span class="rotulo">Cliente</span><span class="valor">{{ $cliente ?: 'Venda avulsa' }}</span></td>
                <td style="width: 20%"><span class="rotulo">Data da venda</span><span class="valor">{{ $data($venda->data_venda) }}</span></td>
                <td style="width: 20%"><span class="rotulo">Vencimento</span><span class="valor">{{ $data($venda->data_vencimento) }}</span></td>
                <td style="width: 20%">
                    <span class="rotulo">Situação</span>
                    <span class="valor">
                        @if ($pago)
                            <span class="situacao situacao-pago">Pago em {{ $data($venda->data_recebimento) }}</span>
                        @else
                            <span class="situacao situacao-aberto">A receber</span>
                        @endif
                    </span>
                </td>
            </tr>
        </table>

        <table class="itens">
            <tr>
                <th>Produto</th>
                <th>Quantidade</th>
                <th>Preço</th>
                <th>Valor</th>
            </tr>
            @foreach ($itens as $item)
                <tr>
                    <td>{{ $item['descricao'] }}</td>
                    <td>{{ $item['quantidade'] ?? '' }}</td>
                    <td>{{ $item['preco'] !== null ? $moeda($item['preco']) : '' }}</td>
                    <td>{{ $moeda($item['valor']) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="3">Total</td>
                <td>{{ $moeda($total) }}</td>
            </tr>
        </table>

        @if ($pago)
            <p class="texto">
                Recebemos de <strong>{{ $cliente ?: 'cliente não identificado' }}</strong> a importância de <strong>{{ $moeda($total) }}</strong>
                <span class="extenso">({{ $extenso }})</span>, referente à venda nº {{ $numero }},
                paga em {{ $data($venda->data_recebimento) }}@if ($venda->formaPagamento) por {{ $venda->formaPagamento->nome }}@endif.
            </p>
        @else
            <p class="texto">
                Valor de <strong>{{ $moeda($total) }}</strong> <span class="extenso">({{ $extenso }})</span>
                a pagar @if ($venda->data_vencimento) até <strong>{{ $data($venda->data_vencimento) }}</strong>@else na data combinada @endif
                @if ($venda->formaPagamento) por {{ $venda->formaPagamento->nome }}@endif.
            </p>
        @endif

    </td></tr><tr><td class="base">
        <table class="assinatura">
            <tr>
                <td style="width: 44%">{{ $dataPorExtenso }}</td>
                <td style="width: 6%"></td>
                <td style="width: 50%">
                    <div class="linha">
                        {{ $pago ? $empresaNome : ($cliente ?: 'Cliente') }}
                        <small>{{ $pago ? 'Assinatura de quem recebeu' : 'Assinatura do cliente' }}</small>
                    </div>
                </td>
            </tr>
        </table>

        <div class="rodape">Emitido em {{ $emitidoEm->format('d/m/Y \à\s H:i') }} por {{ $emitidoPor }} · Aureon - Gestão agroindustrial</div>
    </td></tr></table>
@endforeach
</body>
</html>
