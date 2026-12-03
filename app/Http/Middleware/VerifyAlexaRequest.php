<?php

namespace App\Http\Middleware;

use App\Services\Alexa\AlexaRequestRejected;
use App\Services\Alexa\RequestVerifier;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** Turns away anything at /api/alexa/{token} that Amazon didn't sign. */
class VerifyAlexaRequest
{
    public function __construct(private RequestVerifier $verifier) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->verifier->verify($request);
        } catch (AlexaRequestRejected $e) {
            Log::info('Alexa request turned away: '.$e->getMessage());

            return response()->json(['message' => 'This request is not from Alexa.'], 400);
        }

        return $next($request);
    }
}
