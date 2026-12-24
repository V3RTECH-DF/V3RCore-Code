# Registro de auditoria

> `V3R\Core\Audit` (V3RCore-Code#72, origem #68). Quem fez o quê, em qual
> objeto, com o antes e o depois, numa tabela própria de cada plugin.

## 1. O que a peça garante

- Data sempre em **UTC**, definida pela biblioteca.
- Ação fora do **catálogo do plugin** é recusada.
- **IP e navegador só em ação declarada como prova** (ex.: aceite de proposta).
  Nas demais, nunca são lidos nem gravados.
- IP e navegador são **anulados depois de 180 dias**, sem apagar a linha. O prazo
  é regra da casa (`AuditRetention::PROOF_DATA_DAYS`) e não é configurável.
- **Não há edição nem exclusão** pela API. A única peça que altera linhas é a
  retenção, que não recebe data de corte.
- Sem prazo de guarda declarado (padrão), nenhuma linha é apagada.

O que ela **não** garante: quem tem acesso ao banco ou roda código no site
altera a tabela. Não há assinatura nem cadeia de integridade.

## 2. Adoção

```php
use V3R\Core\Audit\{AuditActor, AuditCatalog, AuditEvent, AuditLog};

$catalogo = ( new AuditCatalog() )
    ->add( 'proposta.editada', 'Proposta editada' )
    ->addProof( 'proposta.aceita', 'Proposta aceita' );   // grava IP e navegador

// Nome da tabela SEM o prefixo do site; use um nome que ainda não exista.
$auditoria = new AuditLog( 'meuplugin_auditoria', $catalogo );
add_action( 'plugins_loaded', array( $auditoria, 'register' ) );   // tabela + retenção diária
register_deactivation_hook( __FILE__, array( $auditoria, 'unschedule' ) );

$auditoria->record(
    AuditEvent::of( 'proposta.editada', AuditActor::user( get_current_user_id(), 'Ana' ) )
        ->on( 'proposta', 42 )                       // id int ou texto; guardado como texto
        ->changes( array( 'valor' => 100 ), array( 'valor' => 120 ) )
        ->organization( 3 )                          // opcional
);
```

Atores: `AuditActor::user( $id, $rotulo )`, `::system( $rotulo )`,
`::visitor( $rotulo )` e `::subject( $id, $rotulo )` (titular de dados).

Construtor: `AuditLog( $nome, $catalogo, $diasDeGuardaDasLinhas = null,
$resolvedorDeIp = null )`.

Não passe no antes/depois senha, token nem IP: a biblioteca grava o que receber,
e a anulação dos 180 dias só alcança as colunas `ip` e `user_agent`. O rótulo do
ator (nome, e-mail) também fica guardado sem anonimização: prefira o mínimo.

### Dentro da transação do plugin

`record()` é um `INSERT` na conexão do `$wpdb`. Se o plugin já abriu uma
transação, a linha entra e sai com ela:

```php
$wpdb->query( 'START TRANSACTION' );
try {
    // ... operação ...
    $auditoria->record( $evento );
    $wpdb->query( 'COMMIT' );
} catch ( \Throwable $e ) {
    $wpdb->query( 'ROLLBACK' );
    throw $e;
}
```

A tabela é criada como InnoDB. Fora de transação, `record()` que falha lança
`AuditException`; o plugin decide se a operação segue. Não chame `register()`
nem `boot()` dentro de uma transação (o DDL a encerra).

### IP atrás de proxy

O padrão é `REMOTE_ADDR`, que atrás de Cloudflare ou balanceador é o IP do
proxy. Cabeçalhos como `X-Forwarded-For` são escritos por quem faz a requisição:
só os use se o servidor **só** aceitar conexão do proxy.

```php
new AuditLog( 'meuplugin_auditoria', $catalogo, null, static function (): ?string {
    return $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? null;
} );
```

Valor que não seja um endereço válido é gravado como nulo. Em CLI e cron não há
IP.

## 3. Consulta e export

```php
$filtro = ( new AuditFilter() )
    ->since( new DateTimeImmutable( '2026-12-01 00:00', wp_timezone() ) )  // inclusive
    ->before( new DateTimeImmutable( '2027-01-01 00:00', wp_timezone() ) ) // exclusive
    ->actor( AuditActor::USER, 7 )
    ->action( 'proposta.aceita' )
    ->object( 'proposta', 42 )
    ->organization( 3 );

$pagina = $auditoria->page( $filtro, 1, 25 );
// items, total, page, perPage (máx. 200), totalPages
```

Cada item: `id`, `occurredAt` (`2026-12-24T12:00:00Z`), `actorType`, `actorId`,
`actorLabel`, `organizationId`, `action`, `actionLabel`, `objectType`,
`objectId`, `before`, `after`, `ip`, `userAgent`. Os rótulos para o seletor de
ação vêm de `$auditoria->catalog()->labels()`.

⚠️ **A biblioteca não confere permissão nem separa organizações.** A rota do
plugin exige a capability e, havendo organizações, **sempre** aplica
`organization()` com a organização de quem está logado.

Valor de filtro inválido lança `InvalidArgumentException` (não é ignorado), e
falha de leitura lança `AuditException` (não vira lista vazia).

```php
$saida = fopen( 'php://output', 'w' );   // cabeçalhos de download são do plugin
$auditoria->exportCsv( $saida, AuditActor::user( get_current_user_id() ), $filtro );
```

CSV em UTF-8 com BOM, separado por `;`, datas em UTC, com proteção contra
fórmula de planilha. O export é registrado **antes** de sair a primeira linha
(ação `v3r.audit_exported`, com os filtros e a quantidade), e esse registro não
aparece no arquivo. O arquivo baixado pode levar IP: ele não é alcançado pela
anulação dos 180 dias.

## 4. Tabela e retenção

Tabela `{prefixo}{nome}`, versão do esquema na option
`v3r_audit_schema_{nome}`: `id`, `occurred_at`, `actor_type`, `actor_id`,
`actor_label`, `organization_id`, `action`, `object_type`, `object_id`,
`before_state`, `after_state`, `ip`, `user_agent`.

A retenção roda pelo WP-Cron uma vez por dia (gancho
`v3r_audit_retention_{nome}`), em até 20 lotes de 500; sobrando trabalho, agenda
continuação em um minuto. Repetir não muda nada. Como o WP-Cron depende de
visitas, a anulação pode atrasar em site parado; ligue um cron de sistema onde
isso importar.

**Prazo de guarda** (3º argumento do construtor): linhas mais velhas que ele são
apagadas. É decisão de negócio do produto; sem ela, deixe nulo.

### Desativação e desinstalação

- **Desativar:** chame `unschedule()`. Com o plugin desativado nada é anulado; a
  primeira execução depois de reativar põe em dia.
- **Desinstalar:** a decisão é do plugin. Recomendação: **manter a tabela** (é
  prova), salvo se o administrador escolheu "apagar os dados". Mantendo-a,
  anule antes `ip` e `user_agent`, porque sem o plugin o prazo deixa de correr.

## 5. Migração dos plugins existentes

Regras comuns:

1. Use **tabela nova**. Apontar para a antiga faz o `dbDelta` somar colunas e
   mantém as antigas obrigatórias, e a gravação falha.
2. A API não aceita data de fora. A cópia do histórico é um passo de migração do
   próprio plugin, direto no banco, **uma vez**, numa transação que também marca
   que rodou.
3. IP e navegador só vão na cópia para as ações declaradas como prova e dentro de
   180 dias. Nas demais, nulo.
4. Depois de conferir as contagens, **apague a tabela antiga** (ou ao menos as
   colunas de IP e navegador). Sem isso o IP antigo fica para sempre.
5. Atualize a desinstalação, o export e o import do plugin.

Quais ações de cada plugin são prova **ainda não está decidido**: é decisão de
produto, a tomar na migração.

### V3RLGPD (`v3rlgpd_audit_logs`)

> ⚠️ **Defeito V3RTECH-DF/V3RLGPD#134:** o import de migração
> (`Api/MigrationController.php`) faz `DELETE FROM` na tabela de auditoria antes
> de inserir o arquivo. **Tire `auditoria` de `$scope_tables_map`** na adoção e
> nunca inclua a tabela nova no import: trilha importável é trilha apagável.

| Antes | Depois |
|---|---|
| `AuditLogger::log( $acao, $tipo, $id, $antes, $depois )` | `record( AuditEvent::of(...)->on(...)->changes(...) )` |
| `actor` = `user:ID:login` | `actor_type = user`, `actor_id = ID`, rótulo `login` |
| `system:cron` / `system:guest` | `system` (rótulo `cron`) / `visitor` |
| `subject:email` | `subject`, rótulo com o e-mail (avalie mascarar) |
| `entity_type` / `entity_id` / `before_state` / `after_state` | `object_type` / `object_id` / iguais |
| `log_signed_action()` | `record()` com a justificativa no `after`, ação de prova se for o caso |

Cópia: `INSERT INTO nova (...) SELECT ...` (as datas já são UTC), separando o
ator com `SUBSTRING_INDEX`.

- **Ganha:** IP com prazo, fim do IP em toda ação, filtros, paginação e export
  registrado.
- **Perde:** a cadeia HMAC (`verify_chain()`, que hoje ninguém chama). As
  assinaturas antigas são copiadas no `after`, mas deixam de ser verificáveis. A
  chave dela é `wp_salt()`, o que as regras da casa não permitem: a peça não a
  reproduz. IP das ações não declaradas como prova deixa de existir.
- Também troque a leitura da tabela em `Api/ExportController.php`.

### GE Associados (`gea_audit_log`)

| Antes | Depois |
|---|---|
| `AuditEvent::create( org_id, action, entity_type, ... )` + `save()` | `record()` com `->organization( $org_id )` |
| `actor_user_id` (nulo) | `user( id )` ou `system()` |
| `payload_before` / `payload_after` (texto) | arrays (`json_decode` antes de passar) |
| `list_for_entity( $tipo, $id )`, mais antigas primeiro | `page( $filtro->organization( $o )->object( $tipo, $id ) )`, **mais recentes primeiro** |

Cópia: `INSERT INTO nova (...) SELECT ...`; `created_at` já é UTC e não há IP.

- **Ganha:** consulta paginada, filtros, export e prazo para ações de prova.
- **Perde:** a ordem ascendente da linha do tempo (inverta na tela). A
  recuperação de cobrança vencida (`ChargeExpiredRecoveryService`) lê eventos da
  auditoria: ela precisa do histórico copiado e percorre **todas** as páginas.

### Premiado (`rit360prem_audit_logs`)

| Antes | Depois |
|---|---|
| `AuditLogger::log( $acao, $tipo, $id, $old, $new )` | `record()` |
| `user_id` nulo | `system()` ou `visitor()`, conforme a origem |
| `source` (`admin` / `public`) | sem coluna: vai no `after` se ainda importar |
| `AuditLogRepository` + `AuditLogController` | `page()` e `exportCsv()` atrás das mesmas rotas |
| `ClientIp::get()` | resolvedor de IP do construtor |

⚠️ **`created_at` está no fuso do site.** Converta linha a linha com
`get_gmt_from_date()` (em lotes, guardando o último id copiado na mesma
transação); deslocamento fixo erra as datas de horário de verão.

- **Ganha:** datas em UTC, IP com prazo (hoje é permanente), export sem o teto de
  40 mil linhas.
- **Perde:** a busca por texto livre e o filtro por origem; IP das ações comuns;
  o CSV muda de colunas e datas. A ação `audit.exported` passa a ser
  `v3r.audit_exported` (as linhas antigas ficam com o nome antigo: se quiser
  rótulo para elas, declare `audit.exported` no catálogo).

### Solidário (modelo da anulação)

O cron `rit360sol_purge_audit_pii` continua para os links de acesso; só a parte
da auditoria passa à biblioteca. O filtro
`rit360sol_audit_pii_retention_days` deixa de valer para ela.

## 6. Verificação

Os testes (`tests/Audit/`) executam o SQL num SQLite em memória, por `python3`.
Não provam `dbDelta`, tipos nem transação em MySQL/MariaDB: o primeiro plugin a
adotar confere isso no ambiente de desenvolvimento.
