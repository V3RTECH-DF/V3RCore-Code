<?php
declare(strict_types=1);

namespace V3R\Core\Notification;

/**
 * Esqueleto HTML NEUTRO de e-mail, opcional: tabelas, CSS inline, 600 px,
 * compatível com o Outlook. O visual é do produto (logo, cor, rodapé e o
 * miolo). Tudo o que entra pelos encaixes é escapado; o miolo passado a
 * wrap() é HTML do produto e entra como está.
 */
final class EmailLayout {

	private const FONT = 'font-family:Arial,Helvetica,sans-serif;';

	/** @var string */
	private $brandName;

	/** @var string|null */
	private $logoUrl;

	/** @var string */
	private $primaryColor;

	/** @var string */
	private $footerText;

	/**
	 * @param string      $brandName    Nome do produto ou da organização.
	 * @param string|null $logoUrl      URL http(s) da logo; outra coisa é ignorada e vale o nome.
	 * @param string|null $primaryColor `#rgb` ou `#rrggbb`; inválida cai no cinza escuro.
	 * @param string      $footerText   Texto puro; quebras de linha são mantidas.
	 */
	public function __construct( string $brandName = '', ?string $logoUrl = null, ?string $primaryColor = null, string $footerText = '' ) {
		$this->brandName    = $brandName;
		$this->logoUrl      = null !== $logoUrl && 1 === preg_match( '#^https?://#i', $logoUrl ) ? $logoUrl : null;
		$this->primaryColor = self::normalizeColor( $primaryColor );
		$this->footerText   = $footerText;
	}

	public function primaryColor(): string {
		return $this->primaryColor;
	}

	/**
	 * Preto ou branco, o de maior contraste sobre a cor primária (sempre
	 * 4,5:1 ou mais, WCAG AA). Use também no botão do miolo.
	 */
	public function textColorOnPrimary(): string {
		$channels = array();
		foreach ( array( 1, 3, 5 ) as $offset ) {
			$value      = hexdec( substr( $this->primaryColor, $offset, 2 ) ) / 255;
			$channels[] = $value <= 0.04045 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
		}
		$luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

		return 1.05 / ( $luminance + 0.05 ) >= ( $luminance + 0.05 ) / 0.05 ? '#ffffff' : '#000000';
	}

	public function wrap( string $contentHtml ): string {
		$name    = $this->escape( $this->brandName );
		$primary = $this->primaryColor;

		$mark = '';
		if ( null !== $this->logoUrl ) {
			$mark = '<tr><td align="center" bgcolor="#ffffff" style="background-color:#ffffff;padding:24px;">'
				. '<img src="' . $this->escape( $this->logoUrl ) . '" alt="' . $name . '" width="160" style="display:block;margin:0 auto;max-width:160px;height:auto;border:0;" />'
				. '</td></tr>';
		}

		// Sem logo o nome vai na faixa colorida; com logo, a faixa é só um filete (o nome já está no alt).
		if ( null === $this->logoUrl && '' !== $name ) {
			$band = '<tr><td align="center" bgcolor="' . $primary . '" style="background-color:' . $primary . ';color:' . $this->textColorOnPrimary() . ';padding:16px 24px;' . self::FONT . 'font-size:20px;font-weight:bold;">' . $name . '</td></tr>';
		} else {
			$band = '<tr><td bgcolor="' . $primary . '" style="background-color:' . $primary . ';height:4px;font-size:0;line-height:0;">&nbsp;</td></tr>';
		}

		$footer = '';
		if ( '' !== $this->footerText ) {
			$footer = '<tr><td align="center" style="padding:16px 24px;border-top:1px solid #e0e0e0;' . self::FONT . 'font-size:12px;line-height:1.5;color:#595959;">'
				. nl2br( $this->escape( $this->footerText ) )
				. '</td></tr>';
		}

		return '<!DOCTYPE html>'
			. '<html lang="pt-BR"><head><meta charset="UTF-8">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1.0"><title>' . $name . '</title></head>'
			. '<body style="margin:0;padding:0;background-color:#f4f4f4;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f4f4">'
			. '<tr><td align="center" style="padding:24px 12px;">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:600px;background-color:#ffffff;">'
			. $mark
			. $band
			. '<tr><td style="padding:24px;' . self::FONT . 'font-size:14px;line-height:1.5;color:#1a1a1a;">' . $contentHtml . '</td></tr>'
			. $footer
			. '</table></td></tr></table></body></html>';
	}

	private static function normalizeColor( ?string $color ): string {
		if ( null === $color || 1 !== preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})\z/i', $color ) ) {
			return '#333333';
		}

		if ( 4 === strlen( $color ) ) {
			$color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
		}

		return strtolower( $color );
	}

	private function escape( string $value ): string {
		return htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}
}
