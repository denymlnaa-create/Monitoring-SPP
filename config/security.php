<?php

return [

    /*
    | Header keamanan (lihat App\Http\Middleware\SecurityHeaders).
    | SECURITY_CSP=false hanya untuk darurat bila ada tampilan yang terblokir CSP.
    */

    'csp' => (bool) env('SECURITY_CSP', true),

    'hsts' => (bool) env('SECURITY_HSTS', true),

];
