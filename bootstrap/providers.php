<?php

use App\Providers\AppServiceProvider;
use App\Providers\IntegrationServiceProvider;
use Landing\LandingServiceProvider;

return [
    // Paling awal: config koneksi dari web (menimpa .env) sebelum provider lain.
    IntegrationServiceProvider::class,
    AppServiceProvider::class,
    // Phase 13: landing page SKYTAMA (modul terpisah di folder landing/).
    LandingServiceProvider::class,
];
