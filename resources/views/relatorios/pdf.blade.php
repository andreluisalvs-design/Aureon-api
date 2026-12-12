@php
    /** @var \App\Relatorios\Resultado $r */
    $formatar = function ($valor, string $tipo) {
        if ($valor === null || $valor === '') {
            return '';
        }
        if (! is_numeric($valor)) {
            return $valor;
        }
        return match ($tipo) {
            'inteiro' => number_format((float) $valor, 0, ',', '.'),
            'litros', 'quilos' => rtrim(rtrim(number_format((float) $valor, 3, ',', '.'), '0'), ','),
            'moeda' => 'R$ '.number_format((float) $valor, 2, ',', '.'),
            'preco' => 'R$ '.number_format((float) $valor, 4, ',', '.'),
            'percentual' => number_format((float) $valor * 100, 1, ',', '.').'%',
            default => $valor,
        };
    };
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>{{ $r->titulo }} - {{ $r->empresa }}</title>
<style>
    @page { margin: 24px 28px 46px; }
    * { box-sizing: border-box; }
    body { margin: 0; color: #1f2d25; font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; }

    .rodape { position: fixed; bottom: -30px; left: 0; right: 0; height: 18px; border-top: 1px solid #e4e0d2; padding-top: 5px; color: #8a958d; font-size: 8px; }

    .cabecalho { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
    .cabecalho td { vertical-align: middle; padding: 0; }
    .marca { width: 38px; height: 38px; border: 1.5px solid #c9a24a; border-radius: 9px; background: #17392e; color: #d7be88; font-family: 'DejaVu Serif', serif; font-size: 20px; font-weight: bold; text-align: center; line-height: 36px; }
    .marca-texto { padding-left: 10px !important; }
    .marca-texto strong { display: block; color: #17392e; font-size: 13px; letter-spacing: 2px; }
    .marca-texto span { color: #9a7a2c; font-size: 7.5px; letter-spacing: 1.5px; text-transform: uppercase; }
    .geracao { text-align: right; color: #5f6f66; font-size: 8.5px; line-height: 1.5; }
    .geracao strong { color: #1f2d25; font-size: 10px; }

    .titulo { margin: 0 0 12px; padding: 10px 14px; border-left: 4px solid #c9a24a; background: #17392e; color: #fffefa; }
    .titulo h1 { margin: 0; font-family: 'DejaVu Serif', serif; font-size: 15px; font-weight: bold; }
    .titulo p { margin: 3px 0 0; color: #d7be88; font-size: 9px; }

    .filtros { width: 100%; border-collapse: collapse; margin-bottom: 12px; border: 1px solid #e4e0d2; background: #f7f4ea; }
    .filtros td { padding: 6px 10px; vertical-align: top; width: 25%; }
    .filtros .rotulo { display: block; color: #9a7a2c; font-size: 7px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
    .filtros .valor { display: block; margin-top: 2px; color: #1f2d25; font-size: 9.5px; font-weight: bold; }

    .resumo { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 12px; }
    .resumo td { padding: 7px 10px; border: 1px solid #e4e0d2; border-radius: 6px; background: #fff; }
    .resumo .rotulo { display: block; color: #5f6f66; font-size: 8px; }
    .resumo .valor { display: block; margin-top: 2px; color: #1d4d35; font-size: 13px; font-weight: bold; }

    table.dados { width: 100%; border-collapse: collapse; }
    table.dados thead { display: table-header-group; }
    table.dados th { padding: 6px 6px; background: #1d4d35; color: #fff; font-size: 7.5px; font-weight: bold; letter-spacing: .5px; text-align: left; text-transform: uppercase; }
    table.dados td { padding: 5px 6px; border-bottom: 1px solid #ece8da; }
    table.dados tbody tr:nth-child(even) td { background: #faf8f1; }
    table.dados tr { page-break-inside: avoid; }
    table.dados .num { text-align: right; white-space: nowrap; }
    table.dados tfoot td { padding: 7px 6px; border-top: 1.5px solid #1d4d35; background: #efe9d8; font-weight: bold; }

    .vazio { padding: 24px; border: 1px dashed #d3cdb8; color: #5f6f66; text-align: center; }
    .observacao { margin-top: 10px; color: #5f6f66; font-size: 8px; font-style: italic; }
</style>
</head>
<body>
    <div class="rodape">
        Aureon · {{ $r->empresa }} · {{ $r->titulo }}
    </div>

    <table class="cabecalho">
        <tr>
            <td style="width: 40px"><div class="marca">A</div></td>
            <td class="marca-texto"><strong>AUREON</strong><span>Gestão agroindustrial</span></td>
            <td class="geracao">
                <strong>{{ $r->empresa }}</strong><br>
                Gerado em {{ $r->geradoEm?->format('d/m/Y \à\s H:i') }}@if ($r->geradoPor) por {{ $r->geradoPor }}@endif
            </td>
        </tr>
    </table>

    <div class="titulo">
        <h1>{{ $r->titulo }}</h1>
        <p>{{ count($r->linhas) }} {{ count($r->linhas) === 1 ? 'registro' : 'registros' }}</p>
    </div>

    @if ($r->filtros !== [])
        <table class="filtros">
            @foreach (array_chunk($r->filtros, 4) as $grupo)
                <tr>
                    @foreach ($grupo as $filtro)
                        <td><span class="rotulo">{{ $filtro['rotulo'] }}</span><span class="valor">{{ $filtro['valor'] }}</span></td>
                    @endforeach
                    @for ($i = count($grupo); $i < 4; $i++)<td></td>@endfor
                </tr>
            @endforeach
        </table>
    @endif

    @if ($r->resumo !== [])
        <table class="resumo">
            <tr>
                @foreach ($r->resumo as $item)
                    <td><span class="rotulo">{{ $item['rotulo'] }}</span><span class="valor">{{ $formatar($item['valor'], $item['tipo']) }}</span></td>
                @endforeach
            </tr>
        </table>
    @endif

    @if ($r->linhas === [])
        <div class="vazio">Nenhum registro encontrado para os filtros informados.</div>
    @else
        <table class="dados">
            <thead>
                <tr>
                    @foreach ($r->colunas as $coluna)
                        <th class="{{ $coluna->numerica() ? 'num' : '' }}">{{ $coluna->titulo }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($r->linhas as $linha)
                    <tr>
                        @foreach ($r->colunas as $coluna)
                            <td class="{{ $coluna->numerica() ? 'num' : '' }}">{{ $formatar($linha[$coluna->chave] ?? null, $coluna->tipo) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
            @if ($r->totais !== [])
                <tfoot>
                    <tr>
                        @foreach ($r->colunas as $coluna)
                            @php $total = $r->totais[$coluna->chave] ?? null; @endphp
                            <td class="{{ $coluna->numerica() && is_numeric($total) ? 'num' : '' }}">{{ is_numeric($total) ? $formatar($total, $coluna->tipo) : $total }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    @endif

    @if ($r->observacao)
        <p class="observacao">{{ $r->observacao }}</p>
    @endif
</body>
</html>
