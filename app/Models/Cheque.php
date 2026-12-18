<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cheque recebido de um cliente ou emitido pelo laticínio. O CPF/CNPJ do titular
 * só sai completo para quem tem a permissão visualizar_documentos_cheques: na
 * resposta da API vai em "titular_documento_exibido" (ver exibirDocumento).
 */
class Cheque extends Model
{
    use HasUuids;

    public const TIPOS = ['recebido', 'emitido'];

    protected $table = 'cheques';

    protected $fillable = [
        'tipo', 'numero', 'banco_id', 'agencia', 'conta', 'valor', 'data_emissao', 'data_bom_para',
        'titular_nome', 'titular_documento', 'pessoa_id', 'venda_id', 'observacoes',
    ];

    protected $hidden = ['titular_documento', 'registrado_por'];

    protected $appends = ['situacao'];

    protected function casts(): array
    {
        return [
            'valor' => 'decimal:2',
            'data_emissao' => 'date:Y-m-d',
            'data_bom_para' => 'date:Y-m-d',
            'compensado_em' => 'date:Y-m-d',
            'devolvido_em' => 'date:Y-m-d',
        ];
    }

    /** compensado, devolvido ou a_compensar. */
    public function getSituacaoAttribute(): string
    {
        return match (true) {
            $this->compensado_em !== null => 'compensado',
            $this->devolvido_em !== null => 'devolvido',
            default => 'a_compensar',
        };
    }

    /** Coloca o documento do titular na resposta, completo ou mascarado. */
    public function exibirDocumento(bool $completo): static
    {
        $this->setAttribute('titular_documento_exibido', self::documentoFormatado($this->titular_documento, $completo));

        return $this;
    }

    public static function documentoFormatado(?string $documento, bool $completo): ?string
    {
        if ($documento === null || $documento === '') {
            return null;
        }

        if (strlen($documento) === 11) {
            $formatado = substr($documento, 0, 3).'.'.substr($documento, 3, 3).'.'.substr($documento, 6, 3).'-'.substr($documento, 9, 2);

            return $completo ? $formatado : '***.'.substr($documento, 3, 3).'.'.substr($documento, 6, 3).'-**';
        }

        $formatado = substr($documento, 0, 2).'.'.substr($documento, 2, 3).'.'.substr($documento, 5, 3).'/'.substr($documento, 8, 4).'-'.substr($documento, 12, 2);

        return $completo ? $formatado : '**.'.substr($documento, 2, 3).'.'.substr($documento, 5, 3).'/****-**';
    }

    public function banco(): BelongsTo
    {
        return $this->belongsTo(Banco::class);
    }

    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class, 'pessoa_id');
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }

    public function despesa(): BelongsTo
    {
        return $this->belongsTo(Despesa::class);
    }

    public function lancamento(): BelongsTo
    {
        return $this->belongsTo(Lancamento::class);
    }
}
