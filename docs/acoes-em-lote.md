# Ações em lote

> `V3R\Core\Bulk` (V3RCore-Code#70, origem #68). Resultado e executor
> **síncrono** de uma ação sobre vários itens, no formato dos plugins que já
> usavam três grupos (V3RLGPD, GE Associados) e da V3RLib (`docs/consumo.md`
> §29).

## 1. O que a peça garante

- Quatro grupos disjuntos: concluídos, concluídos com ressalva, recusados
  (regra de negócio) e falhos (erro técnico).
- Nunca para no primeiro erro.
- A mensagem técnica vai ao log, nunca à resposta.
- Id repetido conta uma vez (`12` e `"12"` são o mesmo).
- Id inválido ou lote acima do teto recusa o lote **inteiro**, antes de tocar em
  qualquer item. Nada é cortado nem descartado em silêncio.

## 2. Contrato dos callbacks

```php
( new BulkRunner( ?Logger $logger = null ) )->run(
    array $ids,
    callable $authorize,     // fn( $id ): mixed
    callable $execute,       // fn( $id ): mixed
    ?callable $label = null, // fn( $id ): ?string
    ?int $limit = null       // null = sem teto
): BulkResult
```

| Retorno | Grupo | Motivo na resposta |
|---|---|---|
| `$authorize` devolve `true` | segue para a execução | |
| `$authorize` devolve texto | recusado | o texto |
| `$authorize` devolve qualquer outra coisa | recusado, sem rótulo | "Item indisponível" |
| `BulkRejected` (autorização ou execução) | recusado | a mensagem da exceção |
| outra exceção (autorização ou execução) | falho | genérico |
| `$execute` devolve `false` ou `WP_Error` | falho | genérico |
| `$execute` devolve `BulkWarning` | concluído com ressalva | o texto do aviso |
| `$execute` devolve outra coisa, ou nada | concluído | |

- Item inexistente e item de outro dono: devolva `false` nos dois, para a lista
  não revelar o que existe.
- `update_option()` e `$wpdb->update()` devolvem `false` ou `0` quando nada
  muda. Não repasse o retorno cru: teste o erro e não devolva nada no sucesso.
- O rótulo é buscado antes de executar (a execução pode apagar o item).
- Sem `Logger`, o erro vai para `error_log()`. Um `Logger` construído sem
  destino é silencioso: não o passe aqui.

## 3. Formato da resposta REST

```json
{
  "concluidos": [ { "id": 12, "nome": "Ana" } ],
  "concluidosComRessalva": [ { "id": 13, "nome": "Bia", "motivo": "O aviso não saiu." } ],
  "recusados": [ { "id": 14, "nome": null, "motivo": "Item indisponível" } ],
  "falhos": [ { "id": 15, "nome": "Caio", "motivo": "Falha ao processar este item. Tente de novo." } ],
  "contagens": { "concluidos": 1, "concluidosComRessalva": 1, "recusados": 1, "falhos": 1, "total": 4 }
}
```

`concluidosComRessalva` só existe quando há ao menos uma ressalva. O lote
recusado inteiro responde 422 com `code` `lote_acima_do_teto` (`data.contagem`,
`data.teto`) ou `selecao_invalida`.

## 4. Exemplo de rota

```php
use V3R\Core\Bulk\{BulkRejected, BulkRunner, BulkSelectionException, BulkWarning};

register_rest_route( 'meuplugin/v1', '/cobrancas/lote/pagar', array(
    'methods'             => 'POST',
    'permission_callback' => static fn() => current_user_can( 'meuplugin_cobrar' ),
    'args'                => array( 'ids' => array( 'type' => 'array', 'required' => true ) ),
    'callback'            => static function ( WP_REST_Request $request ) use ( $repo ) {
        try {
            $result = ( new BulkRunner() )->run(
                (array) $request->get_param( 'ids' ),
                static fn( $id ) => null !== $repo->findForCurrentOrg( $id ),
                static function ( $id ) use ( $repo ) {
                    $charge = $repo->findForCurrentOrg( $id );
                    if ( $charge->isPaid() ) {
                        throw new BulkRejected( 'Já está paga.' );
                    }
                    $repo->markPaid( $charge ); // lança em erro de banco
                    if ( ! $repo->sendReceipt( $charge ) ) {
                        return new BulkWarning( 'Paga, mas o recibo não saiu.' );
                    }
                },
                static fn( $id ) => $repo->findForCurrentOrg( $id )?->payerName(),
                200
            );
        } catch ( BulkSelectionException $e ) {
            return $e->toWpError();
        }

        return rest_ensure_response( $result->toArray() );
    },
) );
```

A confirmação com a quantidade, em ação destrutiva, é da tela.

## 5. O que ficou de fora

Fila, assíncrono e progresso: os plugins têm três desenhos diferentes. Seleção
por filtro ("todos os filtrados"): o plugin resolve os ids e os entrega aqui.

## 6. Diferenças para o que os plugins têm hoje

- Chaves em português, da V3RLib (`concluidos`, `recusados`, `falhos`), no lugar
  de `succeeded`/`refused`/`failed` (V3RLGPD) e
  `successes`/`rejected`/`failures` (GE): os dois divergem entre si.
- Cada item é `{ id, nome, motivo }`; o id mantém o tipo inteiro dos plugins (a
  V3RLib usa texto).
- `contagens` é acréscimo ao formato da V3RLib.
- Teto: 422, como a V3RLib (o V3RHelp responde 400). Aqui não há teto padrão.
