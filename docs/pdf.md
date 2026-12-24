# Geração de PDF (`V3R\Core\Pdf`)

HTML entra, PDF sai. O motor principal é **local (mPDF)**: o documento não deixa
o servidor do site. O **Gotenberg é opcional**, configurado por site — o nosso
para os nossos sites, ou o do próprio cliente. Decisão e porquê: ADR-019 em
`ARCHITECTURE.md` (V3RCore-Code#16).

Fora do escopo: escrever por cima de PDF existente (FPDI) e desenho por
coordenada (FPDF).

## 1. Como o plugin adota

A mPDF e a biblioteca de QR **não são dependências da v3r-core**. Quem gera PDF
as declara no próprio `composer.json` e as prefixa com o próprio Strauss, do
mesmo modo que a biblioteca (ver `integracao-em-plugin.md`):

```json
{
    "require-dev": {
        "v3rtech/v3r-core": "^X.Y",
        "mpdf/mpdf": "^8.2",
        "chillerlan/php-qrcode": "^5.0 || ^6.0"
    },
    "extra": {
        "strauss": {
            "packages": ["v3rtech/v3r-core", "mpdf/mpdf", "chillerlan/php-qrcode"],
            "override_autoload": {
                "mpdf/mpdf": {
                    "classmap": [
                        "src/",
                        "data/",
                        "ttfonts/DejaVuSans.ttf",
                        "ttfonts/DejaVuSans-Bold.ttf",
                        "ttfonts/DejaVuSans-Oblique.ttf",
                        "ttfonts/DejaVuSans-BoldOblique.ttf",
                        "ttfonts/DejaVuinfo.txt"
                    ]
                }
            }
        }
    }
}
```

Documento com fonte serifada (`Times New Roman`, `serif`) precisa também dos
quatro arquivos `ttfonts/DejaVuSerif*.ttf` (`DejaVuSerif`, `-Bold`, `-Italic`,
`-BoldItalic`); sem eles, sai sem serifa. O V3REvent leva os oito arquivos
(certificado clássico) e o ZIP ficou em 7,1 MB.


**Fontes.** A lista acima é o conjunto mínimo para documento em português (acento,
negrito, itálico, PDF/A e QR): 2,6 MB de `ttfonts/`, contra 88 MB da pasta
inteira. `DejaVuinfo.txt` é a licença. O Strauss (conferido na 0.19.5) aceita
arquivo solto no `classmap`. A fachada tira da mPDF as fontes cujo arquivo não
foi empacotado: `serif`, `monospace`, `<code>` ou uma fonte ausente saem em
DejaVu Sans, sem erro. Caractere que a DejaVu Sans não tem (ideograma, por
exemplo) não aparece. Para ter serifa ou largura fixa, acrescente os arquivos à lista
(`ttfonts/DejaVuSerif*.ttf`, `ttfonts/DejaVuSansMono*.ttf`); para outra escrita,
use `"ttfonts/"`. Se o plugin usa `default_font` diferente de `dejavusans`, o
arquivo dessa fonte é obrigatório.

Sem o `override_autoload`, o Strauss deixa para trás as tabelas e as fontes da
mPDF (ver o alerta em `integracao-em-plugin.md`). O `yahnis-elsts/...` que a
receita já traz continua lá.

⚠️ **Não substitua o `override_autoload` por cópia manual de `data/` e
`ttfonts/` no script de empacotamento.** O Solidário fazia assim: o pacote saía
certo, mas os testes e o CI usam a cópia prefixada sem passar pelo
empacotamento, e quebraram no primeiro PDF real (RIT360-Solidario#87). Com o
`override_autoload`, a mesma cópia serve ao teste e ao pacote. Vale para o
V3REvent e o Premiado na migração.

Como o nome da classe muda de plugin para plugin, a biblioteca **recebe** o nome
(ou uma fábrica) e nunca o escreve:

```php
use MeuPlugin\Vendor\Mpdf\Mpdf;
use MeuPlugin\Vendor\chillerlan\QRCode\QRCode;
use MeuPlugin\Vendor\V3R\Core\Pdf\{GotenbergConfig, MpdfEngine, PdfDocument, PdfService, QrCode};

$local = new MpdfEngine( Mpdf::class, $pastaTemporariaForaDaWeb );
$pdf   = PdfService::forSite(
    $local,
    GotenbergConfig::fromArray( (array) get_option( 'meuplugin_gotenberg', array() ) ), // null = só local.
    false // true = cai para o local quando o Gotenberg falhar.
);
```

Use `Mpdf::class` com o `use` no topo, não o nome em texto.

Para saber se dá para gerar antes de tentar (e cair para HTML quando não):
`$local->isAvailable()`. Com o nome da classe, responde se ela existe; com uma
fábrica, responde `true` sem chamá-la.

**Ajustes de fonte da fachada** (sobre o objeto pronto, com classe ou fábrica):

- `sans-serif`, `Arial` e `DejaVu Sans` em lista saem em DejaVu Sans, não na
  condensada, que é o padrão da mPDF. Para escolher outra ordem, passe
  `sans_fonts` no terceiro argumento de `MpdfEngine`.
- Trechos em latim saem sem OpenType, portanto sem as ligaduras "fi"/"fl": o
  texto copiado e buscado é o digitado. `font-variant-ligatures` e
  `font-feature-settings` não têm efeito sobre elas. Para assumir o controle,
  passe `fontdata` no terceiro argumento.

## 2. Exemplo: recibo

```php
$uploads = wp_upload_dir();
$qr      = new QrCode( QRCode::class );

$documento = ( new PdfDocument( $html ) )                    // HTML completo ou fragmento, em UTF-8.
    ->withPaper( 'A4', PdfDocument::PORTRAIT )               // 'A4', 'A5', 'A6', 'Letter' ou [largura, altura] em mm.
    ->withMargins( 18, 18, 18, 18 )                          // topo, direita, base, esquerda (mm).
    ->withHeader( '<div><img src="' . esc_attr( $logo ) . '" style="height:12mm"> ' . esc_html( $org ) . '</div>' )
    ->withFooter( '<div style="text-align:right">Página {PAGENO} de {nb}</div>' )
    ->withMetadata( 'Recibo nº 12', $org, 'Meu Plugin' )     // título, autor, criador.
    ->withAssets( array( $uploads['basedir'] ), array( $uploads['baseurl'] => $uploads['basedir'] ) )
    ->withPdfA();                                            // PDF/A-1b.

$resultado = $pdf->renderToFile( $documento, $caminho );     // ou $pdf->render( $documento )->bytes().
$resultado->engine();        // 'mpdf' ou 'gotenberg'.
$resultado->usedFallback();  // true quando o Gotenberg falhou e o plugin pediu reserva.
```

Erros: `PdfAssetException` (o documento pede algo recusado), `PdfRenderException`
(o motor falhou), ambos `PdfException`.

### Imagens, fontes e o que é recusado

- Só entra arquivo de uma pasta declarada em `withAssets()` ou `data:`. A
  biblioteca **nunca faz requisição** para buscar recurso do documento; o mapa de
  URL só troca o prefixo pelo caminho no disco. Caminho relativo resolve contra a
  primeira pasta. Limite: 5 MB por arquivo.
- Arquivo de pasta declarada que **sumiu ou passa de 5 MB** não impede o
  documento: sai um espaço em branco no lugar e o motivo vai para o log (um
  recibo não pode deixar de sair porque alguém apagou a logo). Vale também para
  imagem **corrompida** (cabeçalho válido e dados estragados), em arquivo ou em
  `data:`: o GD tenta abrir; se não abre, sai o espaço em branco e o log diz
  `imagem corrompida: '<nome>'` (V3RCore-Code#74).
- Recusados com erro (nunca descartados em silêncio): URL externa, arquivo fora
  das pastas (inclusive por `..` ou atalho), arquivo que não é imagem,
  `iframe`, `object`, `embed`, `link`, `base`, `@import`, redirecionamento por
  `meta` e as marcas da mPDF `toc`, `tocpagebreak` e `indexinsert` (montam HTML a
  partir de texto). `srcset` e `script` são removidos. Link (`<a href>`) passa,
  com espaço, aspas, `\` e `$` codificados no destino.
- A mPDF relê o HTML por expressões regulares (V3RCore-Code#75). Para que texto
  digitado não vire atributo nem folha de estilo, o espaço antes de `nome=` em
  atributo e o espaço depois de `@import` saem como espaço fixo (U+00A0), e o
  apóstrofo logo depois de `=` em atributo sai curvo.
- Em PDF/A, PNG/GIF/WebP transparente é achatado contra branco (precisa de GD).
- Escapar o dado que entra no HTML continua sendo do plugin (`esc_html`).

## 3. O mesmo HTML nos dois motores

- **Cabeçalho e rodapé:** fragmentos repetidos em toda página, impressos dentro
  das margens, a 5 mm da borda da folha. Para outra distância:
  `withHeaderFooterDistance( 8, 10 )` (cabeçalho, rodapé, em mm), válido nos dois
  motores — na mPDF é `margin_header`/`margin_footer`; no Gotenberg, a margem do
  bloco dentro da faixa. `{PAGENO}` e `{nb}` valem nos dois. **Estilo em linha:** no
  Chromium eles não enxergam o CSS do corpo. Se forem altos, aumente a margem — a
  mPDF empurra o corpo, o Chromium corta.
- **Capa:** `withoutBandsOnFirstPage()` tira cabeçalho e rodapé só da primeira
  página; as demais os mantêm, com a numeração do documento inteiro (a segunda é
  "Página 2 de N"). As margens não mudam: na capa o lugar das faixas fica em
  branco. No Gotenberg isso custa três requisições (capa, resto, junção); num
  documento de uma folha só, duas. Substitui `<htmlpageheader>` e
  `<sethtmlpageheader>`, que só a mPDF entende (V3RCore-Code#74).
- **Fonte:** use `'DejaVu Sans'` (embutida nos dois, com acento). `sans-serif` e
  `Arial` viram outra fonte em cada motor, e a paginação muda.
- **Folha de estilo comum:** corpo DejaVu Sans 10pt, entrelinha 1,35, margem 0,
  parágrafo com 6pt abaixo. O CSS do documento a sobrepõe.
  `withBaseStyle( false )` desliga.
- **QR code:** `$qr->dataUri( $url )` numa `<img>`. O `<barcode>` da mPDF não
  existe no Chromium, então não use. A correção de erro é o terceiro argumento:
  `$qr->dataUri( $url, 8, 'M' )` (`L`, `M`, `Q` ou `H`; sem ele, o padrão da
  biblioteca de QR, `L`, ou o que a fábrica configurou).
- **Evite** `@page`, flexbox, grid, `position: fixed`, `<htmlpageheader>` e outras
  marcas próprias da mPDF. Quebra de página: `page-break-before: always`.

## 4. Gotenberg opcional

Configuração do site, guardada pelo plugin (a tela é dele):

| Chave      | Conteúdo                                        |
|------------|-------------------------------------------------|
| `url`      | Endereço base, ex.: `https://pdf.exemplo.org`. Vazio = não usa. |
| `user`     | Usuário da autenticação básica (opcional).      |
| `password` | Senha (opcional). Nunca devolva à tela.         |
| `timeout`  | Segundos (padrão 30).                           |
| `allowInsecureAuth` | Aceita senha por `http` na rede interna (padrão não). |

`GotenbergConfig` recusa (`InvalidArgumentException`) o que não for http(s),
endereço com credencial, consulta ou âncora, e senha por `http` para fora da
própria máquina (rede interna: chave `allowInsecureAuth` em `fromArray()`, ou
`new GotenbergConfig( $url, $user, $senha, 30, true )`).

O que a biblioteca fixa: papel e margens sempre na requisição; cabeçalho e rodapé
os do documento ou nenhum (com capa, a primeira página sai à parte e as partes se
juntam pela rota `/forms/pdfengines/merge`); fundo impresso; redirecionamento não seguido; script e
rede bloqueados dentro do documento.

**Sem troca silenciosa.** Quem configurou o Gotenberg recebe erro quando ele
falha. Só com o terceiro argumento de `forSite()` o documento cai para o local —
a falha vai para o log, o resultado diz `usedFallback()` e o arquivo leva nas
palavras-chave `v3r-pdf-engine:mpdf; v3r-pdf-fallback-from:gotenberg`. Motivo: o
cliente que escolheu um motor precisa saber quando recebe outro. Documento
recusado (`PdfAssetException`) nunca cai para o outro motor.

## 5. Código de autenticidade

`AuthenticPdfIssuer` faz a ordem obrigatória do módulo `Signing`: emitir →
imprimir no rodapé (texto, endereço e QR) → assinar → selar o arquivo final.

```php
$emissor = new AuthenticPdfIssuer( $pdf, $registry, $qr ); // $registry: Signing\AuthenticityRegistry.

$emitido = $emissor->issue(
    $documento,
    $caminho,
    SigningMode::REGISTRO_ELETRONICO,
    static fn( string $codigo ): string => home_url( '/verificar/' . $codigo ),
    null,          // ou fn( string $arquivo ) que assina o arquivo no lugar.
    'recibo:12'    // referência interna do documento.
);
$emitido->record()->code();
```

Se algo falhar depois de emitido o código, o arquivo é removido e sai
`PdfIssueException`, com `authenticityCode()`. Nova tentativa com o mesmo código:
passe-o como último argumento (assinatura falhou e vai sair sem certificado:
`$registry->changeMode()` antes). A margem de baixo sobe para pelo menos 32 mm.

Assinadores que reimportam o PDF (FPDI + TCPDF) não preservam PDF/A.

## 6. PDF/A

`withPdfA()` pede PDF/A-1b: a mPDF gera direto; o Gotenberg converte. Os testes
conferem a declaração no XMP, o perfil de cor e as fontes embutidas. **Não há
validação com veraPDF** — onde houver exigência formal de arquivamento, valide
uma amostra do documento real.

## 7. Diferença aceitável entre os motores

Para o mesmo documento, os dois precisam ter:

1. o mesmo número de páginas;
2. o mesmo tamanho de folha;
3. as mesmas palavras, nas mesmas quantidades (inclusive cabeçalho, rodapé e
   numeração);
4. a mesma declaração de PDF/A.

Podem variar: posição, quebra de linha, métrica de fonte e em que página cada
linha cai. Documento longo com texto corrido pode divergir em uma página; para
paginação igual, use quebra explícita.

Verificação: `tests/Pdf/EngineParityTest.php` (pulado sem Gotenberg em
`V3R_GOTENBERG_URL` ou `127.0.0.1:3745`) e, para um modelo de plugin:

```bash
php bin/comparar-motores-pdf.php corpo.html cabecalho.html rodape.html
```

## 8. Migração do Solidário (roteiro)

O contrato `Domain\Receipt\PdfRenderer` fica; muda só quem o implementa.

1. `composer.json` da raiz: subir `v3rtech/v3r-core` para a versão que traz
   `Pdf`; acrescentar o `override_autoload` da mPDF se ainda não houver; rodar o
   prefixador.
2. `MpdfRenderer::render()`: manter a montagem do `$html` pelo template e trocar o
   `new Mpdf(...)` por:

```php
$documento = ( new PdfDocument( $html ) )
    ->withMetadata( 'Recibo de doação ' . $ctx->formatted_number(), $ctx->organization_name, 'RIT360 Solidário' )
    ->withAssets( array( wp_upload_dir()['basedir'], $this->tmp_dir ) )
    ->withBaseStyle( false )   // preserva o leiaute atual.
    ->withPdfA();

return $this->pdf->render( $documento )->bytes(); // $this->pdf: PdfService.
```

3. `AnnualStatementPdfRenderer::render()`: igual, com margens `20, 18, 20, 18` e
   `renderToFile( $documento, $full_path )`.
4. `AccountabilityPdfRenderer::render()`: igual, margens `20, 18, 20, 18`, sem
   `withPdfA()` (hoje não pede).
5. `PdfLogo` pode sair: o achatamento da transparência já é feito.
6. Fontes: os dois modelos já declaram `dejavusans` no CSS e a prestação de
   contas, `sans-serif`, que passa da DejaVu Sans Condensed para a DejaVu Sans
   (cerca de 10% mais larga): confira a paginação desse modelo. Só HTML sem `font-family` passaria de serifada
   (padrão da mPDF) para DejaVu Sans.
7. Conferir: prévia da tela de PDF, um recibo com logotipo PNG transparente, a
   declaração anual e o PDF/A.

Se o Solidário quiser oferecer Gotenberg, aí sim passa a usar `forSite()`, tira o
`withBaseStyle( false )` e compara os modelos pela seção 7.
