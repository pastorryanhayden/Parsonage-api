<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Household;
use App\Models\Membership;
use App\Support\CurrentHousehold;

abstract class ApiController extends Controller
{
    protected function member(): Membership
    {
        return app(CurrentHousehold::class)->membership();
    }

    protected function household(): Household
    {
        return app(CurrentHousehold::class)->household();
    }

    /** Owners and adults only: members, invites, stores and sections. */
    protected function requireManager(): void
    {
        abort_unless($this->member()->canManage(), 403, 'Only a parent can change that.');
    }
}
