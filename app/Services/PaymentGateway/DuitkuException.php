<?php

namespace App\Services\PaymentGateway;

/** Kegagalan komunikasi / penolakan dari Duitku (pesan aman ditampilkan ke user). */
class DuitkuException extends GatewayException {}
