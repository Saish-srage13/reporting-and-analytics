<?php

namespace App\Http\Middleware;

use App\Models\PassportClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveCompanyFromClient
{
    /**
     * Runs after CheckClientCredentials has validated the token.
     * Resolves the Company associated with the OAuth client.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $clientId = $request->attributes->get('oauth_client_id');

        if (!$clientId) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $client = PassportClient::find($clientId);

        if (!$client) {
            return response()->json(['error' => 'Invalid client'], 401);
        }

        $company = $client->company;

        if (!$company || !$company->isActive()) {
            return response()->json(['error' => 'Company not found or inactive'], 403);
        }

        $request->attributes->set('company', $company);

        return $next($request);
    }
}
