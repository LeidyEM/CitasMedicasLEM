<?php

declare(strict_types=1);

namespace App\controllers;

use App\Models\User;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Container\ContainerInterface;

final class Usuario
{
    public function __construct(private ContainerInterface $container) {}

    // CA-3, verifica la contraseña actual con password_verify y guarda la nueva con password_hash
    public function updatePassword(Request $request, Response $response, array $args): Response {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $currentPassword = (string) ($data['password_actual'] ?? '');
        $newPassword = (string) ($data['password_nueva'] ?? '');

        $this->container->get('eloquent');
        $user = User::find($args['id'] ?? null);
        if ($user === null) {
            return $this->json($response, ['error' => 'Usuario no encontrado.'], 404);
        }

        if (!password_verify($currentPassword, (string) $user->password)) {
            return $this->json($response, ['error' => 'La contraseña actual es incorrecta.'], 422);
        }

        $user->password = password_hash($newPassword, PASSWORD_DEFAULT);
        $user->save();

        // Nunca se devuelve la contraseña ni su hash
        return $this->json($response, ['message' => 'Contraseña actualizada exitosamente.'], 200);
    }

    // CA-5, el Admin asigna una contraseña temporal a otro usuario
    public function resetPassword(Request $request, Response $response, array $args): Response {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $newPassword = (string) ($data['password_nueva'] ?? '');

        $this->container->get('eloquent');
        $user = User::find($args['id'] ?? null);
        if ($user === null) {
            return $this->json($response, ['error' => 'Usuario no encontrado.'], 404);
        }

        $user->password = password_hash($newPassword, PASSWORD_DEFAULT);
        $user->save();

        return $this->json($response, ['message' => 'Contraseña restablecida exitosamente.'], 200);
    }

    private function json(Response $response, array $payload, int $status): Response {
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus($status);
    }
}


