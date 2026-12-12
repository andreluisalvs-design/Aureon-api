<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Produto vendido pelo laticínio (queijos, creme...), com preço sugerido por unidade. */
class Produto extends Model
{
    use HasUuids;

    public const UNIDADES = ['kg', 'un', 'l'];

    /** Produtos com que toda empresa nova começa. */
    public const PADROES = [
        ['QMB-G', 'Queijo Mussarela Barra G'],
        ['QM-P', 'Queijo Mussarela P'],
        ['QTR', 'Queijo Trança'],
        ['CRM', 'Creme'],
    ];

    protected $table = 'produtos';

    protected $fillable = ['codigo', 'nome', 'unidade', 'preco', 'ativo'];

    protected function casts(): array
    {
        return ['preco' => 'decimal:2', 'ativo' => 'boolean'];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }
}
