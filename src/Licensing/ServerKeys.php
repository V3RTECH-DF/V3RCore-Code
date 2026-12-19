<?php
declare(strict_types=1);

namespace V3R\Core\Licensing;

/**
 * Chaves públicas de PRODUÇÃO do servidor de licenças da V3RTECH (ed25519,
 * base64), num lugar só (V3RCore-Code#65).
 *
 * Por que aqui, e não em cada plugin: chave pública não é segredo (ADR-010),
 * e cada plugin copiando a sua deixou três deles embutindo a principal perdida
 * em 21/10/2026, funcionando só pela linha do wp-config. Com a lista aqui, a
 * próxima versão de cada plugin que aponte para `PRODUCTION` já carrega a
 * reserva — a troca no servidor (V3RLicense#71) só acontece depois disso.
 *
 * Uso na resolução de configuração do plugin (ver integracao-em-plugin.md §8.1):
 *
 *     SignatureVerifier::mergeKeys( ServerKeys::PRODUCTION, $chaveDoWpConfig )
 *
 * Servidor de desenvolvimento ou homologação entra pela chave do wp-config,
 * que se SOMA à lista; nunca substitui.
 */
final class ServerKeys {

	/** Principal: é com ela que o servidor assina hoje. */
	public const PRINCIPAL = 'D8TBa8OXz5UzSnCXIndXZ5fKICLBxnJp+0MKaWvbN88=';

	/** `kid` da principal (16 hex do SHA-256 da chave crua). */
	public const PRINCIPAL_KID = '77cc7a4ead7c92d5';

	/** Reserva, gerada em 19/12/2026; a privada fica só no cofre (V3RLicense#71). */
	public const RESERVA = 'TrSpQFVZOYqE+dZ5R3ne8RLQtJhlXLV+pJMJeJcIQII=';

	/** `kid` da reserva. */
	public const RESERVA_KID = '7cd5a7f7f5ae5306';

	/** Lista confiável de produção, principal primeiro. */
	public const PRODUCTION = array( self::PRINCIPAL, self::RESERVA );

	private function __construct() {
	}
}
