<?php

declare(strict_types=1);

namespace AshAllenDesign\ShortURL\Controllers;

use AshAllenDesign\ShortURL\Classes\Resolver;
use AshAllenDesign\ShortURL\Models\ShortURL;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ShortURLController
{
    /**
     * Redirect the user to the intended destination URL. If the default
     * route has been disabled in the config but the controller has
     * been reached using that route, return HTTP 404.
     */
    public function __invoke(Request $request, Resolver $resolver, string $shortURLKey): RedirectResponse
    {
        $shortURL = ShortURL::where('url_key', $shortURLKey)->firstOrFail();

        $resolver->handleVisit(request(), $shortURL);

        if ($shortURL->forward_query_params) {
            return redirect($this->forwardQueryParams($request, $shortURL), $shortURL->redirect_status_code);
        }

        return redirect($shortURL->destination_url, $shortURL->redirect_status_code);
    }

    /**
     * Append the request's query parameters to the destination URL's
     * query string, preserving any fragment at the end of the URL.
     */
    private function forwardQueryParams(Request $request, ShortURL $shortURL): string
    {
        $destinationUrl = $shortURL->destination_url;

        if (empty($request->query())) {
            return $destinationUrl;
        }

        // Query parameters must be added before the fragment, otherwise they
        // would become part of the fragment and never reach the destination.
        $destinationParts = explode(separator: '#', string: $destinationUrl, limit: 2);

        $destinationUrlWithoutFragment = $destinationParts[0];
        $fragment = $destinationParts[1] ?? null;

        // Locate the first query delimiter to determine whether to start a query,
        // fill an empty query, or append parameters to an existing query.
        $queryPosition = strpos($destinationUrlWithoutFragment, '?');

        $separator = match (true) {
            $queryPosition === false => '?',
            $queryPosition === strlen($destinationUrlWithoutFragment) - 1 => '',
            default => '&',
        };

        $redirectTo = $destinationUrlWithoutFragment.$separator.http_build_query($request->query());

        if ($fragment !== null) {
            $redirectTo .= '#'.$fragment;
        }

        return $redirectTo;
    }
}
