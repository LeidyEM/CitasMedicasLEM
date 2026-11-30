<?php

declare(strict_types=1);

namespace App\controllers;

use App\Services\DataService;
use App\Validators\PasswordValidator;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class Usuario
{
    public function __construct(private ContainerInterface $container)
    {
    }

    // CA-1, cualquier usuario autenticado cambia su propia contraseña
    // El usuario se toma del token
    public function updatePassword(Request $request, Response $response, array $args): Response
    {
        $data = json_decode($this->readBody($request), true);
        if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }

        $errors = (new PasswordValidator())->validate($data);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        $token = (array) $request->getAttribute('token', []);
        $userId = (string) ($token['sub'] ?? '');
    
        try {
            $upstream = $this->container->get(DataService::class)->patch(
                'usuarios/password/' . rawurlencode($userId),
                json_encode([
                    'password_actual' => $data['password_actual'],
                    'password_nueva' => $data['password_nueva'],
                ], JSON_THROW_ON_ERROR)
            );
            return $this->proxyResponse($response, $upstream);
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }

    // CA-5, el Admin resetea la contraseña de otro usuario con una contraseña temporal
    public function resetPassword(Request $request, Response $response, array $args): Response
    {
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return $this->json($response, ['errors' => ['id' => 'Debe ser un entero positivo.']], 422);
        }

        $data = json_decode($this->readBody($request), true);
        if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }

        $errors = (new PasswordValidator())->validateReset($data);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        // El reseteo es para otro usuario
        // La contraseña propia se cambia desde el /changePassw
        $token = (array) $request->getAttribute('token', []);
        if ($id === (int) ($token['sub'] ?? 0)) {
            return $this->json($response, ['error' => 'Para cambiar su propia contraseña use la opción Cambiar contraseña.'], 403);
        }


        try {
            $upstream = $this->container->get(DataService::class)->patch(
                'usuarios/reset-password/' . $id,
                json_encode(['password_nueva' => $data['password_nueva']], JSON_THROW_ON_ERROR)
            );
            return $this->proxyResponse($response, $upstream);
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }

    private function readBody(Request $request): string
    {
        $request->getBody()->rewind();
        return (string) $request->getBody();
    }

    private function proxyResponse(Response $response, Response $upstream): Response
    {
        $response->getBody()->write((string) $upstream->getBody());
        return $response
            ->withHeader('Content-Type', $upstream->getHeaderLine('Content-Type') ?: 'application/json; charset=utf-8')
            ->withStatus($upstream->getStatusCode());
    }

    private function json(Response $response, array $payload, int $status): Response
    {
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }
}

