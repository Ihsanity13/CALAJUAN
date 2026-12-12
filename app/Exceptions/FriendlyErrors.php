<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

// WHAT PEOPLE SEE WHEN SOMETHING FAILS in a way no page handles itself.
// Set up once in bootstrap/app.php. The website shows resources/views/errors, or goes
// back to the form with a message; the app gets JSON with a message fit to show.
// The real cause is still written to the log either way.
class FriendlyErrors
{
    // Never put back into a form, or kept in the session
    public const NEVER_FLASH = ['password', 'password_confirmation', 'current_password', '_token', '_method', 'photo', 'photos', 'permit_document'];

    public const DATABASE_DOWN = 'We can\'t reach our records right now. Try again in a minute.';

    public const ALREADY_SAVED = 'That was already saved, or something with the same name exists. Check the list before sending it again.';

    public const CHANGED_MEANWHILE = 'Something this needs was changed or deleted a moment ago. Reload the page and try again.';

    public static function register(Exceptions $exceptions): void
    {
        $exceptions->render(self::badFilter(...));
        $exceptions->render(self::duplicate(...));
        $exceptions->render(self::database(...));
        $exceptions->respond(self::wording(...));
    }

    // A page opened with filters that make no sense (/saved?list=nonsense). Laravel goes
    // "back", which can be this same address again and again; open it without them instead.
    public static function badFilter(ValidationException $e, Request $request): ?Response
    {
        if (! $request->isMethod('GET') || self::wantsJson($request)) {
            return null;
        }

        return $request->getQueryString()
            ? redirect()->to($request->url())->with('error', 'That link had a filter we don\'t know, so here\'s everything.')
            : self::page($request, 404);
    }

    // Two of the same arrived at once (a double tap), so the check before saving missed it
    // and the database's unique index stopped the second one.
    public static function duplicate(UniqueConstraintViolationException $e, Request $request): Response
    {
        return self::wantsJson($request)
            ? response()->json(['message' => self::ALREADY_SAVED], 409)
            : back()->withInput($request->except(self::NEVER_FLASH))->with('error', self::ALREADY_SAVED);
    }

    public static function database(QueryException $e, Request $request): ?Response
    {
        $state = (string) $e->getCode();

        return match (true) {
            // Can't connect, connection dropped, shutting down or too many connections
            $state === '7' || preg_match('/^(08|53|57P)/', $state) === 1 => self::page($request, 503, self::DATABASE_DOWN),
            // Not a number, or one too big for the column: nothing can be there
            str_starts_with($state, '22') => self::page($request, $request->isMethod('GET') ? 404 : 422),
            // The row it points to was deleted meanwhile (or is still used by another)
            $state === '23503' => self::page($request, 409, self::CHANGED_MEANWHILE),
            default => null,   // a real bug: the 500 page
        };
    }

    // The app shows "message" as it is, so Laravel's technical ones are put in plain words
    public static function wording(Response $response, \Throwable $e, Request $request): Response
    {
        if (! $response instanceof JsonResponse || ! self::wantsJson($request)) {
            return $response;
        }

        $data = $response->getData(true);
        $said = is_array($data) ? (string) ($data['message'] ?? '') : '';
        $status = $response->getStatusCode();

        $better = match (true) {
            $status === 404 && ($said === '' || $said === 'Not Found' || preg_match('/^(No query results|The route )/', $said) === 1) => 'This isn\'t available any more.',
            $status === 413 => 'Those files are too big to send together. Send fewer or smaller ones.',
            $status === 429 => 'Too many tries. Wait a minute, then try again.',
            // With APP_DEBUG=true the real message stays, for us
            $status >= 500 && in_array($said, ['', 'Server Error', 'Service Unavailable'], true) => 'Something went wrong on our side. Try again in a moment.',
            default => null,
        };

        return $better === null ? $response : $response->setData(['message' => $better] + (is_array($data) ? $data : []));
    }

    private static function wantsJson(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    // The error page (or JSON) for a status, with our own explanation
    private static function page(Request $request, int $status, string $message = ''): Response
    {
        return app(ExceptionHandler::class)->render($request, new HttpException($status, $message));
    }
}
