<?php

namespace App\Services\PaymentGateway;

use RuntimeException;

/** Kegagalan komunikasi / penolakan dari Duitku (pesan aman ditampilkan ke user). */
class DuitkuException extends RuntimeException {}
