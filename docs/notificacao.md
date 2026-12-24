# Notificação

> `V3R\Core\Notification`. Despacho de mensagem (hoje, e-mail) com preferência
> do destinatário, proteção contra reenvio e registro do desfecho. HTML e
> leitura do erro: V3RCore-Code#71 (origem #68).

## 1. Peças

| Peça | Papel |
|---|---|
| `Message` | o pedido de envio, imutável |
| `NotificationDispatcher` | preferência, duplicidade, envio e registro |
| `EmailChannel` | entrega por `wp_mail()` ou por transporte próprio |
| `SendLogInterface` | o plugin grava o desfecho no banco dele |
| `RecipientPreferenceInterface` | o plugin diz quem aceita o dispensável |
| `TemplateRenderer` | `{{marcador}}` em texto (`render`) ou HTML (`renderHtml`) |
| `EmailLayout` | esqueleto HTML neutro, opcional |
| `EmailSender` | From e Reply-To, opcionais |

## 2. Exemplo no plugin

```php
use V3R\Core\Notification\{ChannelRegistry, EmailChannel, EmailLayout, EmailSender,
    Message, MessageCategory, NotificationDispatcher, TemplateRenderer};

$renderer = new TemplateRenderer();
$layout   = new EmailLayout( 'Minha Associação', $logoUrl, '#0f4855', "Dúvidas: financeiro@exemplo.org" );

$html = $layout->wrap( $renderer->renderHtml( '<p>Olá, {{nome}}.</p>', array( 'nome' => $nome ) ) );

$dispatcher = new NotificationDispatcher( new ChannelRegistry( array( new EmailChannel() ) ), $sendLog, $preferences );

$result = $dispatcher->dispatch(
    new Message(
        EmailChannel::NAME,
        $email,
        'Sua cobrança',
        '',                                     // texto; vazio = gerado do HTML
        MessageCategory::DISPENSABLE,
        "cobranca:{$cobrancaId}",
        array(),                                // anexos
        $html,
        new EmailSender( null, null, 'financeiro@exemplo.org' )
    )
);

if ( $result->isFailure() ) {
    // $result->getFailureReason() é técnico: registro e administrador, não o público.
}
```

Sem `$html` nada muda: sai texto puro, como antes.

## 3. HTML

- Com HTML, o e-mail sai em `multipart/alternative`; o texto é `$body` ou,
  vazio, o gerado por `HtmlToText::convert()`.
- O HTML do `Message` e o miolo passado a `wrap()` entram como estão. Dado
  digitado por alguém passa por `renderHtml()` (ou `esc_html()`). O escape não
  valida endereço: só ponha em `href` URL que o plugin montou ou conferiu.
- `renderHtml()` substitui numa passada só; marcador sem valor continua literal,
  como em `render()`.
- `EmailLayout`: tabelas, CSS inline, 600 px. Logo, nome e rodapé são escapados;
  logo só `http(s)`; cor só `#rgb` ou `#rrggbb` (senão `#333333`).
  `textColorOnPrimary()` devolve preto ou branco com contraste de 4,5:1 ou mais,
  para a faixa e para o botão do produto.
- `EmailSender` recusa endereço inválido e quebra de linha com
  `InvalidArgumentException`. Valide o cadastro antes.

## 4. Desfecho do envio

`DispatchResult` e `SendRecord` trazem enviado ou falhou com motivo. O motivo vem
do `wp_mail_failed` daquele envio; sem o gancho, fica o motivo genérico de
`wp_mail` falso. Exceção dentro do `wp_mail()` vira falha registrada. "Enviado"
significa aceito pelo servidor de e-mail, não entregue na caixa.

## 5. Transporte próprio

`new EmailChannel( $transport, $anexa, $html )`. O transporte recebe
`(to, subject, body, attachmentPaths)` e devolve `bool` ou `DispatchResult`.
Declarando `$html = true`, recebe também `(headers, textBody)`. Sem declarar,
mensagem com HTML, From ou Reply-To é **recusada** como falha, para não sair HTML
como texto nem sumir o Reply-To.
