#!/usr/bin/env php
<?php
/**
 * Compara os dois motores de PDF para o MESMO HTML (docs/pdf.md, seção 7).
 * Ferramenta de desenvolvimento: usa as dependências de dev da biblioteca.
 *
 *   php bin/comparar-motores-pdf.php corpo.html [cabecalho.html] [rodape.html]
 *
 * V3R_GOTENBERG_URL escolhe o serviço (padrão http://127.0.0.1:3745). Imagens
 * relativas são lidas da pasta do corpo.html. Sai 0 quando os dois equivalem.
 *
 * @package V3R\Core
 */

declare(strict_types=1);

require dirname( __DIR__ ) . '/vendor/autoload.php';

use V3R\Core\Pdf\GotenbergConfig;
use V3R\Core\Pdf\GotenbergEngine;
use V3R\Core\Pdf\MpdfEngine;
use V3R\Core\Pdf\PdfDocument;
use V3R\Core\Tests\Pdf\Support\CurlTransport;
use V3R\Core\Tests\Pdf\Support\EngineComparison;

if ( ! isset( $argv[1] ) || ! is_file( $argv[1] ) ) {
	fwrite( STDERR, "uso: php bin/comparar-motores-pdf.php corpo.html [cabecalho.html] [rodape.html]\n" );
	exit( 2 );
}

$document = ( new PdfDocument( (string) file_get_contents( $argv[1] ) ) )
	->withAssets( array( dirname( (string) realpath( $argv[1] ) ) ) )
	->withHeader( isset( $argv[2] ) ? (string) file_get_contents( $argv[2] ) : '' )
	->withFooter( isset( $argv[3] ) ? (string) file_get_contents( $argv[3] ) : '' );
$env      = getenv( 'V3R_GOTENBERG_URL' );
$url      = false === $env || '' === $env ? 'http://127.0.0.1:3745' : $env;

$cache = sys_get_temp_dir() . '/v3r-pdf-comparar-' . bin2hex( random_bytes( 6 ) );
register_shutdown_function(
	static function () use ( $cache ): void {
		if ( ! is_dir( $cache ) ) {
			return;
		}

		$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $cache, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );

		foreach ( $entries as $entry ) {
			$entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
		}

		rmdir( $cache );
	}
);

$local  = ( new MpdfEngine( 'Mpdf\\Mpdf', $cache ) )->render( $document );
$remote = ( new GotenbergEngine( new GotenbergConfig( $url ), array( CurlTransport::class, 'post' ) ) )->render( $document );

$differences = EngineComparison::differences( $local, $remote );

echo array() === $differences ? "Motores equivalentes.\n" : "Diferenças:\n- " . implode( "\n- ", array_slice( $differences, 0, 30 ) ) . "\n";
exit( array() === $differences ? 0 : 1 );
