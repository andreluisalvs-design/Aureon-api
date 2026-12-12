<?php

namespace App\Services;

use App\Exceptions\RegraNegocioException;
use App\Models\Empresa;
use App\Models\Lancamento;
use App\Models\PagamentoLancamento;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pagamento ao produtor de um lançamento. O valor pago é o líquido a receber do
 * demonstrativo menos as despesas do produtor que o fechamento abate na mesma
 * competência (calculado no momento do registro). Enquanto houver pagamento, o lançamento
 * não pode ser alterado nem excluído (ver LancamentoService).
 */
class PagamentoLancamentoService
{
    public function __construct(
        private readonly FechamentoService $fechamentos,
        private readonly PainelService $painel,
    ) {}

    /**
     * Quanto pagar: líquido do demonstrativo menos os abatimentos de despesas do
     * produtor na competência do lançamento. Os abatimentos já descontados em
     * outro pagamento do mesmo produtor e competência não se repetem.
     *
     * @return array{liquido: float, abatimentos: float, despesas_total: float, ja_abatido: float, valor: float, competencia: string, despesas: list<array{descricao: string, valor: float}>}
     */
    public function calcular(Empresa $empresa, Lancamento $lancamento): array
    {
        $liquido = $lancamento->liquido();
        $competencia = $this->painel->competenciaDe(CarbonImmutable::parse($lancamento->periodo_fim->toDateString()));
        [$inicio, $fim] = $this->fechamentos->periodo($competencia);

        // Já fechado: valem as despesas que o fechamento abateu deste produtor.
        $fechadoNo = DB::table('fechamentos_lancamentos')->where('lancamento_id', $lancamento->id)->value('fechamento_fornecedor_id');
        $despesas = $fechadoNo
            ? DB::table('fechamentos_despesas')->where('fechamento_fornecedor_id', $fechadoNo)
                ->orderBy('data_competencia')->get(['descricao', 'valor'])
            : $this->fechamentos->despesasElegiveis($empresa, $competencia)
                ->where('despesas.fornecedor_id', $lancamento->fornecedor_id)
                ->orderBy('despesas.data_competencia')
                ->toBase()->get(['despesas.descricao', 'despesas.valor']);

        $despesas = $despesas->map(fn ($d) => ['descricao' => (string) $d->descricao, 'valor' => (float) $d->valor])->values()->all();
        $total = round(array_sum(array_column($despesas, 'valor')), 2);

        $jaAbatido = (float) DB::table('pagamentos_lancamentos as p')
            ->join('lancamentos as l', 'l.id', '=', 'p.lancamento_id')
            ->where('p.empresa_id', $empresa->id)
            ->where('l.fornecedor_id', $lancamento->fornecedor_id)
            ->whereBetween('l.periodo_fim', [$inicio, $fim])
            ->where('l.id', '<>', $lancamento->id)
            ->sum('p.valor_abatimentos');

        $abatimentos = round(min(max(0, $total - $jaAbatido), max(0, $liquido)), 2);

        return [
            'competencia' => $competencia->toDateString(),
            'liquido' => $liquido,
            'despesas_total' => $total,
            'ja_abatido' => round($jaAbatido, 2),
            'abatimentos' => $abatimentos,
            'valor' => round($liquido - $abatimentos, 2),
            'despesas' => $despesas,
        ];
    }

    /** Registra ou corrige o pagamento. */
    public function registrar(Empresa $empresa, User $usuario, Lancamento $lancamento, array $dados): PagamentoLancamento
    {
        return DB::transaction(function () use ($empresa, $usuario, $lancamento, $dados) {
            $empresa->travar();
            /** @var Lancamento $lancamento */
            $lancamento = $empresa->lancamentos()->lockForUpdate()->findOrFail($lancamento->getKey());

            $liquido = $lancamento->liquido();
            if ($liquido <= 0) {
                throw new RegraNegocioException('Este lançamento não tem valor a pagar: os descontos são iguais ou maiores que o valor do leite.');
            }

            $calculo = $this->calcular($empresa, $lancamento);
            $pagamento = $lancamento->pagamento()->firstOrNew();
            $pagamento->fill([...$dados, 'valor' => $calculo['valor'], 'valor_abatimentos' => $calculo['abatimentos']]);
            $pagamento->empresa_id = $empresa->id;
            $pagamento->registrado_por = $usuario->id;
            $pagamento->save();

            return $this->completo($pagamento);
        });
    }

    public function desfazer(Empresa $empresa, Lancamento $lancamento): void
    {
        DB::transaction(function () use ($empresa, $lancamento) {
            $empresa->travar();
            $pagamento = $lancamento->pagamento()->lockForUpdate()->first();

            if (! $pagamento) {
                throw new RegraNegocioException('Este lançamento ainda não foi pago.');
            }

            $pagamento->delete();
        });
    }

    /** Pagamento com forma, banco e a imagem da assinatura, para a tela e o recibo. */
    public function completo(PagamentoLancamento $pagamento): PagamentoLancamento
    {
        return $pagamento->load(['formaPagamento:id,nome', 'banco:id,codigo,nome', 'registradoPor:id,name'])
            ->makeVisible('assinatura');
    }
}
