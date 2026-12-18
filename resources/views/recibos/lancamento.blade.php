@php
    /** @var \App\Models\Lancamento $lancamento */
    $moeda = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $litros = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
    $preco = fn ($v) => number_format((float) $v, 4, ',', '.');
    $data = fn ($d) => $d ? \Carbon\CarbonImmutable::parse($d)->format('d/m/Y') : '—';
    $empresaNome = $empresa->razao_social ?: $empresa->nome;

    // Só o que tem valor entra na meia folha; a cota consumo aparece sempre.
    $creditos = collect($linhas)->filter(fn ($l, $i) => $i === 0 || $l['litros'] > 0)->values();
    $debitos = collect([
        'Funrural' => $lancamento->funrural,
        ($lancamento->frete_por_litro !== null
            ? 'Frete 1º percurso ('.$litros($lancamento->total_litros).' L × '.$preco($lancamento->frete_por_litro).')'
            : 'Frete 1º percurso') => $lancamento->frete,
        'Fornecimentos' => $lancamento->fornecimentos,
        'Outros descontos' => $lancamento->descontos,
    ])->filter(fn ($v) => (float) $v > 0);

@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Demonstrativo {{ $numero }} - {{ $produtor->nome }}</title>
<style>
    /* Ocupa só a metade de cima da folha A4; o resto fica em branco. */
    @page { margin: 8mm 12mm; }
    * { box-sizing: border-box; }
    body { margin: 0; color: #1f2d25; font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; line-height: 1.3; }

    table.via { width: 100%; height: 132mm; border-collapse: collapse; page-break-inside: avoid; }
    table.via > tbody > tr > td.conteudo { padding: 3mm 1mm 0; vertical-align: top; }
    table.via > tbody > tr > td.base { height: 21mm; padding: 0 1mm 1mm; vertical-align: bottom; }

    .cabecalho { width: 100%; border-collapse: collapse; margin-bottom: 5px; }
    .cabecalho td { padding: 0; vertical-align: middle; }
    .marca { width: 26px; height: 26px; border: 1.5px solid #c9a24a; border-radius: 6px; background: #17392e; color: #d7be88; font-family: 'DejaVu Serif', serif; font-size: 14px; font-weight: bold; text-align: center; line-height: 24px; }
    .empresa { padding-left: 7px !important; }
    .empresa strong { display: block; color: #17392e; font-size: 10px; }
    .empresa span { color: #5f6f66; font-size: 7px; }
    .numero { text-align: right; }
    .numero span { display: block; color: #9a7a2c; font-size: 6px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
    .numero strong { display: block; color: #17392e; font-size: 11.5px; letter-spacing: 1px; }
    .numero small { color: #5f6f66; font-size: 6.5px; }

    .titulo { margin: 0 0 5px; padding: 4px 9px; border-left: 4px solid #c9a24a; background: #17392e; color: #fffefa; }
    .titulo strong { font-family: 'DejaVu Serif', serif; font-size: 10.5px; }
    .titulo span { color: #d7be88; font-size: 7.5px; }

    .grade { width: 100%; border-collapse: collapse; margin-bottom: 5px; border: 1px solid #e4e0d2; background: #f7f4ea; }
    .grade td { padding: 3px 8px; vertical-align: top; }
    .rotulo { display: block; color: #9a7a2c; font-size: 6px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
    .valor { display: block; font-size: 8.5px; font-weight: bold; }

    .colunas { width: 100%; border-collapse: collapse; margin-bottom: 5px; }
    .colunas > tbody > tr > td { padding: 0; vertical-align: top; }
    table.valores { width: 100%; border-collapse: collapse; border: 1px solid #e4e0d2; }
    table.valores th.cabeca { padding: 3px 6px; background: #1d4d35; color: #fff; font-size: 6.5px; letter-spacing: 1px; text-align: left; }
    table.valores th { padding: 2px 6px; background: #f1ede0; color: #3d4b43; font-size: 6px; text-align: right; text-transform: uppercase; }
    table.valores th:first-child, table.valores td:first-child { text-align: left; }
    table.valores td { padding: 2px 6px; border-bottom: 1px solid #ece8da; text-align: right; white-space: nowrap; }
    table.valores tr.soma td { background: #f7f4ea; font-weight: bold; }
    table.valores tr.destaque td { background: #e9f0ea; color: #17392e; font-weight: bold; }
    table.valores td.nenhum { color: #8a958d; text-align: left; }

    .total { width: 100%; border-collapse: collapse; margin-bottom: 5px; border: 1.5px solid #1d4d35; }
    .total td { padding: 4px 9px; vertical-align: middle; }
    .total .rotulo-total { color: #1d4d35; font-size: 7.5px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
    .total .rotulo-total em { display: block; color: #3d4b43; font-size: 7.5px; font-weight: normal; letter-spacing: 0; text-transform: none; }
    .total .valor-total { color: #17392e; font-size: 14px; font-weight: bold; text-align: right; white-space: nowrap; }

    .total tr.abatimento td { padding: 2px 9px; border-top: 1px solid #e4e0d2; font-size: 8px; text-align: right; white-space: nowrap; }
    .total tr.abatimento td:first-child { text-align: left; color: #5f6f66; }
    .total tr.pago td { color: #17392e; font-size: 10px; font-weight: bold; }
    .recibo { margin: 0 0 3px; font-size: 8.5px; }
    .obs { margin: 0 0 3px; color: #5f6f66; font-size: 7.5px; }
    .preenchido { padding: 0 1px; border-bottom: 1px solid #1f2d25; font-weight: bold; }
    .preencher { display: inline-block; min-width: 90px; border-bottom: 1px solid #1f2d25; }
    .curto { min-width: 26px; }

    .assinatura { width: 100%; border-collapse: collapse; margin-bottom: 3px; }
    .assinatura td { padding: 0; vertical-align: bottom; font-size: 7.5px; }
    .assinatura-desenho { height: 30px; margin-bottom: -4px; text-align: center; }
    .assinatura-desenho img { width: 100px; height: 30px; }
    .linha { border-top: 1px solid #1f2d25; padding-top: 2px; text-align: center; }
    .linha small { display: block; color: #5f6f66; font-size: 6.5px; }
    .rodape { color: #8a958d; font-size: 6px; }
</style>
</head>
<body>
    <table class="via"><tr><td class="conteudo">
        <table class="cabecalho">
            <tr>
                <td style="width: 28px"><div class="marca">A</div></td>
                <td class="empresa">
                    <strong>{{ $empresaNome }}</strong>
                    <span>{{ $empresa->nome }}{{ $cnpj ? ' · CNPJ '.$cnpj : '' }}</span>
                </td>
                <td class="numero">
                    <span>Demonstrativo nº</span>
                    <strong>{{ $numero }}</strong>
                    <small>Emitido em {{ $emitidoEm->format('d/m/Y') }}</small>
                </td>
            </tr>
        </table>

        <div class="titulo">
            <strong>Demonstrativo de recebimento de leite</strong>
            <span>· {{ $data($lancamento->periodo_inicio) }} a {{ $data($lancamento->periodo_fim) }}</span>
        </div>

        <table class="grade">
            <tr>
                <td style="width: 50%"><span class="rotulo">Nome</span><span class="valor">{{ $produtor->codigo }} - {{ $produtor->nome }}</span></td>
                <td style="width: 28%"><span class="rotulo">Linha</span><span class="valor">{{ $produtor->linha ?: '—' }}</span></td>
                <td style="width: 22%"><span class="rotulo">Telefone</span><span class="valor">{{ $produtor->telefone ?: '—' }}</span></td>
            </tr>
        </table>

        <table class="colunas">
            <tr>
                <td style="width: 56%; padding-right: 4px">
                    <table class="valores">
                        <tr><th class="cabeca" colspan="4">Crédito de fornecimento</th></tr>
                        <tr>
                            <th></th>
                            <th>Litros</th>
                            <th>R$/L</th>
                            <th>Valor</th>
                        </tr>
                        @foreach ($creditos as $linha)
                            <tr>
                                <td>{{ $linha['descricao'] }}</td>
                                <td>{{ $litros($linha['litros']) }}</td>
                                <td>{{ $preco($linha['preco']) }}</td>
                                <td>{{ $moeda($linha['valor']) }}</td>
                            </tr>
                        @endforeach
                        @if ($creditos->count() > 1)
                            <tr class="soma">
                                <td>Sub-total</td>
                                <td>{{ $litros($lancamento->total_litros) }}</td>
                                <td></td>
                                <td>{{ $moeda($bruto) }}</td>
                            </tr>
                        @endif
                        @if ((float) $lancamento->creditos > 0)
                            <tr>
                                <td colspan="3">Outros créditos</td>
                                <td>{{ $moeda($lancamento->creditos) }}</td>
                            </tr>
                        @endif
                        <tr class="destaque">
                            <td colspan="3">Somas</td>
                            <td>{{ $moeda($somas) }}</td>
                        </tr>
                    </table>
                </td>
                <td style="width: 44%; padding-left: 4px">
                    <table class="valores">
                        <tr><th class="cabeca" colspan="2">Débitos</th></tr>
                        @forelse ($debitos as $descricao => $valor)
                            <tr>
                                <td>{{ $descricao }}</td>
                                <td>{{ $moeda($valor) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="nenhum">Sem descontos</td></tr>
                        @endforelse
                        <tr class="soma">
                            <td>Total de descontos</td>
                            <td>{{ $moeda($lancamento->total_descontos) }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <table class="total">
            <tr>
                <td class="rotulo-total">Líquido a receber <em>({{ ucfirst($extenso) }})</em></td>
                <td class="valor-total">{{ $moeda($liquido) }}</td>
            </tr>
            @if ($pagamento && (float) $pagamento->valor_abatimentos > 0)
                <tr class="abatimento">
                    <td>Abatimentos de despesas do produtor</td>
                    <td>− {{ $moeda($pagamento->valor_abatimentos) }}</td>
                </tr>
                <tr class="abatimento pago">
                    <td>Valor pago</td>
                    <td>{{ $moeda($pagamento->valor) }}</td>
                </tr>
            @endif
        </table>

        @if ($pagamento)
            <p class="recibo">
                <strong>Recibo:</strong> recebi de {{ $empresaNome }} o valor de <strong>{{ $moeda($pagamento->valor) }}</strong>,
                em <span class="preenchido">{{ $data($pagamento->data_pagamento) }}</span>,
                por <span class="preenchido">{{ $pagamento->formaPagamento?->nome }}{{ $pagamento->numero_documento ? ' nº '.$pagamento->numero_documento : '' }}</span>{!! $pagamento->banco ? ', banco <span class="preenchido">'.e($pagamento->banco->codigo.' - '.$pagamento->banco->nome).'</span>' : '' !!}{!! $pagamento->cidade ? ', cidade <span class="preenchido">'.e($pagamento->cidade).'</span>' : '' !!}.
            </p>
        @else
            <p class="recibo">
                <strong>Recibo:</strong> recebi de {{ $empresaNome }} o valor acima, <strong>{{ $moeda($liquido) }}</strong>,
                em <span class="preencher curto">&nbsp;</span>/<span class="preencher curto">&nbsp;</span>/<span class="preencher curto">&nbsp;</span>,
                cheque nº <span class="preencher">&nbsp;</span> banco <span class="preencher">&nbsp;</span> cidade <span class="preencher">&nbsp;</span>.
            </p>
        @endif
        @if ($lancamento->observacoes)
            <p class="obs">Obs.: {{ \Illuminate\Support\Str::limit($lancamento->observacoes, 140) }}</p>
        @endif
    </td></tr><tr><td class="base">
        <table class="assinatura">
            <tr>
                <td style="width: 44%">{{ $dataPorExtenso }}</td>
                <td style="width: 6%"></td>
                <td style="width: 50%">
                    @if ($pagamento?->assinado)
                        <div class="assinatura-desenho"><img src="{{ $pagamento->assinaturaSvg() }}" alt="Assinatura"></div>
                    @endif
                    <div class="linha">
                        {{ $pagamento?->assinado_por ?: $produtor->nome }}
                        <small>Assinatura do produtor</small>
                    </div>
                </td>
            </tr>
        </table>
        <div class="rodape">Emitido em {{ $emitidoEm->format('d/m/Y \à\s H:i') }} por {{ $emitidoPor }} · Aureon - Gestão agroindustrial</div>
    </td></tr></table>
</body>
</html>
