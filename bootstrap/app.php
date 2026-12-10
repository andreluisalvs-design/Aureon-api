<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn (AuthenticationException $e, Request $request) => response()->json(
            ['message' => __('Unauthenticated.')], 401,
        ));

        $exceptions->render(fn (AccessDeniedHttpException $e, Request $request) => response()->json(
            ['message' => __('This action is unauthorized.')], 403,
        ));

        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => __('Not Found')], 404)
            : null);

        // Restrições do banco (corridas que escapam da validação) viram 422 legível.
        $exceptions->render(function (QueryException $e, Request $request) {
            $mensagem = match ($e->getCode()) {
                '23505' => 'Já existe um registro com estes dados.',
                '23503' => 'O registro está vinculado a outros dados e não pode ser alterado.',
                '23514' => 'Os dados informados violam uma regra do sistema.',
                default => null,
            };

            return $mensagem ? response()->json(['message' => $mensagem], 422) : null;
        });
    })->create();
