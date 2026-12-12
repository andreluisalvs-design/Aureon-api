<?php

namespace App\Http\Controllers\Api;

use App\Enums\Permissao;
use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Relatorios\PastaTemporaria;
use App\Services\FechamentoService;
use App\Services\PainelService;
use App\Support\Extenso;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Recibo em PDF de um lançamento de produção: o que o produtor entregou no
 * período e o valor apurado. Aberto a quem consulta os lançamentos da empresa.
 */
class ReciboLancamentoController extends Controller
{
    private const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    public function __construct(private PainelService $painel, private FechamentoService $fechamentos) {}

    public function show(Request $request, Empresa $empresa, string $lancamento): Response
    {
        $modelo = $empresa->lancamentos()->with(['fornecedor', 'centroCusto:id,codigo,nome'])->findOrFail($lancamento);
        $agora = CarbonImmutable::now(FechamentoService::FUSO);

        $competencia = $this->painel->competenciaDe(CarbonImmutable::parse($modelo->periodo_fim->toDateString()));
        $fechada = $empresa->fechamentos()
            ->where('status', 'fechado')
            ->whereDate('competencia', $competencia->toDateString())
            ->exists();

        $bruto = round((float) $modelo->quantidade_litros * (float) $modelo->preco_litro, 2);
        $liquido = round($bruto + (float) $modelo->creditos - (float) $modelo->descontos, 2);

        // PIX e dados bancários só para quem pode vê-los no cadastro.
        $verDadosBancarios = Gate::allows('executar', [$empresa, Permissao::VisualizarDadosBancariosFornecedores]);

        $numero = strtoupper(substr(str_replace('-', '', $modelo->id), -8));

        $dados = [
            'empresa' => $empresa,
            'cnpj' => $this->cnpj($empresa->cnpj),
            'lancamento' => $modelo,
            'produtor' => $modelo->fornecedor,
            'numero' => $numero,
            'bruto' => $bruto,
            'liquido' => $liquido,
            'extenso' => $liquido >= 0 ? Extenso::reais($liquido) : 'menos '.Extenso::reais(abs($liquido)),
            'competencia' => ucfirst(self::MESES[$competencia->month - 1]).'/'.$competencia->year,
            'fechada' => $fechada,
            'dadosBancarios' => $verDadosBancarios ? $modelo->fornecedor->dados_bancarios : null,
            'emitidoEm' => $agora,
            'emitidoPor' => $request->user()->name,
            'dataPorExtenso' => $agora->day.' de '.self::MESES[$agora->month - 1].' de '.$agora->year,
        ];

        // A pasta temporária vai na configuração antes de o documento nascer (ver RelatorioController).
        config(['dompdf.options.temp_dir' => PastaTemporaria::caminho()]);

        return Pdf::setOption('isFontSubsettingEnabled', true)
            ->loadView('recibos.lancamento', $dados)
            ->setPaper('a4', 'portrait')
            ->download("recibo-{$numero}-{$modelo->fornecedor->codigo}.pdf");
    }

    private function cnpj(?string $cnpj): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $cnpj);

        return strlen($digitos) === 14
            ? vsprintf('%s.%s.%s/%s-%s', [substr($digitos, 0, 2), substr($digitos, 2, 3), substr($digitos, 5, 3), substr($digitos, 8, 4), substr($digitos, 12, 2)])
            : $cnpj;
    }
}
