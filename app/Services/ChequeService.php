<?php

namespace App\Services;

use App\Exceptions\RegraNegocioException;
use App\Models\Cheque;
use App\Models\Empresa;
use App\Models\FormaPagamento;
use App\Models\User;
use App\Models\Venda;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Regras dos cheques:
 * - Recebido: entra pela venda (ou avulso) e a venda só fica paga quando todos os
 *   cheques dela estiverem compensados e cobrirem o total. Desmarcar a compensação
 *   ou devolver o cheque volta a venda para "a receber".
 * - Emitido: nasce do pagamento de uma despesa ou do leite. Esses pagamentos contam
 *   na entrega do cheque; a compensação só acompanha a saída do dinheiro da conta.
 */
class ChequeService
{
    /** A forma de pagamento é cheque? Reconhecida pelo nome ("Cheque", "Cheque pré"...). */
    public static function ehCheque(?FormaPagamento $forma): bool
    {
        return $forma !== null && Str::contains(Str::lower(Str::ascii($forma->nome)), 'cheque');
    }

    public static function formaEhCheque(Empresa $empresa, ?string $formaId): bool
    {
        return $formaId !== null && self::ehCheque($empresa->formasPagamento()->find($formaId));
    }

    /** Cheque recebido, avulso ou de uma venda a receber. */
    public function registrarRecebido(Empresa $empresa, User $usuario, array $dados): Cheque
    {
        return DB::transaction(function () use ($empresa, $usuario, $dados) {
            $venda = null;
            if (! empty($dados['venda_id'])) {
                $venda = $empresa->vendas()->lockForUpdate()->findOrFail($dados['venda_id']);
                if ($venda->status !== 'a_receber') {
                    throw new RegraNegocioException($venda->status === 'cancelado'
                        ? 'Venda cancelada não pode receber cheque.'
                        : 'Esta venda já está paga.');
                }
                $dados['pessoa_id'] ??= $venda->cliente_id;
            }

            $this->recusarDuplicado($empresa, $dados);

            $cheque = $empresa->cheques()->make([...$dados, 'tipo' => 'recebido']);
            $cheque->registrado_por = $usuario->id;
            $cheque->save();

            if ($venda) {
                $this->sincronizarVenda($venda);
            }

            return $this->completo($cheque);
        });
    }

    /** Corrige os dados de um cheque ainda não compensado. */
    public function atualizar(Empresa $empresa, Cheque $cheque, array $dados): Cheque
    {
        return DB::transaction(function () use ($empresa, $cheque, $dados) {
            $cheque = $empresa->cheques()->lockForUpdate()->findOrFail($cheque->id);
            if ($cheque->compensado_em !== null) {
                throw new RegraNegocioException('Desmarque a compensação antes de corrigir o cheque.');
            }

            // Cheque emitido por um pagamento: valor e favorecido vêm do pagamento.
            if ($cheque->despesa_id || $cheque->lancamento_id) {
                unset($dados['valor'], $dados['pessoa_id']);
            }
            unset($dados['tipo'], $dados['venda_id']);

            if ($cheque->tipo === 'recebido') {
                $this->recusarDuplicado($empresa, [...$cheque->only(['numero', 'banco_id', 'conta']), ...$dados], $cheque->id);
            }

            $cheque->fill($dados)->save();

            if ($cheque->venda_id) {
                $this->sincronizarVenda($cheque->venda()->firstOrFail());
            }

            return $this->completo($cheque);
        });
    }

    /** Marca (com a data) ou desmarca (data nula) a compensação. */
    public function compensar(Empresa $empresa, Cheque $cheque, ?string $data): Cheque
    {
        return DB::transaction(function () use ($empresa, $cheque, $data) {
            $cheque = $empresa->cheques()->lockForUpdate()->findOrFail($cheque->id);
            if ($data !== null && $cheque->devolvido_em !== null) {
                throw new RegraNegocioException('Cheque devolvido não pode ser compensado. Desfaça a devolução antes.');
            }

            $cheque->forceFill(['compensado_em' => $data])->save();

            if ($cheque->venda_id) {
                $this->sincronizarVenda($cheque->venda()->firstOrFail());
            }

            return $this->completo($cheque);
        });
    }

    /** Registra (com data e motivo) ou desfaz (data nula) a devolução. */
    public function devolver(Empresa $empresa, Cheque $cheque, ?string $data, ?string $motivo): Cheque
    {
        return DB::transaction(function () use ($empresa, $cheque, $data, $motivo) {
            $cheque = $empresa->cheques()->lockForUpdate()->findOrFail($cheque->id);
            if ($data !== null && $cheque->compensado_em !== null) {
                throw new RegraNegocioException('Cheque compensado não pode ser devolvido. Desmarque a compensação antes.');
            }

            $cheque->forceFill([
                'devolvido_em' => $data,
                'motivo_devolucao' => $data === null ? null : $motivo,
            ])->save();

            if ($cheque->venda_id) {
                $this->sincronizarVenda($cheque->venda()->firstOrFail());
            }

            return $this->completo($cheque);
        });
    }

    public function excluir(Empresa $empresa, Cheque $cheque): void
    {
        DB::transaction(function () use ($empresa, $cheque) {
            $cheque = $empresa->cheques()->lockForUpdate()->findOrFail($cheque->id);
            if ($cheque->compensado_em !== null) {
                throw new RegraNegocioException('Cheque compensado não pode ser excluído. Desmarque a compensação antes.');
            }
            if ($cheque->despesa_id) {
                throw new RegraNegocioException('Este cheque pagou uma despesa. Para retirá-lo, mude a forma de pagamento da despesa.');
            }
            if ($cheque->lancamento_id) {
                throw new RegraNegocioException('Este cheque pagou um produtor. Para retirá-lo, corrija ou desfaça o pagamento no lançamento.');
            }

            $venda = $cheque->venda_id ? $cheque->venda()->firstOrFail() : null;
            $cheque->delete();

            if ($venda) {
                $this->sincronizarVenda($venda);
            }
        });
    }

    /**
     * Cria, atualiza ou remove o cheque emitido por um pagamento (despesa ou leite).
     *
     * @param  'despesa_id'|'lancamento_id'  $campo
     * @param  array{valor: string|float, pessoa_id: ?string, numero?: ?string, banco_id?: ?string}  $base  dados que vêm do próprio pagamento
     * @param  array<string, mixed>|null  $dados  dados do cheque informados no formulário
     */
    public function aplicarEmitido(Empresa $empresa, ?User $usuario, string $campo, string $id, bool $usaCheque, array $base, ?array $dados, bool $exigir = true): ?Cheque
    {
        $existente = $empresa->cheques()->where($campo, $id)->lockForUpdate()->first();

        // Pagamento em cheque gravado antes deste módulo: segue sem cheque até alguém informá-lo.
        if ($usaCheque && ! $existente && $dados === null && ! $exigir) {
            return null;
        }

        if (! $usaCheque) {
            if ($existente) {
                if ($existente->compensado_em !== null) {
                    throw new RegraNegocioException('O cheque deste pagamento já foi compensado. Desmarque a compensação em Cheques antes de mudar o pagamento.');
                }
                $existente->delete();
            }

            return null;
        }

        $valores = [
            ...array_filter($dados ?? [], fn ($valor) => $valor !== null),
            ...array_filter($base, fn ($valor) => $valor !== null),
            'pessoa_id' => $base['pessoa_id'] ?? null,
        ];
        unset($valores['tipo'], $valores['venda_id'], $valores['titular_nome'], $valores['titular_documento']);

        $cheque = $existente ?? $empresa->cheques()->make(['tipo' => 'emitido']);
        $cheque->fill($valores);
        $cheque->forceFill([$campo => $id]);

        if (! $cheque->numero || ! $cheque->data_bom_para) {
            throw new RegraNegocioException('Informe o número do cheque e a data para quando ele é (bom para).');
        }
        if ($existente && $existente->compensado_em !== null && $cheque->isDirty('valor')) {
            throw new RegraNegocioException('O cheque deste pagamento já foi compensado: o valor não pode mudar.');
        }
        if (! $existente) {
            $cheque->registrado_por = $usuario?->id;
        }

        $cheque->save();

        return $cheque;
    }

    /**
     * A venda com cheques fica paga só quando nenhum cheque está pendente e os
     * compensados cobrem o total. A data do pagamento é a da última compensação.
     */
    public function sincronizarVenda(Venda $venda): void
    {
        $venda = Venda::query()->lockForUpdate()->findOrFail($venda->id);
        if ($venda->status === 'cancelado') {
            return;
        }

        $cheques = $venda->cheques()->get();
        if ($cheques->isEmpty()) {
            return;
        }

        $pendentes = $cheques->filter(fn (Cheque $c) => $c->compensado_em === null && $c->devolvido_em === null);
        $compensados = $cheques->filter(fn (Cheque $c) => $c->compensado_em !== null);
        $totalCompensado = round((float) $compensados->sum('valor'), 2);

        $paga = $pendentes->isEmpty() && $compensados->isNotEmpty() && $totalCompensado >= (float) $venda->valor_total;

        $venda->forceFill($paga
            ? ['status' => 'recebido', 'data_recebimento' => $compensados->max(fn (Cheque $c) => $c->compensado_em->toDateString())]
            : ['status' => 'a_receber', 'data_recebimento' => null]
        )->save();
    }

    public function completo(Cheque $cheque): Cheque
    {
        return $cheque->refresh()->load([
            'banco:id,codigo,nome',
            'pessoa:id,codigo,nome',
            'venda:id,numero,valor_total,status,data_venda',
            'despesa:id,descricao,valor,status',
            'lancamento:id,fornecedor_id,periodo_inicio,periodo_fim',
            'lancamento.fornecedor:id,codigo,nome',
        ]);
    }

    /** Mesmo número, banco e conta já cadastrados como recebidos. */
    private function recusarDuplicado(Empresa $empresa, array $dados, ?string $ignorar = null): void
    {
        $existe = $empresa->cheques()
            ->where('tipo', 'recebido')
            ->where('numero', $dados['numero'] ?? '')
            ->where('banco_id', $dados['banco_id'] ?? null)
            ->where('conta', $dados['conta'] ?? null)
            ->when($ignorar, fn ($q) => $q->whereKeyNot($ignorar))
            ->exists();

        if ($existe) {
            throw new RegraNegocioException('Este cheque (mesmo número, banco e conta) já está cadastrado.');
        }
    }
}
