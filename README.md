# Aureon API

Backend do **Aureon | Gestão Agroindustrial** (front em `../laticinio-floresta`).
Laravel 13 + PostgreSQL + Sanctum (token Bearer). Multiempresa: todo dado operacional pertence a uma empresa.

## Ambiente

```sh
composer install
cp .env.example .env && php artisan key:generate
# configure DB_* (PostgreSQL) e FRONTEND_URL (origem liberada no CORS)
php artisan migrate:fresh --seed
php artisan serve
```

Os testes usam o banco `aureon_test` (veja `phpunit.xml`): `php artisan test`.

### Usuários do seed (senha `aureon123`)

| E-mail | Acesso |
|---|---|
| master@aureon.test | Master: todas as empresas e catálogo global de bancos |
| admin@aureon.test | Administrador do Laticínio Floresta |
| serra@aureon.test | Administrador do Laticínio Serra Azul |
| operador@aureon.test | Operador do Floresta (perfil ampliado: autorizar abatimentos e efetivar fechamentos) |
| consulta@aureon.test | Consulta do Floresta (padrão: só leitura, com fechamentos) |

O seed gera fornecedores, lançamentos do ciclo anterior e do atual, despesas e
**efetiva o fechamento do ciclo anterior** do Laticínio Floresta (as datas são relativas a hoje).

## Perfis e permissões

- **Master**: tudo, em todas as empresas (lê inclusive as inativas). Não tem permissões configuráveis.
- **Administrador**: tudo na empresa, inclusive configurações (categorias, formas de pagamento,
  bancos) e a tela **Permissões**, onde define o que operador e consulta podem fazer.
- **Operador** e **Consulta**: leem todos os dados da empresa; as ações dependem das permissões
  concedidas ao perfil naquela empresa (tabela `perfis_permissoes`, catálogo em `App\Enums\Permissao`).
  Nenhum dos dois acessa configurações nem a tela de permissões.

| Permissão | Padrão do operador | Padrão da consulta |
|---|:-:|:-:|
| incluir_fornecedores, editar_fornecedores | ✅ | ❌ |
| incluir_lancamentos | ✅ | ❌ |
| alterar_lancamentos (editar/excluir salvos) | ❌ | ❌ |
| incluir_despesas | ✅ | ❌ |
| alterar_despesas (editar salvas, desfazer pagamento, cancelar) | ❌ | ❌ |
| registrar_pagamentos | ✅ | ❌ |
| autorizar_abatimentos | ❌ | ❌ |
| consultar_fechamentos | ❌ | ✅ |
| efetivar_fechamentos (exige consultar_fechamentos) | ❌ | ❌ |

`/me` devolve em cada empresa a lista `permissoes` já resolvida para o usuário.

## Endpoints (`/api`)

```
POST   /login                      {email, password, dispositivo?} → {token, usuario, master, empresas[]}
POST   /logout
GET    /me                         usuário, master e empresas com perfil/permissões

GET    /bancos                     catálogo global
POST   /bancos | PUT /bancos/{id}  (master)
GET|POST /empresas | GET|PUT|DELETE /empresas/{id}  (master; exclui só sem vínculos)
GET    /painel/empresas            (master) litros e fechamento do ciclo anterior por empresa
GET|POST /usuarios | GET|PUT /usuarios/{id}  (master) {name, email, password, master, ativo, vinculos: [{empresa_id, perfil, ativo}]}
                                    sem exclusão: inativar encerra as sessões; senha vazia no PUT mantém a atual

/empresas/{empresa}/...
  GET            painel                  ?ciclos=3|6|12 → indicadores, série por ciclo, rankings
                                         (bloco fechamentos só com consultar_fechamentos)
  GET            relatorios              catálogo visível ao usuário, com os filtros de cada relatório
  GET            relatorios/{chave}      ?formato=json|pdf|xlsx&<filtros> → prévia, PDF (dompdf) ou planilha (openspout)
                                         producao-fornecedores, lancamentos, despesas, despesas-categoria,
                                         contas-a-pagar, fornecedores; fechamento-mensal exige consultar_fechamentos
  GET|POST       fornecedores            ?busca=&somente_ativos=1
  GET|PUT        fornecedores/{id}
  GET|POST       lancamentos             ?fornecedor_id=&inicio=&fim=
  GET|PUT|DELETE lancamentos/{id}
  GET|POST       despesas                ?status=&categoria_id=&fornecedor_id=&inicio=&fim=
  GET|PUT        despesas/{id}           (PUT: administrador)
  PUT            despesas/{id}/pagamento {data_pagamento, forma_pagamento_id} (administrador, operador)
  PUT            despesas/{id}/abatimento {abatimento_confirmado} (autorizar_abatimentos)
  GET|POST       categorias-despesas     (lista traz em_uso)
  PUT            categorias-despesas/{id}
  GET|POST       formas-pagamento
  PUT            formas-pagamento/{id}
  GET|PUT        permissoes              (administrador) {operador: [...], consulta: [...]}
  GET            bancos                  catálogo + situação na empresa
  PUT            bancos/{banco}          {ativo}
  GET            fechamentos
  GET            fechamentos/previa      ?competencia=AAAA-MM-01 → fornecedores + pendencias
  GET            fechamentos/{id}        fotografia por fornecedor, com lançamentos e despesas
  POST           fechamentos             {competencia}
```

Erros: `422` traz `message` (e `errors` na validação ou `detalhes` nas pendências do fechamento),
`403` sem permissão, `404` registro inexistente ou de outra empresa. Mensagens em português.

## Regras de negócio

- **Ciclo do fechamento**: competência = 1º dia do mês; período do dia 26 do mês anterior ao dia 25.
  Só fecha depois do fim do ciclo e sem pendências: lançamento cruzando os limites do ciclo,
  ciclo sem recebimentos ou fornecedor com saldo negativo.
- **Abatimentos**: despesas de categoria `fornecedor` entram no fechamento quando pagas até o fim do
  ciclo (`quando_pago`) ou autorizadas até o fim do ciclo (`confirmacao_manual`).
- Lançamentos de competência fechada não podem ser incluídos, alterados nem excluídos.
  Despesas já abatidas ficam travadas.
- Despesa com abatimento autorizado só muda depois de revogar a autorização.
- Categoria já usada não muda de tipo nem de regra de abatimento. O código da forma de pagamento é fixo.
- Banco do catálogo com vínculos ativos não pode ser inativado. Banco inativo não pode ser habilitado.
- As escritas usam uma trava por empresa (`pg_advisory_xact_lock`), para não correr junto com um fechamento.
