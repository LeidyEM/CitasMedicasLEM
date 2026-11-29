<?php

declare(strict_types=1);

namespace App\Middleware;


use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response as SlimResponse;

final class RoleMiddleware implements MiddlewareInterface
{
    // Lo roles permitidos son: 1=Admin, 2=Medico, 3=Paciente
    public function __construct(private array $roles) {}
    
    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        // JwtAuthentication deja los datos del token en el atributo 'token'
        $token = (array) $request->getAttribute('token', []);
        $rolId = (int) ($token['rol_id'] ?? 0); 

        if (!in_array($rolId, $this->roles, true)) {
            $response = new SlimResponse(403);
            $response->getBody()->write(json_encode([
                'error' => 'No tiene permisos para realizar esta operación.',
            ], JSON_UNESCAPED_UNICODE));
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
        } 
        
        return $handler->handle($request);
    }
}
