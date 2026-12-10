<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class UsuarioEmpresa extends Pivot
{
    use HasUuids;

    public const COLUNAS_PIVOT = ['id', 'perfil', 'ativo'];

    public const PERFIS = ['administrador', 'operador', 'consulta'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'usuarios_empresas';

    protected $fillable = ['user_id', 'empresa_id', 'perfil', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }
}
