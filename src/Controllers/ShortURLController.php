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
     * Add the query parameters from the request to the end of the
     * destination URL that the user is to be forwarded to.
     */
    private function forwardQueryParams(Request $request, ShortURL $shortURL): string
    {
        $destinationUrl = $shortURL->destination_url;

        if (empty($request->query())) {
            return $destinationUrl;
        }

        // Query parameters must be added before the fragment, otherwise they
        // would become part of the fragment and never reach the destination.
        $fragment = '';
        $fragmentPosition = strpos($destinationUrl, '#');

        if ($fragmentPosition !== false) {
            $fragment = substr($destinationUrl, $fragmentPosition);
            $destinationUrl = substr($destinationUrl, 0, $fragmentPosition);
        }

        $queryString = parse_url($destinationUrl, PHP_URL_QUERY);

        $separator = $queryString ? '&' : '?';

        return $destinationUrl.$separator.http_build_query($request->query()).$fragment;
    }
}
