<?php

namespace App\Auth;

interface AppleTokenVerifier
{
    /**
     * Verify a Sign in with Apple identity token from the app.
     *
     * @throws InvalidAppleToken
     */
    public function verify(string $identityToken): AppleIdentity;
}
