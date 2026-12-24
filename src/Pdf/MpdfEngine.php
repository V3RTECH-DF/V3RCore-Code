<?php
declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions -- arquivo local de quem chama; a biblioteca roda também sem o WordPress carregado.

namespace V3R\Core\Pdf;

/**
 * Motor local e principal (V3RCore-Code#16, decisão de 24/12/2026): o documento
 * não sai do servidor do site.
 *
 * A mPDF é opt-in: quem a declara e prefixa é o plugin, então o nome da classe
 * muda de plugin para plugin e a biblioteca o recebe pronto — o nome, ou uma
 * fábrica `fn( array $config ): object`. Nenhum código aqui cita a classe.
 */
final class MpdfEngine implements PdfEngineInterface {

	/** Distância do cabeçalho e do rodapé até a borda da folha, em mm. */
	public const EDGE_MM = 5.0;

	/** @var string|callable */
	private $factory;

	/** @var string */
	private $tempDir;

	/** @var array<string,mixed> */
	private $config;

	/**
	 * @param string|callable     $factory Nome (prefixado) da classe da mPDF, ou fábrica que recebe a configuração.
	 * @param string              $tempDir Pasta gravável e não servida pela web, para o cache de fontes.
	 * @param array<string,mixed> $config  Ajustes extras da mPDF (ex.: default_font). Não vencem os de segurança.
	 */
	public function __construct( $factory, string $tempDir, array $config = array() ) {
		$this->factory = $factory;
		$this->tempDir = rtrim( $tempDir, '/' );
		$this->config  = $config;
	}

	public function name(): string {
		return 'mpdf';
	}

	public function render( PdfDocument $document ): string {
		$guard  = new AssetGuard( $document );
		$images = array();
		$header = $this->extractImages( $guard->process( $document->headerHtml() ), $images );
		$footer = $this->extractImages( $guard->process( $document->footerHtml() ), $images );
		$body   = $this->extractImages( $guard->process( $document->html() ), $images );

		if ( ! is_dir( $this->tempDir ) && ! mkdir( $this->tempDir, 0700, true ) && ! is_dir( $this->tempDir ) ) {
			throw new PdfRenderException( "mPDF: não foi possível criar a pasta temporária '{$this->tempDir}'." );
		}

		try {
			$mpdf = $this->create( $this->buildConfig( $document ) );

			// Só arquivo local: nada de http(s), ftp ou phar saindo do servidor.
			$mpdf->whitelistStreamWrappers = array( 'file' );
			$mpdf->showImageErrors         = true;

			foreach ( $images as $key => $bytes ) {
				$mpdf->imageVars[ $key ] = $bytes;
			}

			$mpdf->SetTitle( $document->title() );
			$mpdf->SetAuthor( $document->author() );
			$mpdf->SetCreator( $document->creator() );
			$mpdf->SetKeywords( implode( '; ', array_merge( array( 'v3r-pdf-engine:' . $this->name() ), $document->keywords() ) ) );

			// Antes do corpo: a primeira página nasce no primeiro WriteHTML.
			if ( '' !== $header ) {
				$mpdf->SetHTMLHeader( $header );
			}
			if ( '' !== $footer ) {
				$mpdf->SetHTMLFooter( $footer );
			}

			$mpdf->WriteHTML( $document->baseStyleTag() . $body );

			$bytes = (string) $mpdf->Output( '', 'S' );
		} catch ( PdfException $e ) {
			throw $e;
		} catch ( \Throwable $e ) {
			throw new PdfRenderException( 'mPDF falhou: ' . $e->getMessage(), 0, $e );
		}

		if ( 0 !== strpos( $bytes, '%PDF-' ) ) {
			throw new PdfRenderException( 'mPDF não devolveu um PDF.' );
		}

		return $bytes;
	}

	/** @return array<string,mixed> */
	private function buildConfig( PdfDocument $document ): array {
		$margins = $document->margins();
		$config  = array_merge( array( 'default_font' => 'dejavusans' ), $this->config );

		return array_merge(
			$config,
			array(
				'mode'                => 'utf-8',
				'format'              => array( $document->widthMm(), $document->heightMm() ),
				'orientation'         => 'P',
				'margin_top'          => $margins['top'],
				'margin_right'        => $margins['right'],
				'margin_bottom'       => $margins['bottom'],
				'margin_left'         => $margins['left'],
				'margin_header'       => self::EDGE_MM,
				'margin_footer'       => self::EDGE_MM,
				// Cabeçalho alto empurra o corpo em vez de ficar por cima dele.
				'setAutoTopMargin'    => '' !== $document->headerHtml() ? 'stretch' : false,
				'setAutoBottomMargin' => '' !== $document->footerHtml() ? 'stretch' : false,
				'tempDir'             => $this->tempDir,
				'PDFA'                => $document->isPdfA(),
				'PDFAauto'            => $document->isPdfA(),
				'PDFAversion'         => '1-B',
			)
		);
	}

	/**
	 * @param array<string,mixed> $config Configuração da mPDF.
	 *
	 * @return mixed O objeto da mPDF (classe conhecida só pelo plugin).
	 *
	 * @throws PdfRenderException Biblioteca ausente.
	 */
	private function create( array $config ) {
		$factory = $this->factory;

		if ( is_string( $factory ) && class_exists( $factory ) ) {
			return new $factory( $config );
		}

		if ( is_callable( $factory ) ) {
			return $factory( $config );
		}

		throw new PdfRenderException( 'mPDF indisponível: o plugin precisa declarar e prefixar mpdf/mpdf e informar o nome da classe.' );
	}

	/**
	 * Imagem embutida vai para o `var:` da mPDF: um logotipo em data URI passa
	 * fácil do limite de tamanho de HTML dela (pcre.backtrack_limit).
	 *
	 * @param string               $html   HTML já conferido.
	 * @param array<string,string> $images Recebe nome → bytes.
	 */
	private function extractImages( string $html, array &$images ): string {
		$offset = 0;
		$out    = '';

		// Sem expressão regular sobre o base64: o mesmo limite de PCRE valeria aqui.
		while ( false !== ( $start = strpos( $html, ' src="data:image/', $offset ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$comma = strpos( $html, ';base64,', $start );
			$end   = false === $comma ? false : strpos( $html, '"', $comma );

			if ( false === $end ) {
				break;
			}

			$mime = substr( $html, $start + 11, $comma - $start - 11 );

			if ( 'svg+xml' === substr( $mime, -7 ) ) {
				$out   .= substr( $html, $offset, $end - $offset );
				$offset = $end;
				continue;
			}

			$key            = 'v3rimg' . count( $images );
			$images[ $key ] = (string) base64_decode( substr( $html, $comma + 8, $end - $comma - 8 ), true );
			$out           .= substr( $html, $offset, $start - $offset ) . ' src="var:' . $key;
			$offset         = $end;
		}

		return $out . substr( $html, $offset );
	}
}
