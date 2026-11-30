<?php

declare(strict_types=1);

namespace App\controllers;

use App\Services\DataService;
use App\Validators\CitasValidator;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class Citas
{
    public function __construct(private ContainerInterface $container)
    {
    }

    public function readPaciente(Request $request, Response $response, array $args): Response
    {
        $sinPermiso = $this->verificarDueno($request, $response, $args['id'] ?? null, 3, 'pacientes/');
        if ($sinPermiso !== null) {
            return $sinPermiso;
        }
        return $this->readById($response, $args['id'] ?? null, 'paciente_id', 'citas/paciente/');
    }

    public function readMedico(Request $request, Response $response, array $args): Response
    {
        $sinPermiso = $this->verificarDueno($request, $response, $args['id'] ?? null, 2, 'medicos/');
        if ($sinPermiso !== null) {
            return $sinPermiso;
        }
        return $this->readById($response, $args['id'] ?? null, 'medico_id', 'citas/medico/');
    }

    public function filter(Request $request, Response $response, array $args): Response
    {
        try {
            $path = 'citas/filter/' . rawurlencode((string) $args['offset']) . '/' . rawurlencode((string) $args['limit']);
            $upstream = $this->container->get(DataService::class)->get($path, $request->getQueryParams());
            return $this->proxyResponse($response, $upstream);
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }

    public function readMisCitas(Request $request, Response $response, array $args): Response
    {
        // El usuario se toma del token (sub), no de la URL, para que nadie pida citas ajenas
        $token = (array) $request->getAttribute('token', []);
        $userId = (string) ($token['sub'] ?? '');

        try {
            $upstream = $this->container->get(DataService::class)->get('citas/mis-citas/' . rawurlencode($userId));
            return $this->proxyResponse($response, $upstream);
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }

    public function create(Request $request, Response $response, array $args): Response
    {
        $body = $this->readBody($request);
        $data = json_decode($body, true);
        if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }

        $errors = (new CitasValidator())->validateCreate($data);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }
        $body = json_encode($this->normalize($data), JSON_THROW_ON_ERROR);

        try {
            $upstream = $this->container->get(DataService::class)->post('citas', $body);
            return $this->proxyResponse($response, $upstream);
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $validator = new CitasValidator();
        $id = $args['id'] ?? null;
        $idErrors = $validator->validateId($id);
        if ($idErrors !== []) {
            return $this->json($response, ['errors' => $idErrors], 422);
        }

        $body = $this->readBody($request);
        $data = json_decode($body, true);
        if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }

        $errors = $validator->validateUpdate($data);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }
        $body = json_encode($this->normalize($data), JSON_THROW_ON_ERROR);

        try {
            $dataService = $this->container->get(DataService::class);

            // RN-04, solo las citas Programada se pueden modificar
            $upstream = $dataService->get('citas/' . rawurlencode((string) $id));
            if ($upstream->getStatusCode() !== 200) {
                return $this->proxyResponse($response, $upstream);
            }
            $cita = json_decode((string) $upstream->getBody(), true)['data'] ?? [];
            if (($cita['estado'] ?? '') !== 'Programada') {
                return $this->json($response, ['error' => 'Solo se pueden modificar citas en estado Programada.'], 409);
            }

            $upstream = $dataService->put('citas/' . rawurlencode((string) $id), $body);
            return $this->proxyResponse($response, $upstream);
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }

    public function cancel(Request $request, Response $response, array $args): Response
    {
        $id = $args['id'] ?? null;
        $idErrors = (new CitasValidator())->validateId($id);
        if ($idErrors !== []) {
            return $this->json($response, ['errors' => $idErrors], 422);
        }

        $token = (array) $request->getAttribute('token', []);
        $userId = (int) ($token['sub'] ?? 0);
        $rolId = (int) ($token['rol_id'] ?? 0);   

        try {
            $dataService = $this->container->get(DataService::class);

            // Se consulta la cita para verificar el dueño y la fecha
            $upstream = $dataService->get('citas/' . rawurlencode((string) $id));
            if ($upstream->getStatusCode() !== 200) {
                return $this->proxyResponse($response, $upstream);
            }
            $cita = json_decode((string) $upstream->getBody(), true)['data'] ?? [];

            // RN-04, solo las citas Programada se pueden cancelar
            if (($cita['estado'] ?? '') !== 'Programada') {
                return $this->json($response, ['error' => 'Solo se pueden cancelar citas en estado Programada.'], 409);
            }

            if ($rolId === 3) {
                // CA-4, un paciente solo puede cancelar sus propias citas
                if ((int) ($cita['paciente_usuario_id'] ?? 0) !== $userId) {
                    return $this->json($response, ['error' => 'No puede cancelar una cita de otro paciente.'], 403);
                }  

                // CA-2, el paciente cancela con la anticipación mínima configurada en el .env
                $horasMinimas = $this->container->get('config')->horas_min_cancelacion;
                $horasRestantes = (strtotime((string) ($cita['fecha_hora'] ?? '')) - time()) / 3600;
                if ($horasRestantes < $horasMinimas) {
                    return $this->json($response, [
                        'error' => "Solo puede cancelar una cita con al menos {$horasMinimas} horas de anticipación.",
                    ], 403);
                }
            }

            // CA-3, el Admin cancela sin restricción de anticipación
            // RN-04, se valida en Data
            $upstream = $dataService->patch('citas/cancel/' . rawurlencode((string) $id));
            return $this->proxyResponse($response, $upstream);
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }

    public function updateEstado(Request $request, Response $response, array $args): Response
    {
        $validator = new CitasValidator();
        $id = $args['id'] ?? null;
        $idErrors = $validator->validateId($id);
        if ($idErrors !== []) {
            return $this->json($response, ['errors' => $idErrors], 422);
        }        

        $body = $this->readBody($request);
        $data = json_decode($body, true);
        if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
            return $this->json($response, ['errors' => ['body' => 'Debe enviar un objeto JSON válido.']], 422);
        }  
        
        $errors = $validator->validateEstado($data);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }
        
        $token = (array) $request->getAttribute('token', []);
        $userId = (int) ($token['sub'] ?? 0);
        $rolId = (int) ($token['rol_id'] ?? 0);
        
        try {
            $dataService = $this->container->get(DataService::class);

            // Se consulta la cita para poder verificar el dueño, el estado y la fecha
            $upstream = $dataService->get('citas/' . rawurlencode((string) $id));
            if ($upstream->getStatusCode() !== 200) {
                return $this->proxyResponse($response, $upstream);
            }
            $cita = json_decode((string) $upstream->getBody(), true)['data'] ?? [];
        
            if ($rolId === 2) {
                // Un médico solo puede cambiar el estado de sus propias citas
                if ((int) ($cita['medico_usuario_id'] ?? 0) !== $userId) {
                    return $this->json($response, ['error' => 'No puede cambiar el estado de una cita de otro médico.'], 403);
                }
                // El médico solo puede marcar la cita como atendida (Completada)
                if ($data['estado'] !== 'Completada') {
                    return $this->json($response, ['error' => 'El médico solo puede marcar la cita como Completada.'], 403);
                }
            }
            
            // RN-04, una cita Cancelada o Completada no cambia de estado
            if (($cita['estado'] ?? '') !== 'Programada') {
                return $this->json($response, ['error' => 'Solo se puede cambiar el estado de citas en estado Programada.'], 409);
            }
            
            // RN-05, una cita no se puede marcar como atendida antes de su fecha y hora
            if ($data['estado'] === 'Completada' && strtotime((string) ($cita['fecha_hora'] ?? '')) > time()) {
                return $this->json($response, ['error' => 'No se puede marcar como atendida una cita antes de su fecha y hora.'], 409);
            }

            $upstream = $dataService->patch(
                'citas/estado/' . rawurlencode((string) $id),
                json_encode(['estado' => $data['estado']], JSON_THROW_ON_ERROR)
            );
            return $this->proxyResponse($response, $upstream);
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }  
    
    public function delete(Request $request, Response $response, array $args): Response
    {
        $id = $args['id'] ?? null;
        $idErrors = (new CitasValidator())->validateId($id);
        if ($idErrors !== []) {
            return $this->json($response, ['errors' => $idErrors], 422);
        }
        
        try {
            $dataService = $this->container->get(DataService::class);

            // Se consulta la cita para verificar su estado
            $upstream = $dataService->get('citas/' . rawurlencode((string) $id));
            if ($upstream->getStatusCode() !== 200) {
                return $this->proxyResponse($response, $upstream);
            }
            $cita = json_decode((string) $upstream->getBody(), true)['data'] ?? [];

            // RN-07, solo se eliminan citas Cancelada
            // Las citas Completada forman parte del historial
            if (($cita['estado'] ?? '') !== 'Cancelada') {
                return $this->json($response, ['error' => 'Solo se pueden eliminar citas en estado Cancelada.'], 409);
            }
            
            $upstream = $dataService->delete('citas/' . rawurlencode((string) $id));
            return $this->proxyResponse($response, $upstream);
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }            

    private function readById(Response $response, mixed $id, string $field, string $path): Response
    {
        $errors = (new CitasValidator())->validateId($id, $field);
        if ($errors !== []) {
            return $this->json($response, ['errors' => $errors], 422);
        }

        try {
            $upstream = $this->container->get(DataService::class)->get($path . rawurlencode((string) $id));
            return $this->proxyResponse($response, $upstream);
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
    }

    // Un Médico o Paciente solo consulta sus propias citas, aunque cambie el id en la URL
    // El Admin puede consultar cualquiera
    private function verificarDueno(Request $request, Response $response, mixed $id, int $rolDueno, string $path): ?Response
    {
        $token = (array) $request->getAttribute('token', []);
        if ((int) ($token['rol_id'] ?? 0) !== $rolDueno || (new CitasValidator())->validateId($id) !== []) {
            return null;
        }

        try {
            $upstream = $this->container->get(DataService::class)->get($path . rawurlencode((string) $id));
            $registro = json_decode((string) $upstream->getBody(), true)['data'] ?? null;
        } catch (ConnectException) {
            return $this->json($response, ['error' => 'El servicio de datos no está disponible.'], 502);
        } catch (RequestException) {
            return $this->json($response, ['error' => 'No se pudo consultar el servicio de datos.'], 502);
        }
        
        if (!is_array($registro) || (int) ($registro['usuario_id'] ?? 0) !== (int) ($token['sub'] ?? 0)) {
            return $this->json($response, ['error' => 'No tiene permisos para consultar citas de otro usuario.'], 403);
        }
        return null;
    }       

    private function readBody(Request $request): string
    {
        $request->getBody()->rewind();
        return (string) $request->getBody();
    }

    private function normalize(array $data): array
    {
        foreach (['paciente_id', 'medico_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = (int) $data[$field];
            }
        }

        if (array_key_exists('fecha_hora', $data)) {
            $data['fecha_hora'] = trim($data['fecha_hora']);
        }
        if (isset($data['motivo'])) {
            $data['motivo'] = trim($data['motivo']);
            if ($data['motivo'] === '') {
                $data['motivo'] = null;
            }
        }

        return $data;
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