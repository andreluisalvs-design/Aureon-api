@php
    /** @var \App\Models\Lancamento $lancamento */
    $moeda = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $litros = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
    $data = fn ($d) => $d ? \Carbon\CarbonImmutable::parse($d)->format('d/m/Y') : '—';
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Recibo {{ $numero }} - {{ $produtor->nome }}</title>
<style>
    @page { margin: 30px 36px 48px; }
    * { box-sizing: border-box; }
    body { margin: 0; color: #1f2d25; font-family: 'DejaVu Sans', sans-serif; font-size: 10px; line-height: 1.45; }

    .rodape { position: fixed; bottom: -32px; left: 0; right: 0; border-top: 1px solid #e4e0d2; padding-top: 5px; color: #8a958d; font-size: 7.5px; }

    .cabecalho { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
    .cabecalho td { vertical-align: middle; padding: 0; }
    .marca { width: 38px; height: 38px; border: 1.5px solid #c9a24a; border-radius: 9px; background: #17392e; color: #d7be88; font-family: 'DejaVu Serif', serif; font-size: 20px; font-weight: bold; text-align: center; line-height: 36px; }
    .empresa { padding-left: 10px !important; }
    .empresa strong { display: block; color: #17392e; font-size: 12.5px; }
    .empresa span { color: #5f6f66; font-size: 8.5px; }
    .numero { text-align: right; }
    .numero span { display: block; color: #9a7a2c; font-size: 7.5px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
    .numero strong { display: block; color: #17392e; font-size: 15px; letter-spacing: 1px; }
    .numero small { color: #5f6f66; font-size: 8px; }

    .titulo { margin: 0 0 14px; padding: 11px 14px; border-left: 4px solid #c9a24a; background: #17392e; color: #fffefa; }
    .titulo h1 { margin: 0; font-family: 'DejaVu Serif', serif; font-size: 15px; }
    .titulo p { margin: 3px 0 0; color: #d7be88; font-size: 9px; }

    .declaracao { margin: 0 0 14px; font-size: 10.5px; }

    .grade { width: 100%; border-collapse: collapse; margin-bottom: 14px; border: 1px solid #e4e0d2; background: #f7f4ea; }
    .grade td { width: 33.33%; padding: 7px 10px; vertical-align: top; border-bottom: 1px solid #ece8da; }
    .grade tr:last-child td { border-bottom: 0; }
    .rotulo { display: block; color: #9a7a2c; font-size: 7px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
    .valor { display: block; margin-top: 2px; color: #1f2d25; font-size: 10px; font-weight: bold; }

    table.valores { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    table.valores th { padding: 7px 8px; background: #1d4d35; color: #fff; font-size: 7.5px; letter-spacing: .5px; text-align: right; text-transform: uppercase; }
    table.valores th:first-child, table.valores td:first-child { text-align: left; }
    table.valores td { padding: 8px; border-bottom: 1px solid #ece8da; text-align: right; white-space: nowrap; }

    .total { width: 100%; border-collapse: collapse; margin-bottom: 14px; border: 1.5px solid #1d4d35; }
    .total td { padding: 10px 12px; vertical-align: middle; }
    .total .rotulo-total { color: #1d4d35; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
    .total .valor-total { color: #17392e; font-size: 18px; font-weight: bold; text-align: right; white-space: nowrap; }
    .extenso { padding: 7px 12px !important; border-top: 1px solid #e4e0d2; background: #faf8f1; color: #3d4b43; font-style: italic; }

    .aviso { margin-bottom: 14px; padding: 8px 10px; border: 1px solid #e8d9b0; background: #fbf6e6; color: #6b5420; font-size: 8.5px; }
    .bloco { margin-bottom: 12px; }
    .bloco p { margin: 2px 0 0; white-space: pre-line; }

    .assinaturas { width: 100%; border-collapse: collapse; margin-top: 46px; }
    .assinaturas td { width: 50%; padding: 0 18px; text-align: center; vertical-align: top; }
    .linha { border-top: 1px solid #1f2d25; padding-top: 5px; font-size: 9px; }
    .linha small { display: block; color: #5f6f66; font-size: 8px; }
    .local { margin-top: 26px; text-align: right; color: #3d4b43; }
</style>
</head>
<body>
    <div class="rodape">
        Recibo nº {{ $numero }} · emitido em {{ $emitidoEm->format('d/m/Y \à\s H:i') }} por {{ $emitidoPor }} · Aureon - Gestão agroindustrial
    </div>

    <table class="cabecalho">
        <tr>
            <td style="width: 40px"><div class="marca">A</div></td>
            <td class="empresa">
                <strong>{{ $empresa->razao_social ?: $empresa->nome }}</strong>
                <span>{{ $empresa->nome }}@if ($cnpj) · CNPJ {{ $cnpj }}@endif</span>
            </td>
            <td class="numero">
                <span>Recibo nº</span>
                <strong>{{ $numero }}</strong>
                <small>Emitido em {{ $emitidoEm->format('d/m/Y') }}</small>
            </td>
        </tr>
    </table>

    <div class="titulo">
        <h1>Recibo de entrega de leite</h1>
        <p>Período de {{ $data($lancamento->periodo_inicio) }} a {{ $data($lancamento->periodo_fim) }} · Competência {{ $competencia }}</p>
    </div>

    <p class="declaracao">
        Declaramos que <strong>{{ $produtor->nome }}</strong> (código {{ $produtor->codigo }}) entregou
        <strong>{{ $litros($lancamento->quantidade_litros) }} litros</strong> de leite a {{ $empresa->razao_social ?: $empresa->nome }}
        no período de {{ $data($lancamento->periodo_inicio) }} a {{ $data($lancamento->periodo_fim) }}, com valor líquido apurado de
        <strong>{{ $moeda($liquido) }}</strong>, conforme o detalhamento abaixo.
    </p>

    <table class="grade">
        <tr>
            <td><span class="rotulo">Produtor</span><span class="valor">{{ $produtor->codigo }} - {{ $produtor->nome }}</span></td>
            <td><span class="rotulo">Linha de coleta</span><span class="valor">{{ $produtor->linha ?: '—' }}</span></td>
            <td><span class="rotulo">Telefone</span><span class="valor">{{ $produtor->telefone ?: '—' }}</span></td>
        </tr>
        <tr>
            <td><span class="rotulo">Competência</span><span class="valor">{{ $competencia }} ({{ $fechada ? 'fechada' : 'em aberto' }})</span></td>
            <td><span class="rotulo">Centro de custos</span><span class="valor">{{ $lancamento->centroCusto ? $lancamento->centroCusto->codigo.' - '.$lancamento->centroCusto->nome : '—' }}</span></td>
            <td><span class="rotulo">Emitido por</span><span class="valor">{{ $emitidoPor }}</span></td>
        </tr>
    </table>

    <table class="valores">
        <thead>
            <tr>
                <th>Descrição</th>
                <th>Litros</th>
                <th>Preço por litro</th>
                <th>Valor bruto</th>
                <th>Créditos</th>
                <th>Descontos</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Leite entregue no período</td>
                <td>{{ $litros($lancamento->quantidade_litros) }} L</td>
                <td>R$ {{ number_format((float) $lancamento->preco_litro, 4, ',', '.') }}</td>
                <td>{{ $moeda($bruto) }}</td>
                <td>{{ $moeda($lancamento->creditos) }}</td>
                <td>{{ $moeda($lancamento->descontos) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="total">
        <tr>
            <td class="rotulo-total">Valor líquido do lançamento</td>
            <td class="valor-total">{{ $moeda($liquido) }}</td>
        </tr>
        <tr>
            <td colspan="2" class="extenso">({{ ucfirst($extenso) }})</td>
        </tr>
    </table>

    @unless ($fechada)
        <div class="aviso">
            Competência em aberto: o valor pago ao produtor é apurado no fechamento mensal, que também desconta
            adiantamentos e insumos autorizados. Este recibo comprova a entrega e o valor deste lançamento.
        </div>
    @endunless

    @if ($lancamento->observacoes)
        <div class="bloco">
            <span class="rotulo">Observações</span>
            <p>{{ $lancamento->observacoes }}</p>
        </div>
    @endif

    @if ($dadosBancarios)
        <div class="bloco">
            <span class="rotulo">PIX / dados bancários do produtor</span>
            <p>{{ $dadosBancarios }}</p>
        </div>
    @endif

    <p class="local">________________________, {{ $dataPorExtenso }}.</p>

    <table class="assinaturas">
        <tr>
            <td>
                <div class="linha">
                    {{ $produtor->nome }}
                    <small>Produtor</small>
                </div>
            </td>
            <td>
                <div class="linha">
                    {{ $empresa->razao_social ?: $empresa->nome }}
                    <small>Responsável pelo recebimento</small>
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
