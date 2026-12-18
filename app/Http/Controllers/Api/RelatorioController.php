<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use App\Relatorios\Catalogo;
use App\Relatorios\ExportadorExcel;
use App\Relatorios\PastaTemporaria;
use App\Relatorios\Relatorio;
use App\Relatorios\Resultado;
use App\Services\FechamentoService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Relatórios da empresa: catálogo (com os filtros de cada um) e geração em
 * prévia (JSON), PDF ou Excel. Abertos a todos os perfis com acesso à empresa;
 * alguns exigem uma permissão (ex.: fechamento mensal).
 */
class RelatorioController extends Controller
{
    public function __construct(private Catalogo $catalogo) {}

    public function index(Request $request, Empresa $empresa): JsonResponse
    {
        return response()->json(array_map(
            fn (Relatorio $r) => $r->paraCatalogo($empresa),
            $this->catalogo->disponiveis($request->user(), $empresa),
        ));
    }

    public function show(Request $request, Empresa $empresa, string $relatorio, ExportadorExcel $excel): Response
    {
        $tipo = $this->catalogo->encontrar($relatorio);

        abort_if($tipo === null, 404, 'Relatório não encontrado.');
        abort_unless($this->catalogo->permitido($request->user(), $empresa, $tipo), 403, 'Você não tem permissão para gerar este relatório.');

        $formato = $request->validate(['formato' => ['nullable', Rule::in(['json', 'pdf', 'xlsx'])]])['formato'] ?? 'json';
        $filtros = $request->validate($tipo->regras($empresa));

        $resultado = $tipo->gerar($empresa, $filtros)
            ->assinado($request->user()->name, CarbonImmutable::now(FechamentoService::FUSO));

        $arquivo = Str::slug($tipo->titulo().' '.$empresa->nome).'-'.CarbonImmutable::now(FechamentoService::FUSO)->format('Y-m-d');

        return match ($formato) {
            'pdf' => $this->pdf($resultado)->download("{$arquivo}.pdf"),
            'xlsx' => response()
                ->download($excel->gerar($resultado), "{$arquivo}.xlsx", [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ])
                ->deleteFileAfterSend(),
            default => response()->json($resultado->paraArray()),
        };
    }

    /** Renderiza o PDF e numera as páginas (o total só é conhecido após a renderização). */
    private function pdf(Resultado $resultado): \Barryvdh\DomPDF\PDF
    {
        // A pasta temporária vai na configuração: o documento já nasce com ela.
        // Trocar a opção depois não alcança o canvas criado junto com o
        // documento, que só é recriado nos relatórios em paisagem.
        config(['dompdf.options.temp_dir' => PastaTemporaria::caminho()]);

        $pdf = Pdf::setOption('isFontSubsettingEnabled', true)
            ->loadView('relatorios.pdf', ['r' => $resultado])
            ->setPaper('a4', $resultado->paisagem ? 'landscape' : 'portrait');

        $pdf->render();

        $canvas = $pdf->getDomPDF()->getCanvas();
        $fonte = $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 98, $canvas->get_height() - 36, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fonte, 7, [0.54, 0.58, 0.55]);

        return $pdf;
    }
}
