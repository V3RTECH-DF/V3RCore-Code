<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Notification\Support;

/** Só a propriedade do PHPMailer que o transporte toca. */
final class FakePhpMailer {

	public string $AltBody = '';
}
