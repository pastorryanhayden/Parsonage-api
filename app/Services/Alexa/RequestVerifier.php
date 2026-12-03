<?php

namespace App\Services\Alexa;

use Illuminate\Http\Request;

/** Proves a request really came from Alexa, or throws AlexaRequestRejected. */
interface RequestVerifier
{
    public function verify(Request $request): void;
}
