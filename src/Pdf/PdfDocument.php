<?php
declare(strict_types=1);

namespace V3R\Core\Pdf;

/**
 * O que se quer imprimir: corpo, cabeçalho, rodapé, papel, metadados e as
 * pastas de onde imagem local pode sair. Imutável: cada with*() devolve cópia.
 *
 * Cabeçalho e rodapé são fragmentos de HTML repetidos em toda página (ou em
 * todas menos a primeira, com withoutBandsOnFirstPage()); neles `{PAGENO}` é o
 * número da página e `{nb}` o total, nos dois motores.
 */
final class PdfDocument {

	public const PORTRAIT  = 'P';
	public const LANDSCAPE = 'L';

	private const SIZES = array(
		'A4'     => array( 210.0, 297.0 ),
		'A5'     => array( 148.0, 210.0 ),
		'A6'     => array( 105.0, 148.0 ),
		'LETTER' => array( 215.9, 279.4 ),
	);

	/** @var string */
	private $html;

	/** @var string */
	private $headerHtml = '';

	/** @var string */
	private $footerHtml = '';

	/** @var array{0:float,1:float} Largura e altura em mm, em retrato. */
	private $size = array( 210.0, 297.0 );

	/** @var string */
	private $orientation = self::PORTRAIT;

	/** @var array{top:float,right:float,bottom:float,left:float} Milímetros. */
	private $margins = array(
		'top'    => 18.0,
		'right'  => 18.0,
		'bottom' => 18.0,
		'left'   => 18.0,
	);

	/** @var array{header:float,footer:float} Milímetros até a borda da folha. */
	private $bandDistance = array(
		'header' => MpdfEngine::EDGE_MM,
		'footer' => MpdfEngine::EDGE_MM,
	);

	/** @var bool */
	private $bandsOnFirstPage = true;

	/** @var string */
	private $title = '';

	/** @var string */
	private $author = '';

	/** @var string */
	private $creator = '';

	/** @var array<int,string> */
	private $keywords = array();

	/** @var bool */
	private $pdfA = false;

	/** @var bool */
	private $baseStyle = true;

	/** @var array<int,string> */
	private $assetDirs = array();

	/** @var array<string,string> Prefixo de URL → pasta local. */
	private $urlMap = array();

	public function __construct( string $html ) {
		$this->html = $html;
	}

	public function withHeader( string $html ): self {
		return $this->with( 'headerHtml', $html );
	}

	public function withFooter( string $html ): self {
		return $this->with( 'footerHtml', $html );
	}

	/**
	 * Capa: a primeira página sai sem cabeçalho e sem rodapé; as demais os têm,
	 * com a numeração do documento inteiro (a segunda é a "Página 2 de N").
	 * As margens não mudam: o espaço das faixas fica em branco na capa.
	 */
	public function withoutBandsOnFirstPage(): self {
		return $this->with( 'bandsOnFirstPage', false );
	}

	/**
	 * @param string|array<int,float|int> $size        'A4', 'A5', 'A6', 'Letter' ou [largura, altura] em mm.
	 * @param string                      $orientation PORTRAIT ou LANDSCAPE.
	 *
	 * @throws \InvalidArgumentException Tamanho ou orientação desconhecidos.
	 */
	public function withPaper( $size, string $orientation = self::PORTRAIT ): self {
		if ( is_string( $size ) ) {
			$key = strtoupper( $size );

			if ( ! isset( self::SIZES[ $key ] ) ) {
				throw new \InvalidArgumentException( "PdfDocument: tamanho de papel desconhecido '{$size}'." );
			}

			$size = self::SIZES[ $key ];
		}

		if ( ! isset( $size[0], $size[1] ) || $size[0] <= 0 || $size[1] <= 0 ) {
			throw new \InvalidArgumentException( 'PdfDocument: tamanho de papel inválido.' );
		}

		if ( self::PORTRAIT !== $orientation && self::LANDSCAPE !== $orientation ) {
			throw new \InvalidArgumentException( "PdfDocument: orientação desconhecida '{$orientation}'." );
		}

		$copy              = clone $this;
		$copy->size        = array( (float) $size[0], (float) $size[1] );
		$copy->orientation = $orientation;

		return $copy;
	}

	/**
	 * Milímetros. Cabeçalho e rodapé são impressos DENTRO das margens de cima e de baixo.
	 *
	 * @throws \InvalidArgumentException Margem negativa.
	 */
	public function withMargins( float $top, float $right, float $bottom, float $left ): self {
		if ( $top < 0 || $right < 0 || $bottom < 0 || $left < 0 ) {
			throw new \InvalidArgumentException( 'PdfDocument: margem negativa.' );
		}

		return $this->with(
			'margins',
			array(
				'top'    => $top,
				'right'  => $right,
				'bottom' => $bottom,
				'left'   => $left,
			)
		);
	}

	/**
	 * Milímetros entre o cabeçalho e a borda de cima, e entre o rodapé e a de
	 * baixo. Padrão: 5 mm nos dois. Não muda as margens do corpo.
	 *
	 * @throws \InvalidArgumentException Distância negativa.
	 */
	public function withHeaderFooterDistance( float $header, float $footer ): self {
		if ( $header < 0 || $footer < 0 ) {
			throw new \InvalidArgumentException( 'PdfDocument: distância negativa.' );
		}

		return $this->with(
			'bandDistance',
			array(
				'header' => $header,
				'footer' => $footer,
			)
		);
	}

	public function withMetadata( string $title, string $author = '', string $creator = '' ): self {
		$copy          = clone $this;
		$copy->title   = $title;
		$copy->author  = $author;
		$copy->creator = $creator;

		return $copy;
	}

	/** Acrescenta uma palavra-chave ao metadado do arquivo. */
	public function withKeyword( string $keyword ): self {
		$keywords   = $this->keywords;
		$keywords[] = $keyword;

		return $this->with( 'keywords', $keywords );
	}

	/**
	 * A folha de estilo comum aos dois motores (fonte, entrelinha, parágrafo,
	 * margem do corpo) vem ligada: sem ela cada motor usa o padrão dele e o
	 * mesmo documento pagina diferente. Desligue só para preservar o leiaute de
	 * um documento que já sai pela mPDF.
	 */
	public function withBaseStyle( bool $baseStyle ): self {
		return $this->with( 'baseStyle', $baseStyle );
	}

	/** O CSS comum, ou vazio. Vem antes do CSS do documento, que o sobrepõe. */
	public function baseStyleTag(): string {
		return $this->baseStyle
			? '<style>body{margin:0;padding:0;font-family:"DejaVu Sans";font-size:10pt;line-height:1.35}p{margin:0 0 6pt 0}</style>'
			: '';
	}

	/** Pede PDF/A-1b. */
	public function withPdfA( bool $pdfA = true ): self {
		return $this->with( 'pdfA', $pdfA );
	}

	/**
	 * De onde imagem (e fonte) local pode ser lida. Caminho relativo no HTML
	 * resolve contra a primeira pasta. Sem pasta declarada, só `data:` passa.
	 *
	 * $urlMap troca um prefixo de URL (ex.: a URL dos uploads) pela pasta local
	 * correspondente, para o arquivo ser lido do disco — a biblioteca nunca faz
	 * requisição para buscar recurso do documento.
	 *
	 * @param array<int,string>    $dirs
	 * @param array<string,string> $urlMap
	 */
	public function withAssets( array $dirs, array $urlMap = array() ): self {
		$copy            = clone $this;
		$copy->assetDirs = array_values( $dirs );
		$copy->urlMap    = $urlMap;

		return $copy;
	}

	public function html(): string {
		return $this->html;
	}

	public function headerHtml(): string {
		return $this->headerHtml;
	}

	public function footerHtml(): string {
		return $this->footerHtml;
	}

	public function bandsOnFirstPage(): bool {
		return $this->bandsOnFirstPage;
	}

	public function widthMm(): float {
		return self::LANDSCAPE === $this->orientation ? $this->size[1] : $this->size[0];
	}

	public function heightMm(): float {
		return self::LANDSCAPE === $this->orientation ? $this->size[0] : $this->size[1];
	}

	/** @return array{top:float,right:float,bottom:float,left:float} */
	public function margins(): array {
		return $this->margins;
	}

	public function headerDistance(): float {
		return $this->bandDistance['header'];
	}

	public function footerDistance(): float {
		return $this->bandDistance['footer'];
	}

	public function title(): string {
		return $this->title;
	}

	public function author(): string {
		return $this->author;
	}

	public function creator(): string {
		return $this->creator;
	}

	/** @return array<int,string> */
	public function keywords(): array {
		return $this->keywords;
	}

	public function isPdfA(): bool {
		return $this->pdfA;
	}

	/** @return array<int,string> */
	public function assetDirs(): array {
		return $this->assetDirs;
	}

	/** @return array<string,string> */
	public function urlMap(): array {
		return $this->urlMap;
	}

	/**
	 * @param string $property Nome da propriedade.
	 * @param mixed  $value    Novo valor.
	 */
	private function with( string $property, $value ): self {
		$copy              = clone $this;
		$copy->{$property} = $value;

		return $copy;
	}
}
