<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // Clickjacking koruması (Aynı origin içi PDF/UYAP önizleme iframe'lerine izin verir)
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN', false);

        // MIME sniffing koruması
        $response->headers->set('X-Content-Type-Options', 'nosniff', false);

        // Referrer sızıntısını azalt (SSO token / dış paylaşım linklerinin 3. taraf sitelere gitmesini engeller)
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);

        // Gereksiz tarayıcı donanım izinlerini kısıtla
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()', false);

        // Canlı HTTPS bağlantılarında HSTS zorunlu tut
        if (!app()->isLocal() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains', false);
        }

        return $response;
    }
}
