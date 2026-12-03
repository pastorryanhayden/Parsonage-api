<?php

namespace App\Services\Calendar\Sync;

interface HostResolver
{
    /** @return list<string> Every IPv4 and IPv6 address the host name points to. */
    public function resolve(string $host): array;
}
