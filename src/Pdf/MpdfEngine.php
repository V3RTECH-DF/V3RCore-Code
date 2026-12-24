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

	/** Distância padrão do cabeçalho e do rodapé até a borda da folha, em mm. */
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
	 *                                     `sans_fonts` e `fontdata` aqui substituem os ajustes da fachada.
	 */
	public function __construct( $factory, string $tempDir, array $config = array() ) {
		$this->factory = $factory;
		$this->tempDir = rtrim( $tempDir, '/' );
		$this->config  = $config;
	}

	public function name(): string {
		return 'mpdf';
	}

	/**
	 * Há como gerar pelo motor local? Não constrói nada: a classe (com o nome
	 * prefixado que o plugin informou) existe, ou há uma fábrica.
	 */
	public function isAvailable(): bool {
		return ( is_string( $this->factory ) && class_exists( $this->factory ) ) || is_callable( $this->factory );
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
			$this->tuneFonts( $mpdf );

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

			// Capa: as faixas de cada página ficam guardadas até o fechamento do
			// arquivo; tirar as da primeira não mexe na paginação nem no {nb}.
			if ( ! $document->bandsOnFirstPage() && is_array( $mpdf->saveHTMLHeader ) && is_array( $mpdf->saveHTMLFooter ) ) {
				unset( $mpdf->saveHTMLHeader[1], $mpdf->saveHTMLFooter[1] );
			}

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
				'margin_header'       => $document->headerDistance(),
				'margin_footer'       => $document->footerDistance(),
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
	 * Ajustes de fonte sobre o objeto pronto: assim valem também para a fábrica,
	 * sem a biblioteca precisar do nome prefixado das classes de configuração.
	 *
	 * - Fonte genérica sem serifa é a DejaVu Sans. Na mPDF é a condensada, cerca
	 *   de 10% mais estreita que no Chromium, e `font-family: DejaVu Sans, …`
	 *   sem aspas cai nela.
	 * - Sem OpenType nos trechos em latim (bit 0x01 de `useOTL`): a ligadura
	 *   "fi"/"fl" troca o texto copiado e buscado no PDF. Por CSS não resolve:
	 *   tabela, cabeçalho e rodapé não herdam o do corpo.
	 * - Fonte cujo arquivo não foi empacotado sai da lista, e a mPDF usa outra
	 *   em vez de falhar.
	 *
	 * @param mixed $mpdf Objeto devolvido pela classe ou fábrica.
	 */
	private function tuneFonts( $mpdf ): void {
		if ( ! is_object( $mpdf ) || ! isset( $mpdf->fontdata, $mpdf->sans_fonts, $mpdf->fonts ) ) {
			return;
		}

		if ( ! isset( $this->config['sans_fonts'] ) ) {
			$mpdf->sans_fonts = array_values( array_unique( array_merge( array( 'dejavusans' ), $mpdf->sans_fonts ) ) );
		}

		if ( ! isset( $this->config['fontdata'] ) ) {
			$fontdata = $mpdf->fontdata;
			$loaded   = $mpdf->fonts; // A fonte padrão já vem carregada do construtor.

			foreach ( $fontdata as $family => $font ) {
				if ( isset( $font['useOTL'] ) ) {
					$fontdata[ $family ]['useOTL'] = $font['useOTL'] & ~0x01;
				}
			}
			foreach ( $loaded as $key => $font ) {
				if ( ! empty( $font['useOTL'] ) ) {
					$loaded[ $key ]['useOTL'] = $font['useOTL'] & ~0x01;
				}
			}

			$mpdf->fontdata = $fontdata;
			$mpdf->fonts    = $loaded;
		}

		$this->forgetMissingFonts( $mpdf );
	}

	/**
	 * Tira da mPDF as famílias e os estilos sem arquivo.
	 *
	 * @param mixed $mpdf Objeto da mPDF.
	 */
	private function forgetMissingFonts( $mpdf ): void {
		$dirs = $this->fontDirs( $mpdf );

		if ( array() === $dirs ) {
			return;
		}

		$fontdata = $mpdf->fontdata;
		$missing  = array();

		foreach ( $fontdata as $family => $font ) {
			foreach ( array( 'R', 'B', 'I', 'BI' ) as $style ) {
				if ( ! empty( $font[ $style ] ) && ! $this->fileInDirs( (string) $font[ $style ], $dirs ) ) {
					unset( $fontdata[ $family ][ $style ] );
					$missing[] = $family . ( 'R' === $style ? '' : $style );
				}
			}

			// Sem a regular, a mPDF não usa a família.
			if ( empty( $fontdata[ $family ]['R'] ) ) {
				unset( $fontdata[ $family ] );
				array_push( $missing, $family . 'B', $family . 'I', $family . 'BI' );
			}
		}

		if ( array() === $missing ) {
			return;
		}

		foreach ( $fontdata as $family => $font ) {
			if ( isset( $font['sip-ext'] ) && ! isset( $fontdata[ $font['sip-ext'] ] ) ) {
				unset( $fontdata[ $family ]['sip-ext'] );
			}
		}

		$mpdf->fontdata                = $fontdata;
		$mpdf->available_unifonts      = array_values( array_diff( $mpdf->available_unifonts, $missing ) );
		$mpdf->default_available_fonts = array_values( array_diff( $mpdf->default_available_fonts, $missing ) );
	}

	/**
	 * Pastas de fonte em uso. A propriedade é privada na classe da mPDF.
	 *
	 * @return array<int,string>
	 */
	private function fontDirs( object $mpdf ): array {
		for ( $class = new \ReflectionClass( $mpdf ); false !== $class; $class = $class->getParentClass() ) {
			if ( $class->hasProperty( 'fontDir' ) ) {
				return array_values( (array) $class->getProperty( 'fontDir' )->getValue( $mpdf ) );
			}
		}

		return array();
	}

	/**
	 * O arquivo de fonte está em alguma das pastas?
	 *
	 * @param string            $file Nome do arquivo.
	 * @param array<int,string> $dirs Pastas de fonte.
	 */
	private function fileInDirs( string $file, array $dirs ): bool {
		foreach ( $dirs as $dir ) {
			if ( is_file( rtrim( (string) $dir, '/' ) . '/' . $file ) ) {
				return true;
			}
		}

		return false;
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
