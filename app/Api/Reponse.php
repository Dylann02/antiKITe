<?php

declare(strict_types=1);

namespace App\Api;

use flight\Engine;

final class Reponse
{
    /**
     * @param array<string,mixed> $body
     */
    public static function succes(Engine $app, array $body): void
    {
        $app->json($body, 200);
    }

    /**
     * @param array<string,mixed> $body
     */
    public static function cree(Engine $app, array $body, ?string $location = null): void
    {
        if ($location !== null) {
            $app->response()->header('Location', $location);
        }

        $app->json($body, 201);
    }

    public static function sansContenu(Engine $app): void
    {
        $app->response()->status(204);
    }

    public static function requeteInvalide(Engine $app, string $message): void
    {
        self::erreur($app, 400, $message);
    }

    public static function nonAuthentifie(Engine $app): void
    {
        self::erreur($app, 401, 'Authentification requise.');
    }

    public static function accesInterdit(Engine $app): void
    {
        self::erreur($app, 403, 'Accès interdit.');
    }

    public static function introuvable(Engine $app, string $message = 'Ressource introuvable.'): void
    {
        self::erreur($app, 404, $message);
    }

    public static function methodeNonAutorisee(Engine $app, string $allow = 'GET'): void
    {
        $app->response()->header('Allow', $allow);
        self::erreur($app, 405, 'Méthode HTTP non autorisée.');
    }

    public static function donneesInvalides(Engine $app, string $message): void
    {
        self::erreur($app, 422, $message);
    }

    public static function erreurInterne(Engine $app): void
    {
        self::erreur($app, 500, 'Une erreur interne est survenue.');
    }

    private static function erreur(Engine $app, int $status, string $message): void
    {
        $app->json(['erreur' => $message], $status);
    }
}
