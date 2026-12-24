# Telefone e valor em reais

> Catálogo do componente `V3R\Core\Brasil\`, portado de `@v3rtech-df/brasil`
> (V3RLib 0.195.0). A tela é `@v3rtech/v3r-front/campos`.

## 1. Por que está no servidor

A máscara na tela só ajuda a digitar. Quem valida é o servidor, com a mesma
regra, para a tela nunca aceitar o que o servidor recusa (nem o contrário).

## 2. API

```php
use V3R\Core\Brasil\Telefone;
use V3R\Core\Brasil\Moeda;

Telefone::isValid( '+55 (61) 98765-4321' );   // true
Telefone::normalize( '+55 (61) 98765-4321' ); // '61987654321'
Telefone::format( '61987654321' );            // '(61) 98765-4321'

Moeda::parse( 'R$ 1.234,56' );                // 123456 (centavos)
Moeda::parse( '1234.56' );                    // InvalidArgumentException
```

Classes puras, sem WordPress. Com `$_POST`, aplique `wp_unslash()` antes.

## 3. Uso

```php
$texto = wp_unslash( (string) ( $_POST['telefone'] ?? '' ) );

if ( ! Telefone::isValid( $texto ) ) {
	// recusar
}

$gravar = Telefone::normalize( $texto );
```

⚠️ **Valide o texto recebido, não o normalizado:** `normalize()` descarta letra
e corta o que passa de 11 dígitos. Telefone opcional: texto vazio não passa em
`isValid()`; trate antes.

## 4. Regras

**Telefone:** DDD em uso (Anatel); celular com 11 dígitos e 9 depois do DDD;
fixo com 10 dígitos começando de 2 a 5. Aceita máscara, ponto, espaço, `+55`,
`055` e o zero da operadora; letra, outro símbolo e dígito a mais invalidam.
`55` só é código do país quando sobram mais de 11 dígitos (também é DDD). Não
confere se o número existe.

**Moeda:** vírgula com exatamente 2 casas; ponto de milhar e `R$` opcionais;
sem sinal; até 9.007.199.254.740.991 centavos (limite exato da tela).
`Moeda` existe porque formulário clássico envia o texto do campo ("R$ 1.234,56",
com espaço não separável). Envio por REST pode mandar os centavos como inteiro,
sem passar por ela. Não há `format()` no servidor: a V3RLib só exige o parse.

## 5. Paridade com a tela

`src/Assets/data/brasil-cases.json` roda nas duas metades. O front leva cópia
idêntica em `src/__tests__/brasil-cases.json`; os testes dos dois lados comparam
os arquivos quando os repositórios estão lado a lado (num clone isolado a
comparação é pulada).

Correção feita na V3RLib precisa ser trazida para cá, e vice-versa.
