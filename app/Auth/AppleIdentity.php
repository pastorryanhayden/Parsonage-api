<?php

namespace App\Auth;

/** The parts of a verified Sign in with Apple identity token we use. */
final readonly class AppleIdentity
{
    public function __construct(
        public string $sub,
        public ?string $email = null,
    ) {}
}
