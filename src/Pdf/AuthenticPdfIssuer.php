<?php
declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions -- arquivo local de quem chama; a biblioteca roda também sem o WordPress carregado.

namespace V3R\Core\Pdf;

use V3R\Core\Signing\AuthenticityRegistry;

/**
 * Junta a geração ao código de autenticidade (Signing), na única ordem que
 * funciona: emitir → imprimir no rodapé → (assinar) → selar o arquivo final.
 */
final class AuthenticPdfIssuer {

	/** Margem de baixo mínima para o bloco do código caber (o Chromium corta o que passa). */
	private const MIN_BOTTOM_MM = 32.0;

	/** @var PdfService */
	private $pdf;

	/** @var AuthenticityRegistry */
	private $registry;

	/** @var QrCode|null */
	private $qrCode;

	/** @var string */
	private $codeLabel;

	/** @var string */
	private $urlLabel;

	public function __construct(
		PdfService $pdf,
		AuthenticityRegistry $registry,
		?QrCode $qrCode = null,
		string $codeLabel = 'Código de autenticidade',
		string $urlLabel = 'Confira em'
	) {
		$this->pdf       = $pdf;
		$this->registry  = $registry;
		$this->qrCode    = $qrCode;
		$this->codeLabel = $codeLabel;
		$this->urlLabel  = $urlLabel;
	}

	/**
	 * - $path: arquivo de destino.
	 * - $mode: um dos valores de SigningMode.
	 * - $verificationUrl: `fn( string $code ): string`, endereço http(s) da conferência.
	 * - $sign: `fn( string $path )` que assina o arquivo; se devolver caminho, é ele o final.
	 * - $sourceReference: ver AuthenticityRegistry::issue().
	 * - $reuseCode: código já emitido e não selado (nova tentativa após falha).
	 *
	 * @throws PdfIssueException Qualquer falha depois de emitido o código; o arquivo gravado é removido.
	 */
	public function issue(
		PdfDocument $document,
		string $path,
		string $mode,
		callable $verificationUrl,
		?callable $sign = null,
		?string $sourceReference = null,
		?string $reuseCode = null
	): AuthenticPdf {
		if ( null === $reuseCode ) {
			$record = $this->registry->issue( $mode, $sourceReference );
		} else {
			$record = $this->registry->find( $reuseCode );

			if ( null === $record || $record->isSealed() || $record->mode() !== $mode ) {
				throw new PdfIssueException( $reuseCode, 'PDF: o código informado não existe, já foi selado ou está em outro modo (use changeMode).' );
			}
		}

		$code    = $record->code();
		$written = array();

		try {
			$result = $this->pdf->render( $this->stamp( $document, $code, (string) $verificationUrl( $code ) ) );
			$result->saveTo( $path );
			$written[] = $path;
			$final     = $path;

			if ( null !== $sign ) {
				$signed = $sign( $path );

				if ( is_string( $signed ) && '' !== $signed && $signed !== $path ) {
					$final     = $signed;
					$written[] = $signed;
					// O original sem assinatura já diz "certificado": não fica para trás.
					unlink( $path );
				}
			}

			return new AuthenticPdf( $final, $this->registry->seal( $code, $final ), $result );
		} catch ( \Throwable $e ) {
			foreach ( $written as $file ) {
				if ( is_file( $file ) ) {
					unlink( $file );
				}
			}

			throw new PdfIssueException( $code, 'PDF: o documento com código de autenticidade não ficou pronto: ' . $e->getMessage(), $e );
		}
	}

	/**
	 * Acrescenta o código, o endereço e o QR ao rodapé do documento.
	 *
	 * @throws \InvalidArgumentException Endereço que não é http(s).
	 */
	private function stamp( PdfDocument $document, string $code, string $url ): PdfDocument {
		if ( 1 !== preg_match( '~^https?://~i', $url ) ) {
			throw new \InvalidArgumentException( 'PDF: o endereço de conferência precisa ser http(s).' );
		}

		$escape = static function ( string $text ): string {
			return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
		};
		$text   = $escape( $this->codeLabel ) . ': <b>' . $escape( $code ) . '</b><br>'
			. $escape( $this->urlLabel ) . ' <a href="' . $escape( $url ) . '">' . $escape( $url ) . '</a>';
		$qr     = null === $this->qrCode ? '' : '<td style="width:18mm"><img src="' . $this->qrCode->dataUri( $url ) . '" style="width:16mm;height:16mm"></td>';
		$block  = '<table style="width:100%;border-collapse:collapse;font-size:7.5pt"><tr>' . $qr
			. '<td style="vertical-align:middle;text-align:left">' . $text . '</td></tr></table>';

		$margins = $document->margins();

		return $document
			->withFooter( $document->footerHtml() . $block )
			->withMargins( $margins['top'], $margins['right'], max( self::MIN_BOTTOM_MM, $margins['bottom'] ), $margins['left'] );
	}
}
