<?php

use App\Http\Middleware\ResolveAssistantLink;
use App\Mcp\ParsonageServer;
use Laravel\Mcp\Facades\Mcp;

// Claude (a custom connector) reaches the family through a private link that a
// parent makes in the app. The secret in the path picks the family.
Mcp::web('/mcp/{token}', ParsonageServer::class)
    ->where('token', '[A-Za-z0-9]{40,64}')
    ->middleware([ResolveAssistantLink::class.':claude', 'throttle:120,1']);
