<?php
declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions -- arquivo local de quem chama; a biblioteca roda também sem o WordPress carregado.

namespace V3R\Core\Pdf;

/**
 * Único caminho por onde o HTML chega a um motor de PDF (V3RCore-Code#16).
 *
 * Todo recurso que o documento pede (imagem, fonte) vira `data:` aqui, lido de
 * uma pasta declarada pelo plugin. O que não couber nisso é RECUSADO, com
 * erro — nunca buscado na rede e nunca descartado em silêncio. Assim o mesmo
 * HTML serve à mPDF e ao Gotenberg (que não enxerga o disco do site), e dado
 * digitado por terceiro que escape para dentro do documento não vira leitura
 * de arquivo do servidor nem requisição saindo dele.
 *
 * Cada marca é reescrita em forma canônica (atributos entre aspas duplas), para
 * o motor não ler coisa diferente do que foi conferido aqui. Aspas duplas não
 * bastam para a mPDF, que relê o HTML por expressões regulares (ver
 * `neutralize()`, V3RCore-Code#75). Link (`<a href>`) não carrega nada: o
 * destino só tem codificado o que abriria outro atributo.
 */
final class AssetGuard {

	private const MAX_BYTES = 5242880;

	/** PNG 1x1 transparente: ocupa o lugar do recurso ausente sem quebrar o leiaute. */
	private const BLANK_PIXEL = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	/**
	 * Marcas que carregam documento ou arquivo de fora: recusadas por inteiro.
	 * `toc`, `tocpagebreak` e `indexinsert` são da mPDF e montam HTML a partir
	 * de texto (atributo ou título), que sairia desta conferência.
	 */
	private const FORBIDDEN_TAGS = array( 'annotation', 'applet', 'base', 'embed', 'frame', 'iframe', 'indexinsert', 'link', 'object', 'toc', 'tocpagebreak' );

	/** @var PdfDocument */
	private $document;

	public function __construct( PdfDocument $document ) {
		$this->document = $document;
	}

	/**
	 * @throws PdfAssetException Recurso recusado ou HTML que não é UTF-8.
	 */
	public function process( string $html ): string {
		if ( 1 !== preg_match( '//u', $html ) ) {
			throw new PdfAssetException( 'PDF: o HTML precisa estar em UTF-8.' );
		}

		// A mPDF apaga `\r` e `\f`, o que emendaria um nome partido depois da conferência.
		$html   = str_replace( array( "\0", "\r\n", "\r", "\f" ), array( '', "\n", "\n", ' ' ), $html );
		$out    = '';
		$offset = 0;
		$length = strlen( $html );

		while ( $offset < $length ) {
			$open = strpos( $html, '<', $offset );

			if ( false === $open ) {
				break;
			}

			$out   .= substr( $html, $offset, $open - $offset );
			$offset = $open;

			if ( '<!--' === substr( $html, $open, 4 ) ) {
				$end    = strpos( $html, '-->', $open + 2 );
				$offset = false === $end ? $length : $end + 3;
				continue;
			}

			$next = substr( $html, $open + 1, 1 );

			if ( '!' === $next || '?' === $next ) {
				$end    = strpos( $html, '>', $open );
				$offset = false === $end ? $length : $end + 1;

				if ( 0 === strcasecmp( substr( $html, $open, 15 ), '<!DOCTYPE html>' ) ) {
					$out .= '<!DOCTYPE html>';
				}
				continue;
			}

			if ( 1 !== preg_match( '~\G<(/?)([a-zA-Z][a-zA-Z0-9:_-]*+)(?=[\s/>]|$)~', $html, $match, 0, $open ) ) {
				$out .= '&lt;';
				++$offset;
				continue;
			}

			$closing = '/' === $match[1];
			$name    = $match[2];
			$offset  = $open + strlen( $match[0] );
			$attrs   = $this->readAttributes( $html, $offset );

			if ( $closing ) {
				$out .= '</' . $name . '>';
				continue;
			}

			$lower = strtolower( $name );

			if ( 'script' === $lower ) {
				$this->readRawText( $html, $offset, $lower );
				continue;
			}

			$out .= $this->buildTag( $name, $attrs );

			if ( 'style' === $lower ) {
				$out .= $this->processCss( $this->readRawText( $html, $offset, $lower ) ) . '</style>';
			}
		}

		$out .= substr( $html, min( $offset, $length ) );

		// A mPDF carrega o CSS de `@import x.css` achado em qualquer lugar do HTML,
		// inclusive no texto: o espaço fixo desfaz a chamada sem mudar o que se lê.
		return (string) preg_replace( '~(@import) ~i', "$1\u{00A0}", $out );
	}

	/**
	 * Lê os atributos como o navegador lê e avança $offset até depois do `>`.
	 *
	 * @return array<int,array{0:string,1:string|null}>
	 */
	private function readAttributes( string $html, int &$offset ): array {
		$attrs = array();

		while ( 1 === preg_match( '~\G[\s/]*+([^\s/>][^\s/>=]*+)(?:\s*+=\s*+("[^"]*+"?|\'[^\']*+\'?|[^\s>]*+))?~', $html, $match, 0, $offset ) ) {
			$offset += strlen( $match[0] );
			$value   = null;

			if ( isset( $match[2] ) ) {
				$value = (string) $match[2];

				if ( '' !== $value && ( '"' === $value[0] || "'" === $value[0] ) ) {
					$value = (string) substr( $value, 1, substr( $value, -1 ) === $value[0] && strlen( $value ) > 1 ? -1 : strlen( $value ) );
				}
			}

			$attrs[] = array( $match[1], $value );
		}

		$end    = strpos( $html, '>', $offset );
		$offset = false === $end ? strlen( $html ) : $end + 1;

		return $attrs;
	}

	/** Conteúdo cru de <style>/<script>, consumindo a marca de fechamento. */
	private function readRawText( string $html, int &$offset, string $tag ): string {
		if ( 1 === preg_match( '~</' . $tag . '(?=[\s/>])[^>]*>~i', $html, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
			$text   = substr( $html, $offset, $match[0][1] - $offset );
			$offset = $match[0][1] + strlen( $match[0][0] );

			return $text;
		}

		$text   = substr( $html, $offset );
		$offset = strlen( $html );

		return $text;
	}

	/**
	 * @param string                                   $name  Nome da marca.
	 * @param array<int,array{0:string,1:string|null}> $attrs Atributos lidos.
	 *
	 * @throws PdfAssetException Marca ou recurso recusado.
	 */
	private function buildTag( string $name, array $attrs ): string {
		$lower = strtolower( $name );

		if ( in_array( $lower, self::FORBIDDEN_TAGS, true ) ) {
			throw new PdfAssetException( "PDF: a marca <{$lower}> não é aceita no documento." );
		}

		$tag  = '<' . $name;
		$seen = array();

		foreach ( $attrs as $attr ) {
			$key   = strtolower( $attr[0] );
			$value = $attr[1];

			// Repetido: o navegador fica com o primeiro. `orig_src` é leitura
			// alternativa de arquivo da mPDF; `srcset` traria uma segunda lista.
			// Nome fora do comum faria o motor ler a marca de outro jeito.
			if ( 1 !== preg_match( '~^[a-z_:][a-z0-9_.:-]*+$~', $key ) || isset( $seen[ $key ] ) || 'orig_src' === $key || 'srcset' === $key ) {
				continue;
			}
			$seen[ $key ] = true;

			if ( null === $value ) {
				$tag .= ' ' . $attr[0];
				continue;
			}

			$decoded = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			if ( 'meta' === $lower && 'http-equiv' === $key && 'refresh' === strtolower( trim( $decoded ) ) ) {
				throw new PdfAssetException( 'PDF: redirecionamento por <meta> não é aceito no documento.' );
			}

			$isLink = 'a' === $lower || 'area' === $lower;

			if ( $isLink && ( 'href' === $key || 'xlink:href' === $key ) ) {
				$value = htmlspecialchars( $this->encodeLink( $decoded ), ENT_QUOTES, 'UTF-8' );
			} elseif ( 'style' === $key ) {
				$value = htmlspecialchars( $this->processCss( $decoded ), ENT_QUOTES, 'UTF-8' );
			} elseif ( 'src' === $key || 'background' === $key || 'poster' === $key || 'href' === $key || 'xlink:href' === $key ) {
				$value = htmlspecialchars( $this->resolve( $decoded, false ), ENT_QUOTES, 'UTF-8' );
			} else {
				$value = str_replace( array( '"', '<', '>' ), array( '&quot;', '&lt;', '&gt;' ), $value );
			}

			$value = $this->neutralize( $value );

			// A mPDF usa os atributos de <pre> e <textarea> como texto de troca de um
			// preg_replace: `$2` ali vira o conteúdo da marca, com tudo o que tiver.
			if ( 0 === strncmp( $lower, 'pre', 3 ) || 0 === strncmp( $lower, 'textarea', 8 ) ) {
				$value = str_replace( array( '$', '\\' ), array( '&#36;', '&#92;' ), $value );
			}

			$tag .= ' ' . $attr[0] . '="' . $value . '"';
		}

		return $tag . '>';
	}

	/**
	 * Valor entre aspas duplas que a mPDF não releia como outro atributo. Ela só
	 * cria aspas novas em dois casos (`Mpdf::WriteHTML()`, na leitura da marca):
	 * `='…'` e ` nome=valor`. O espaço antes de `nome=` vira espaço fixo e o
	 * apóstrofo depois de `=` vira apóstrofo curvo: o texto continua legível sem
	 * depender de entidade, que ela não decodifica em todo atributo.
	 */
	private function neutralize( string $value ): string {
		$value = (string) preg_replace( '~[ \t\n]++(?=\w++=)~', "\u{00A0}", $value );

		return str_replace( "='", "=\u{2019}", $value );
	}

	/**
	 * Destino de link: codifica só espaço, controle, aspas, `<`, `>`, `\` e `$`
	 * (a mPDF decodifica `&quot;` de volta dentro da marca e usa o destino como
	 * texto de troca de um preg_replace). `?a=1&b=2` passa igual.
	 */
	private function encodeLink( string $url ): string {
		return (string) preg_replace_callback(
			'~[\x00-\x20"\'<>\\\\$]~',
			static function ( array $found ): string {
				return rawurlencode( $found[0] );
			},
			trim( $url )
		);
	}

	private function processCss( string $css ): string {
		$css = (string) preg_replace( '~/\*.*?(\*/|$)~s', '', $css );

		// Escape de CSS (`\75rl(`) esconderia a chamada da conferência abaixo.
		if ( $this->countLoaders( $this->unescapeCss( $css ) ) !== $this->countLoaders( $css ) ) {
			throw new PdfAssetException( 'PDF: CSS com chamada de recurso disfarçada por escape.' );
		}

		if ( 1 === preg_match( '~@import|image-set\s*\(~i', $css ) ) {
			throw new PdfAssetException( 'PDF: @import e image-set não são aceitos no CSS do documento.' );
		}

		$result = preg_replace_callback(
			'~url\(\s*+("[^"]*+"|\'[^\']*+\'|[^)]*+)\s*+\)~i',
			function ( array $found ): string {
				$ref = trim( $found[1], " \t\r\n\"'" );

				return 'url("' . $this->resolve( $ref, true ) . '")';
			},
			$css
		);

		if ( null === $result ) {
			throw new PdfAssetException( 'PDF: não foi possível conferir o CSS do documento.' );
		}

		// Nenhum `<` sai cru de <style>: em cabeçalho e rodapé a mPDF não retira o
		// bloco antes de procurar marcas, e `content:"<img …>"` viraria imagem.
		return str_replace( '<', '\\3C ', $result );
	}

	private function countLoaders( string $css ): int {
		return (int) preg_match_all( '~url\s*\(|@import|image-set\s*\(~i', $css );
	}

	private function unescapeCss( string $css ): string {
		return (string) preg_replace_callback(
			'~\\\\(?:([0-9a-fA-F]{1,6})\s?|(.))~s',
			static function ( array $found ): string {
				if ( isset( $found[2] ) ) {
					return $found[2];
				}

				$code = (int) hexdec( $found[1] );

				return $code < 128 ? chr( $code ) : '?';
			},
			$css
		);
	}

	/**
	 * Devolve o recurso como `data:`, ou recusa. `#ancora` e vazio passam.
	 *
	 * @throws PdfAssetException Recurso recusado.
	 */
	private function resolve( string $ref, bool $allowFont ): string {
		$ref = trim( $ref );

		if ( '' === $ref || '#' === $ref[0] ) {
			return $ref;
		}

		if ( 0 === strncasecmp( $ref, 'data:', 5 ) ) {
			return $this->toDataUri( $this->decodeDataUri( $ref ), $allowFont, 'data:' );
		}

		try {
			$bytes = $this->readLocal( $ref );
		} catch ( PdfMissingAssetException $missing ) {
			// Logo apagada ou grande demais não pode impedir o recibo de sair:
			// o documento sai sem a imagem e o motivo vai para o log. Recurso
			// externo ou fora das pastas declaradas continua recusado.
			error_log( 'v3r-core PDF: ' . $missing->getMessage() . ' O documento saiu sem esse recurso.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return self::BLANK_PIXEL;
		}

		return $this->toDataUri( $bytes, $allowFont, $ref );
	}

	private function decodeDataUri( string $uri ): string {
		$comma = strpos( $uri, ',' );

		if ( false === $comma ) {
			throw new PdfAssetException( 'PDF: data URI malformado.' );
		}

		$data = substr( $uri, $comma + 1 );

		if ( false !== stripos( substr( $uri, 0, $comma ), ';base64' ) ) {
			$bytes = base64_decode( (string) preg_replace( '~\s+~', '', rawurldecode( $data ) ), true );

			if ( false === $bytes ) {
				throw new PdfAssetException( 'PDF: data URI com base64 inválido.' );
			}

			return $bytes;
		}

		return rawurldecode( $data );
	}

	private function readLocal( string $ref ): string {
		$path = null;

		foreach ( $this->document->urlMap() as $url => $dir ) {
			$prefix = rtrim( $url, '/' ) . '/';

			if ( 0 === strpos( $ref, $prefix ) ) {
				$relative = (string) preg_replace( '~[?#].*$~', '', substr( $ref, strlen( $prefix ) ) );
				$path     = rtrim( $dir, '/' ) . '/' . rawurldecode( $relative );
				break;
			}
		}

		if ( null === $path ) {
			if ( 0 === strncasecmp( $ref, 'file://', 7 ) ) {
				$path = (string) substr( $ref, 7 );
			} elseif ( 1 === preg_match( '~^(?:[a-z][a-z0-9+.-]+:|[/\\\\]{2})~i', $ref ) ) {
				throw new PdfAssetException( "PDF: recurso externo recusado: '{$ref}'. Use arquivo local de uma pasta declarada ou data URI." );
			} elseif ( '/' === $ref[0] ) {
				$path = $ref;
			} else {
				$dirs = $this->document->assetDirs();
				$path = isset( $dirs[0] ) ? rtrim( $dirs[0], '/' ) . '/' . $ref : null;
			}
		}

		$real = null === $path ? false : realpath( $path );

		if ( false === $real || ! is_file( $real ) ) {
			throw new PdfMissingAssetException( "PDF: arquivo não encontrado: '{$ref}'." );
		}

		if ( ! $this->isAllowed( $real ) ) {
			throw new PdfAssetException( "PDF: arquivo fora das pastas declaradas: '{$ref}'." );
		}

		if ( filesize( $real ) > self::MAX_BYTES ) {
			throw new PdfMissingAssetException( "PDF: arquivo acima de 5 MB: '{$ref}'." );
		}

		return (string) file_get_contents( $real );
	}

	private function isAllowed( string $real ): bool {
		$dirs = array_merge( $this->document->assetDirs(), array_values( $this->document->urlMap() ) );

		foreach ( $dirs as $dir ) {
			$base = realpath( $dir );

			if ( false !== $base && 0 === strpos( $real, rtrim( $base, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * O tipo vem do conteúdo, nunca da extensão nem do que o HTML declarou.
	 *
	 * @throws PdfAssetException Recurso que não é imagem (ou fonte, no CSS).
	 */
	private function toDataUri( string $bytes, bool $allowFont, string $ref ): string {
		if ( strlen( $bytes ) > self::MAX_BYTES ) {
			throw new PdfAssetException( 'PDF: recurso acima de 5 MB.' );
		}

		$head = substr( $bytes, 0, 4 );
		$info = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false é tratado abaixo.
		$mime = is_array( $info ) ? (string) $info['mime'] : '';

		if ( in_array( $mime, array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true ) ) {
			if ( ! $this->opens( $bytes, $mime ) ) {
				// Cabeçalho válido e dados estragados: a mPDF derrubaria o documento
				// inteiro, e o Chromium mostraria o ícone de imagem quebrada.
				error_log( "v3r-core PDF: imagem corrompida: '{$ref}'. O documento saiu sem essa imagem." ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				return self::BLANK_PIXEL;
			}

			if ( $this->document->isPdfA() && 'image/jpeg' !== $mime ) {
				$flat = $this->flatten( $bytes );

				if ( null !== $flat ) {
					$bytes = $flat;
					$mime  = 'image/png';
				}
			}
		} elseif ( 1 === preg_match( '~<svg[\s>/]~i', substr( $bytes, 0, 4096 ) ) ) {
			// SVG é documento: não pode, por dentro, pedir o que o HTML não pode.
			if ( 1 === preg_match( '~<!ENTITY|@import|\bhref\s*+=\s*+["\']?+\s*+(?!#|data:)|url\(\s*+["\']?+\s*+(?!#|data:)~i', $bytes ) ) {
				throw new PdfAssetException( 'PDF: SVG com referência externa recusado.' );
			}
			$mime = 'image/svg+xml';
		} elseif ( $allowFont && ( "\x00\x01\x00\x00" === $head || 'OTTO' === $head || 'wOFF' === $head || 'wOF2' === $head ) ) {
			$mime = 'font/ttf';
		} else {
			throw new PdfAssetException( "PDF: o recurso não é uma imagem aceita: '{$ref}'." );
		}

		return 'data:' . $mime . ';base64,' . base64_encode( $bytes );
	}

	/**
	 * A imagem abre de verdade? Confere decodificando com o GD, o mesmo que a
	 * mPDF usa. Sem GD, ou sem suporte do GD ao formato, não há como saber e a
	 * imagem segue como veio.
	 */
	private function opens( string $bytes, string $mime ): bool {
		$types = array(
			'image/png'  => defined( 'IMG_PNG' ) ? IMG_PNG : 0,
			'image/jpeg' => defined( 'IMG_JPG' ) ? IMG_JPG : 0,
			'image/gif'  => defined( 'IMG_GIF' ) ? IMG_GIF : 0,
			'image/webp' => defined( 'IMG_WEBP' ) ? IMG_WEBP : 0,
		);

		if ( ! function_exists( 'imagecreatefromstring' ) || ! function_exists( 'imagetypes' ) || 0 === ( imagetypes() & $types[ $mime ] ) ) {
			return true;
		}

		$image = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false é a resposta.

		return false !== $image;
	}

	/**
	 * PDF/A-1 não admite transparência, e a mPDF achata contra PRETO (defeito
	 * BUG-013 do Solidário, PdfLogo): achata contra branco antes. Sem GD,
	 * devolve null e a imagem segue como veio.
	 */
	private function flatten( string $bytes ): ?string {
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return null;
		}

		$source = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false é tratado abaixo.

		if ( false === $source ) {
			return null;
		}

		$width  = imagesx( $source );
		$height = imagesy( $source );
		$canvas = imagecreatetruecolor( $width, $height );

		if ( false === $canvas ) {
			return null;
		}

		imagefilledrectangle( $canvas, 0, 0, $width, $height, (int) imagecolorallocate( $canvas, 255, 255, 255 ) );
		imagecopy( $canvas, $source, 0, 0, 0, 0, $width, $height );

		ob_start();
		imagepng( $canvas );

		return (string) ob_get_clean();
	}
}
