<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreClientErrorRequest;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Response;

/**
 * Passes the errors browsers hit while drawing a page on to the error tracker.
 */
class ClientErrorController extends Controller
{
    /**
     * The same error of the same page is reported once in ten minutes: every reader of a
     * broken build sends it.
     */
    public function store(StoreClientErrorRequest $request, Cache $cache): Response
    {
        $failure = $request->failure();

        if ($cache->add("client-error:{$failure->fingerprint()}", true, now()->addMinutes(10))) {
            report($failure);
        }

        return response()->noContent();
    }
}
