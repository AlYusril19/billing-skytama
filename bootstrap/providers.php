<?php

use App\Providers\AppServiceProvider;
use Landing\LandingServiceProvider;

return [
    AppServiceProvider::class,
    // Phase 13: landing page SKYTAMA (modul terpisah di folder landing/).
    LandingServiceProvider::class,
];
