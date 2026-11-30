<?php

namespace App\Services\PaymentGateway;

use RuntimeException;

/** Kegagalan komunikasi / penolakan dari payment gateway (pesan aman ditampilkan ke user). */
class GatewayException extends RuntimeException {}
