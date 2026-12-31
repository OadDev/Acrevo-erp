<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * File uploads are sent in the background (resources/js/transfer-progress.js)
 * so a live progress bar can be shown. A background request can't follow
 * the usual "redirect after saving" without using up the flash message
 * (success notice / validation errors) on a page nobody sees, so for those
 * requests the redirect is handed back as {"redirect": url} and the
 * browser goes there itself - the flash message then shows as normal.
 * Validation errors are also returned as {"error": message} so the panel
 * shows the upload as Failed rather than Completed.
 */
class UploadProgressRedirect
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->headers->get('X-Upload-Progress') === '1' && $response instanceof RedirectResponse) {
            // A redirect carrying validation errors means nothing was saved:
            // hand the first message back so the progress panel can say so.
            $errors = $request->hasSession() ? $request->session()->get('errors') : null;
            $error = $errors instanceof \Illuminate\Support\ViewErrorBag ? $errors->getBag('default')->first() : null;

            return new JsonResponse(['redirect' => $response->getTargetUrl(), 'error' => $error ?: null]);
        }

        return $response;
    }
}
