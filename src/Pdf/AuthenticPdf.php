<?php
declare(strict_types=1);

namespace V3R\Core\Pdf;

use V3R\Core\Signing\AuthenticityRecord;

/** Documento entregue: arquivo, registro já selado e motor usado. */
final class AuthenticPdf {

	/** @var string */
	private $path;

	/** @var AuthenticityRecord */
	private $record;

	/** @var PdfResult */
	private $result;

	public function __construct( string $path, AuthenticityRecord $record, PdfResult $result ) {
		$this->path   = $path;
		$this->record = $record;
		$this->result = $result;
	}

	public function path(): string {
		return $this->path;
	}

	public function record(): AuthenticityRecord {
		return $this->record;
	}

	/** Os bytes daqui são os de ANTES da assinatura; o arquivo entregue é o de path(). */
	public function result(): PdfResult {
		return $this->result;
	}
}
