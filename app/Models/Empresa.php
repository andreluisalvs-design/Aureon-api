<?php

namespace App\Models;

use App\Enums\Permissao;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Empresa extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'empresas';

    protected $fillable = ['nome', 'razao_social', 'cnpj', 'ativa'];

    /** @var array<string, list<string>> Permissões por perfil, lidas uma vez por requisição. */
    private array $permissoesCarregadas = [];

    /** Toda empresa nova começa com as permissões padrão de operador e consulta. */
    protected static function booted(): void
    {
        static::created(function (Empresa $empresa) {
            foreach (Permissao::padroes() as $perfil => $permissoes) {
                $empresa->definirPermissoes($perfil, $permissoes);
            }
            // Os tipos de pessoa padrão (o produtor é do sistema).
            foreach (TipoPessoa::PADROES as $ordem => [$chave, $nome, $sistema]) {
                $empresa->tiposPessoa()->create(['chave' => $chave, 'nome' => $nome, 'sistema' => $sistema, 'ordem' => $ordem + 1]);
            }
            // E com os produtos da casa, por kg.
            foreach (Produto::PADROES as [$codigo, $nome]) {
                $empresa->produtos()->create(['codigo' => $codigo, 'nome' => $nome, 'unidade' => 'kg']);
            }
        });
    }

    protected function casts(): array
    {
        return ['ativa' => 'boolean'];
    }

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'usuarios_empresas')
            ->using(UsuarioEmpresa::class)
            ->withPivot(UsuarioEmpresa::COLUNAS_PIVOT)
            ->withTimestamps();
    }

    public function vinculos(): HasMany
    {
        return $this->hasMany(UsuarioEmpresa::class);
    }

    /** Tipos do cadastro de pessoas desta empresa. */
    public function tiposPessoa(): HasMany
    {
        return $this->hasMany(TipoPessoa::class)->orderBy('ordem')->orderBy('nome');
    }

    public function fornecedores(): HasMany
    {
        return $this->hasMany(Fornecedor::class);
    }

    public function lancamentos(): HasMany
    {
        return $this->hasMany(Lancamento::class);
    }

    public function despesas(): HasMany
    {
        return $this->hasMany(Despesa::class);
    }

    public function categoriasDespesas(): HasMany
    {
        return $this->hasMany(CategoriaDespesa::class);
    }

    public function produtos(): HasMany
    {
        return $this->hasMany(Produto::class);
    }

    public function vendas(): HasMany
    {
        return $this->hasMany(Venda::class);
    }

    public function cheques(): HasMany
    {
        return $this->hasMany(Cheque::class);
    }

    public function formasPagamento(): HasMany
    {
        return $this->hasMany(FormaPagamento::class);
    }

    public function bancos(): HasMany
    {
        return $this->hasMany(EmpresaBanco::class);
    }

    public function contasBancarias(): HasMany
    {
        return $this->hasMany(ContaBancaria::class);
    }

    public function centrosCustos(): HasMany
    {
        return $this->hasMany(CentroCusto::class);
    }

    public function fechamentos(): HasMany
    {
        return $this->hasMany(Fechamento::class);
    }

    public function permissoesPerfis(): HasMany
    {
        return $this->hasMany(PerfilPermissao::class);
    }

    /** @return list<string> Valores de {@see Permissao} concedidos ao perfil nesta empresa. */
    public function permissoesDoPerfil(string $perfil): array
    {
        return $this->permissoesCarregadas[$perfil] ??= $this->permissoesPerfis()
            ->where('perfil', $perfil)
            ->pluck('permissao')
            ->map(fn (Permissao $permissao) => $permissao->value)
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Substitui as permissões do perfil. As exigidas por outra concedida entram junto.
     *
     * @param  list<Permissao>  $permissoes
     */
    public function definirPermissoes(string $perfil, array $permissoes): void
    {
        $lista = collect($permissoes)
            ->flatMap(fn (Permissao $p) => array_filter([$p, $p->exige()]))
            ->unique(fn (Permissao $p) => $p->value);

        $this->permissoesPerfis()->where('perfil', $perfil)->delete();
        $this->permissoesPerfis()->createMany(
            $lista->map(fn (Permissao $p) => ['perfil' => $perfil, 'permissao' => $p->value])->values()->all()
        );

        unset($this->permissoesCarregadas[$perfil]);
    }

    /**
     * Trava transacional por empresa: escritas em lançamentos/despesas usam a
     * versão compartilhada; a efetivação do fechamento usa a exclusiva.
     * Deve ser chamada dentro de DB::transaction().
     */
    public function travar(bool $exclusivo = false): void
    {
        $funcao = $exclusivo ? 'pg_advisory_xact_lock' : 'pg_advisory_xact_lock_shared';

        DB::select("select {$funcao}(hashtext(?))", ['empresa:'.$this->id]);
    }
}
