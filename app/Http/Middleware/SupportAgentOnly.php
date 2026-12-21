<?php

namespace App\Http\Middleware;

use App\SupportAgent;
use Closure;

class SupportAgentOnly
{
    public function handle($request, Closure $next)
    {
        abort_unless(SupportAgent::allows($request->user()), 403, 'Unauthorized action.');

        return $next($request);
    }
}
