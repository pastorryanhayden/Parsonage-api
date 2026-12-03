<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * For testing the API with curl before the app exists: makes (or finds)
 * a user by email and prints an API token. Needs shell access to the server.
 */
#[Signature('parsonage:token {email} {--name= : Name for a new user} {--device=cli}')]
#[Description('Issue an API token for a user (creating the user if needed)')]
class IssueToken extends Command
{
    public function handle(): int
    {
        $email = $this->argument('email');

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            ['name' => $this->option('name') ?: strtok($email, '@')],
        );

        // Someone with shell access to the server vouches for this address.
        if ($user->wasRecentlyCreated) {
            $user->markEmailAsVerified();
        }

        $this->line($user->createToken($this->option('device'))->plainTextToken);

        return self::SUCCESS;
    }
}
