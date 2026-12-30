<?php

namespace App\Http\Middleware;

use App\Services\MyMoney\MyMoneySync;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * After anything in the shop changes, brings MyMoney up to date. Runs once the page has been sent,
 * so saving a sale is never slower, and never fails, because of MyMoney.
 */
class SendToMyMoney
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($request->isMethodSafe() || $response->getStatusCode() >= 400) {
            return;
        }

        try {
            $connection = $request->user()?->currentDokan()?->myMoneyConnection()->first();
            if ($connection) {
                app(MyMoneySync::class)->run($connection);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
