<?php
declare(strict_types=1);

namespace V3R\Core\HumanProof;

/**
 * O que a prova contra robô precisa do banco. Todo método LANÇA quando o
 * armazenamento falha: falha silenciosa aqui viraria prova aceita duas vezes.
 *
 * Não é o KeyValueStoreInterface de propósito: ler e depois gravar não é
 * atômico, e transient pode ser despejado do cache (V3RCore-Code#58).
 */
interface HumanProofStorageInterface {

	/**
	 * @return string|null Segredo guardado (texto opaco), ou null se não há.
	 */
	public function getSecret(): ?string;

	/**
	 * Cria o segredo sem sobrescrever (corrida: vale o primeiro) e devolve o
	 * que ficou.
	 */
	public function createSecret( string $secret ): string;

	/**
	 * Troca o segredo ilegível só se ele ainda for o visto.
	 */
	public function replaceSecret( string $expected, string $secret ): bool;

	/**
	 * Gasta o nonce, atomicamente.
	 *
	 * @param string $nonce     Nonce do desafio.
	 * @param int    $expiresAt Vencimento do desafio, em segundos desde 1970.
	 * @return bool False se o nonce já tinha sido usado.
	 */
	public function consumeNonce( string $nonce, int $expiresAt ): bool;
}
