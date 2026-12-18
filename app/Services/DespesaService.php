<?php

namespace App\Services;

use App\Enums\Permissao;
use App\Exceptions\RegraNegocioException;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DespesaService
{
    /** Campos que não podem mudar enquanto o abatimento estiver autorizado. */
    private const CAMPOS_ABATIMENTO = [
        'valor', 'fornecedor_id', 'categoria_id', 'data_competencia', 'descricao', 'status',
    ];

    public function __construct(
        private ClassificacaoCentroCusto $classificacao,
        private ChequeService $cheques,
    ) {}

    /**
     * @param  array<string, mixed>|null  $cheque  dados do cheque emitido, quando a despesa é paga em cheque
     */
    public function salvar(Empresa $empresa, User $usuario, array $dados, ?Despesa $despesa = null, ?array $cheque = null): Despesa
    {
        return DB::transaction(function () use ($empresa, $usuario, $dados, $despesa, $cheque) {
            $empresa->travar();

            $despesa = $despesa?->exists
                ? $empresa->despesas()->lockForUpdate()->findOrFail($despesa->getKey())
                : $empresa->despesas()->make();

            if ($despesa->exists && $despesa->fechamento()->exists()) {
                throw new RegraNegocioException('Esta despesa está vinculada a um fechamento e não pode ser alterada ou excluída.');
            }

            $confirmadoAntes = (bool) $despesa->abatimento_confirmado;
            $confirmar = array_key_exists('abatimento_confirmado', $dados)
                ? (bool) $dados['abatimento_confirmado']
                : $confirmadoAntes;
            unset($dados['abatimento_confirmado']);

            // Só despesas pagas guardam data e forma de pagamento.
            if ($dados['status'] !== 'pago') {
                $dados['data_pagamento'] = null;
                $dados['forma_pagamento_id'] = null;
            }

            $despesa->fill($dados);

            $envolvePagamento = $despesa->status === 'pago' || $despesa->getOriginal('status') === 'pago';
            if ($envolvePagamento
                && $despesa->isDirty(['status', 'data_pagamento', 'forma_pagamento_id'])
                && Gate::forUser($usuario)->denies('executar', [$empresa, Permissao::RegistrarPagamentos])) {
                throw new RegraNegocioException('Usuário sem permissão para registrar ou alterar pagamentos.', status: 403);
            }

            $this->classificacao->validar($empresa, $usuario, $despesa);
            // Inclui despesas criadas já pagas: antes a trava só era gravada quando o
            // atributo já vinha do banco, e uma despesa nova paga ficava destravada.
            if ($envolvePagamento) {
                $despesa->centro_custo_bloqueado = true;
            }

            $categoria = $empresa->categoriasDespesas()->findOrFail($despesa->categoria_id);

            if ($despesa->isDirty('categoria_id') && ! $categoria->ativo) {
                throw new RegraNegocioException('Selecione uma categoria ativa.');
            }

            if ($categoria->tipo === 'fornecedor' && ! $despesa->fornecedor_id) {
                throw new RegraNegocioException('Informe o fornecedor da despesa.');
            }

            if ($categoria->tipo !== 'fornecedor' && $despesa->fornecedor_id) {
                throw new RegraNegocioException('Esta categoria não permite vínculo com fornecedor.');
            }

            if ($despesa->forma_pagamento_id && $despesa->isDirty('forma_pagamento_id')) {
                $formaAtiva = $empresa->formasPagamento()
                    ->whereKey($despesa->forma_pagamento_id)
                    ->where('ativo', true)
                    ->exists();

                if (! $formaAtiva) {
                    throw new RegraNegocioException('Selecione uma forma de pagamento ativa da empresa.');
                }
            }

            if ($confirmadoAntes && $despesa->isDirty(self::CAMPOS_ABATIMENTO)) {
                throw new RegraNegocioException('Revogue a autorização do abatimento antes de alterar esta despesa.');
            }

            $this->definirAbatimento($empresa, $usuario, $despesa, $categoria, $confirmar);

            $despesa->save();

            // Despesa paga em cheque: conta como paga na entrega; o cheque fica para conferir.
            $this->cheques->aplicarEmitido(
                $empresa,
                $usuario,
                'despesa_id',
                $despesa->id,
                $despesa->status === 'pago' && ChequeService::formaEhCheque($empresa, $despesa->forma_pagamento_id),
                ['valor' => $despesa->valor, 'pessoa_id' => $despesa->pessoa_id ?? $despesa->fornecedor_id],
                $cheque,
                exigir: $despesa->wasRecentlyCreated || $despesa->wasChanged(['status', 'forma_pagamento_id']),
            );

            return $despesa->refresh()->load('cheque');
        });
    }

    /**
     * Registra ou corrige o pagamento de uma despesa salva. A despesa sempre termina
     * paga: é assim que o operador informa o pagamento sem poder desfazê-lo.
     *
     * @param  array{data_pagamento: string, forma_pagamento_id: ?string}  $pagamento
     */
    public function registrarPagamento(Empresa $empresa, User $usuario, Despesa $despesa, array $pagamento, ?array $cheque = null): Despesa
    {
        if ($despesa->status === 'cancelado') {
            throw new RegraNegocioException('Despesas canceladas não podem receber pagamento.');
        }

        return $this->salvar($empresa, $usuario, [
            ...$despesa->only(array_diff($despesa->getFillable(), ['centro_custo_id'])),
            'status' => 'pago',
            'data_pagamento' => $pagamento['data_pagamento'],
            'forma_pagamento_id' => $pagamento['forma_pagamento_id'] ?? null,
        ], $despesa, $cheque);
    }

    /**
     * Autoriza ou revoga o abatimento de uma despesa salva, sem alterar os demais
     * dados. É o que o operador com a permissão autorizar_abatimentos pode fazer.
     */
    public function autorizarAbatimento(Empresa $empresa, User $usuario, Despesa $despesa, bool $confirmar): Despesa
    {
        return DB::transaction(function () use ($empresa, $usuario, $despesa, $confirmar) {
            $empresa->travar();

            if ($despesa->fechamento()->exists()) {
                throw new RegraNegocioException('Esta despesa está vinculada a um fechamento e não pode ser alterada ou excluída.');
            }

            $categoria = $empresa->categoriasDespesas()->findOrFail($despesa->categoria_id);

            $this->definirAbatimento($empresa, $usuario, $despesa, $categoria, $confirmar);

            $despesa->save();

            return $despesa->refresh();
        });
    }

    /** Aplica a autorização do abatimento, validando a regra da categoria e a permissão. */
    private function definirAbatimento(Empresa $empresa, User $usuario, Despesa $despesa, CategoriaDespesa $categoria, bool $confirmar): void
    {
        if ($confirmar && $categoria->regra_abatimento !== 'confirmacao_manual') {
            throw new RegraNegocioException('Esta categoria não utiliza confirmação manual de abatimento.');
        }

        if ($confirmar === (bool) $despesa->abatimento_confirmado) {
            return;
        }

        if (Gate::forUser($usuario)->denies('executar', [$empresa, Permissao::AutorizarAbatimentos])) {
            throw new RegraNegocioException('Usuário sem permissão para autorizar abatimentos.', status: 403);
        }

        $despesa->abatimento_confirmado = $confirmar;
        $despesa->abatimento_confirmado_em = $confirmar ? now() : null;
        $despesa->abatimento_confirmado_por = $confirmar ? $usuario->id : null;
    }
}
