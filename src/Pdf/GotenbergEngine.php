<?php
declare(strict_types=1);

namespace V3R\Core\Pdf;

/**
 * Motor opcional (Chromium por HTTP). Comportamento fixado aqui, que as três
 * implementações anteriores da casa resolviam cada uma de um jeito:
 *
 * - papel e margens vão sempre na requisição (`preferCssPageSize` desligado);
 * - cabeçalho e rodapé são os do documento ou nenhum — nunca o padrão do
 *   Chromium (data, título e endereço), que o Gotenberg só imprime se pedido;
 * - fundo impresso (`printBackground`);
 * - nenhum redirecionamento é seguido: o documento e a credencial só vão para o
 *   endereço configurado;
 * - o documento roda sob política que proíbe script e qualquer busca na rede.
 */
final class GotenbergEngine implements PdfEngineInterface {

	private const CSP = "default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:";

	/** @var GotenbergConfig */
	private $config;

	/** @var callable */
	private $transport;

	/**
	 * $transport é `fn( string $url, array $args )` com o contrato de
	 * wp_remote_post, que é o padrão.
	 */
	public function __construct( GotenbergConfig $config, ?callable $transport = null ) {
		$this->config    = $config;
		$this->transport = $transport ?? 'wp_remote_post';
	}

	public function name(): string {
		return 'gotenberg';
	}

	public function render( PdfDocument $document ): string {
		$guard   = new AssetGuard( $document );
		$margins = $document->margins();
		$files   = array( 'index.html' => $this->page( $document, $guard->process( $document->html() ) ) );

		if ( '' !== $document->headerHtml() ) {
			$files['header.html'] = $this->band( $guard->process( $document->headerHtml() ), $margins, 'top', $document->headerDistance() );
		}
		if ( '' !== $document->footerHtml() ) {
			$files['footer.html'] = $this->band( $guard->process( $document->footerHtml() ), $margins, 'bottom', $document->footerDistance() );
		}

		$fields = array(
			'paperWidth'        => $document->widthMm() . 'mm',
			'paperHeight'       => $document->heightMm() . 'mm',
			'marginTop'         => $margins['top'] . 'mm',
			'marginRight'       => $margins['right'] . 'mm',
			'marginBottom'      => $margins['bottom'] . 'mm',
			'marginLeft'        => $margins['left'] . 'mm',
			'preferCssPageSize' => 'false',
			'printBackground'   => 'true',
			'metadata'          => (string) json_encode(
				array_filter(
					array(
						'Title'    => $document->title(),
						'Author'   => $document->author(),
						'Creator'  => $document->creator(),
						'Keywords' => implode( '; ', array_merge( array( 'v3r-pdf-engine:' . $this->name() ), $document->keywords() ) ),
					)
				)
			),
		);

		if ( $document->isPdfA() ) {
			$fields['pdfa'] = 'PDF/A-1b';
		}

		return $this->post( $fields, $files );
	}

	/**
	 * @param array<string,string> $fields Campos do formulário.
	 * @param array<string,string> $files  Nome → conteúdo.
	 *
	 * @throws PdfRenderException Falha do serviço.
	 */
	private function post( array $fields, array $files ): string {
		$boundary = 'v3rpdf' . bin2hex( random_bytes( 16 ) );
		$body     = '';

		foreach ( $fields as $name => $value ) {
			$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
		}
		foreach ( $files as $name => $content ) {
			$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"files\"; filename=\"{$name}\"\r\nContent-Type: text/html; charset=utf-8\r\n\r\n{$content}\r\n";
		}
		$body .= "--{$boundary}--\r\n";

		$headers       = array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary );
		$authorization = $this->config->authorization();

		if ( null !== $authorization ) {
			$headers['Authorization'] = $authorization;
		}

		if ( ! is_callable( $this->transport ) ) {
			throw new PdfRenderException( 'Gotenberg: wp_remote_post indisponível (WordPress não carregado).' );
		}

		$response = ( $this->transport )(
			$this->config->url() . '/forms/chromium/convert/html',
			array(
				'timeout'     => $this->config->timeout(),
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => $body,
			)
		);

		if ( ! is_array( $response ) ) {
			$detail = is_object( $response ) && method_exists( $response, 'get_error_message' ) ? (string) $response->get_error_message() : 'sem resposta';

			throw new PdfRenderException( 'Gotenberg indisponível: ' . $detail );
		}

		$code = (int) ( $response['response']['code'] ?? 0 );

		if ( $code >= 300 && $code < 400 ) {
			throw new PdfRenderException( "Gotenberg: redirecionamento (HTTP {$code}) recusado; o documento só vai para o endereço configurado." );
		}

		if ( 200 !== $code ) {
			throw new PdfRenderException( "Gotenberg respondeu HTTP {$code}." );
		}

		$pdf = (string) ( $response['body'] ?? '' );

		if ( 0 !== strpos( $pdf, '%PDF-' ) ) {
			throw new PdfRenderException( 'Gotenberg não devolveu um PDF.' );
		}

		return $pdf;
	}

	/**
	 * A política vem antes de tudo: o HTML5 a põe no <head> mesmo quando o
	 * documento traz <html> e <head> próprios depois.
	 */
	private function page( PdfDocument $document, string $html ): string {
		return '<!DOCTYPE html><meta charset="utf-8">'
			. '<meta http-equiv="Content-Security-Policy" content="' . self::CSP . '">'
			. '<title>' . htmlspecialchars( $document->title(), ENT_QUOTES, 'UTF-8' ) . '</title>'
			. $document->baseStyleTag()
			. str_ireplace( '<!DOCTYPE html>', '', $html );
	}

	/**
	 * Cabeçalho e rodapé são documentos à parte no Chromium: sem o CSS do
	 * corpo, com fonte minúscula por padrão e sem as margens laterais.
	 *
	 * @param string                                               $html    Fragmento já conferido.
	 * @param array{top:float,right:float,bottom:float,left:float} $margins Margens da folha.
	 * @param string                                               $edge    top ou bottom.
	 * @param float                                                $distance Milímetros até essa borda.
	 */
	private function band( string $html, array $margins, string $edge, float $distance ): string {
		$html = str_replace(
			array( '{PAGENO}', '{nb}' ),
			array( '<span class="pageNumber"></span>', '<span class="totalPages"></span>' ),
			$html
		);

		return '<!DOCTYPE html><meta charset="utf-8">'
			. '<meta http-equiv="Content-Security-Policy" content="' . self::CSP . '">'
			. '<style>html{-webkit-print-color-adjust:exact}body{margin:0;padding:0;width:100%;font-family:"DejaVu Sans",sans-serif;font-size:10pt;line-height:1.35}'
			. '#header,#footer{padding:0!important}'
			. '.v3r-band{box-sizing:border-box;width:100%;padding:0 ' . $margins['right'] . 'mm 0 ' . $margins['left'] . 'mm;margin-' . $edge . ':' . $distance . 'mm}</style>'
			. '<div class="v3r-band">' . str_ireplace( '<!DOCTYPE html>', '', $html ) . '</div>';
	}
}
