<?php

namespace App\Services\Network\RouterOs;

use RuntimeException;

/** Perintah ditolak router (respons !trap). Tidak di-retry. */
class RouterOsException extends RuntimeException {}
