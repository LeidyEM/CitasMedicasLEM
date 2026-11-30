<?php
namespace App\controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Container\ContainerInterface;
use App\Services\DataService;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use App\Validators\AdministradorValidator;

class Administrador {

    public function __construct(private ContainerInterface $container) {}

    public function read(Request $request, Response $response, array $args): Response {
        try {
            $dataService = $this->container->get(DataService::class);
            $path = isset($args['id']) ? 'administradores/' .rawurlencode($args['id']) : 'administradores';

            $upstream = $dataService->get($path);
            return $this->proxy($response, $upstream);
        } catch (ConnectException){
            return $this->json($response, ['error' => 'El servicio de datos no está disponible'], 502);
        }
        catch (RequestException){
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos'],502);
        }
    }

    public function filter(Request $request, Response $response, array $args): Response {
        try {
            $dataService = $this->container->get(DataService::class);
            $path = 'administradores/filter/' . rawurlencode($args['offset']) . '/' . rawurlencode($args['limit']);

            $upstream = $dataService->get($path, $request->getQueryParams());
            return $this->proxy($response, $upstream);
        } catch (ConnectException){
            return $this->json($response, ['error' => 'El servicio de datos no está disponible'], 502);
        }
        catch (RequestException){
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos'], 502);
        }   
    }

    public function create(Request $request, Response $response, array $args): Response {
        try {
            $request->getBody()->rewind();
            $body = (string) $request->getBody();

            $data = json_decode($body, true);
            if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
                return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido']], 422);
            }

            $errors = (new AdministradorValidator())->validate($data);
            if ($errors !== []) {
                return $this->json($response, ['errors' => $errors], 422);
            }
    
            $dataService = $this->container->get(DataService::class);
            $upstream = $dataService->post('administradores', json_encode($data, JSON_THROW_ON_ERROR));
            return $this->proxy($response, $upstream);

        } catch (ConnectException){
            return $this->json($response, ['error' => 'El servicio de datos no está disponible'], 502);
        }
        catch (RequestException){
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos'], 502);
        }
    }

    public function update(Request $request, Response $response, array $args): Response {
        try {
            $request->getBody()->rewind();
            $body = (string) $request->getBody();

            $data = json_decode($body, true);
            if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
                return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido']], 422);
            }

            $errors = (new AdministradorValidator())->validateUpdate($data);
            if ($errors !== []) {
                return $this->json($response, ['errors' => $errors], 422);
            }

            // Solo se envían a Data los campos que se pueden modificar
            $cambios = array_intersect_key($data, array_flip(['nombre_completo']));

            $dataService = $this->container->get(DataService::class);
            $upstream = $dataService->put('administradores/' . rawurlencode($args['id']), json_encode($cambios, JSON_THROW_ON_ERROR));
            return $this->proxy($response, $upstream);
    
        } catch (ConnectException){
            return $this->json($response, ['error' => 'El servicio de datos no está disponible'], 502);
        }
        catch (RequestException){
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos'], 502);
        }
    }

    public function delete(Request $request, Response $response, array $args): Response {
        try {
            $dataService = $this->container->get(DataService::class);

            // CA-3, un administrativo no puede eliminarse a sí mismo
            $upstream = $dataService->get('administradores/' . rawurlencode($args['id']));
            if ($upstream->getStatusCode() !== 200) {
                return $this->proxy($response, $upstream);
            }
            $administrador = json_decode((string) $upstream->getBody(), true)['data'] ?? [];
            $token = (array) $request->getAttribute('token', []);
            if ((int) ($administrador['usuario_id'] ?? 0) === (int) ($token['sub'] ?? 0)) {
                return $this->json($response, ['error' => 'Un administrativo no puede eliminarse a sí mismo'], 403);
            }

            $upstream = $dataService->delete('administradores/' . rawurlencode($args['id']));
            return $this->proxy($response, $upstream);

        } catch (ConnectException){
            return $this->json($response, ['error' => 'El servicio de datos no está disponible'], 502);
        }
        catch (RequestException){
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos'], 502);
        }
    }  

    private function proxy(Response $response, Response $upstream): Response {
        // Reenvía la respuesta de la capa de datos tal cual, aunque no sea JSON válido
        $response->getBody()->write((string) $upstream->getBody());
        return $response
            ->withHeader('Content-Type', $upstream->getHeaderLine('Content-Type') ?: 'application/json; charset=utf-8')
            ->withStatus($upstream->getStatusCode());
    }

    private function json(Response $response, array $payload, int $status): Response {
        $response->getBody()->write(json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ));

        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }

}
