<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penjaga endpoint /api/powerbi/*. Kunci dibaca dari POWERBI_API_KEY
 * (config services.powerbi.api_key). Klien boleh kirim lewat header
 * "X-API-KEY: <kunci>" atau "Authorization: Bearer <kunci>".
 *
 * Kalau POWERBI_API_KEY kosong di server, SEMUA request ditolak (503),
 * supaya API gak pernah kebuka tanpa kunci.
 */
class PowerBiApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.powerbi.api_key', '');

        if ($expected === '') {
            return response()->json(['message' => 'API Power BI belum diaktifkan di server.'], 503);
        }

        $given = (string) ($request->header('X-API-KEY') ?: $request->bearerToken() ?: '');

        if ($given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['message' => 'API key tidak valid.'], 401);
        }

        return $next($request);
    }
}
