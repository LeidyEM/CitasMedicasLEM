<?php

declare(strict_types=1);

namespace App\controllers;

use Illuminate\Database\QueryException;
use App\Models\CitasModel;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class Citas
{
    
    public function __construct(private ContainerInterface $container)   {  }

    public function create(Request $request, Response $response, array $args): Response
    {
        $eloquent = $this->container->get('eloquent');
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];

        $patientId = $data['paciente_id'] ?? null;
        $doctorId = $data['medico_id'] ?? null;
        $dateTime = trim((string) ($data['fecha_hora'] ?? ''));
        $reason = isset($data['motivo']) ? trim((string) $data['motivo']) : null;
        if ($reason !== null && $reason === '') {
            $reason = null;
        }

        try {
            $eloquent->connection()->statement(
                'CALL sp_crear_cita(?, ?, ?, ?, @resultado)',
                [$patientId, $doctorId, $dateTime, $reason]
            );
            $result = $eloquent->connection()->selectOne('SELECT @resultado AS resultado');
            $message = (string) ($result->resultado ?? '');
        } catch (QueryException $exception) {
            if ($this->esDuplicado($exception)) {
                return $this->json($response, ['error' => $this->mensajeDuplicado($exception)], 409);
            }
            return $this->json($response, [
                'error' => 'No fue posible agendar la cita. Verifique que el paciente y el médico existan.',
            ], 422);
        }

        if (str_starts_with($message, 'Error:')) {
            return $this->json($response, ['error' => $message], 409);
        }

        return $this->json($response, ['message' => $message], 201);
    }

    public function readPaciente(Request $request, Response $response, array $args): Response
    {
        $patientId = $args['id'] ?? $request->getQueryParams()['paciente_id'] ?? null;

        $eloquent = $this->container->get('eloquent');
        $citas = $eloquent->connection()->select(
            'CALL sp_obtener_citas_paciente(?)',
            [$patientId]
        );
        $status = sizeOf($citas) > 0 ? 200 : 404;
        return $this->json($response, ['data' => $citas], $status);
    }
    public function readMedico(Request $request, Response $response, array $args): Response
    {
        $doctorId = $args['id'] ?? $request->getQueryParams()['medico_id'] ?? null;

        $eloquent = $this->container->get('eloquent');
        $citas = $eloquent->connection()->select(
            'CALL sp_obtener_citas_medico(?)',
            [$doctorId]
        );
        $status = sizeOf($citas) > 0 ? 200 : 404;
        return $this->json($response, ['data' => $citas], $status);
    }

    public function read(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');
        $cita = CitasModel::query()
            ->select([
                'citas.id',
                'citas.paciente_id',
                'pacientes.usuario_id as paciente_usuario_id',
                'citas.medico_id',
                'medicos.usuario_id as medico_usuario_id',
                'citas.fecha_hora',
                'citas.estado',
                'citas.motivo',
            ])
            ->join('pacientes', 'citas.paciente_id', '=', 'pacientes.id')
            ->join('medicos', 'citas.medico_id', '=', 'medicos.id')
            ->find($args['id'] ?? null);

        if ($cita === null) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }

        return $this->json($response, ['data' => $cita->toArray()], 200);
    }

    public function readMisCitas(Request $request, Response $response, array $args): Response
    {
        $userId = $args['usuario_id'] ?? null;

        $eloquent = $this->container->get('eloquent');

        // Resolver el medico_id o paciente_id a partir del usuario_id del token
        $doctorId = $eloquent->table('medicos')->where('usuario_id', $userId)->value('id');
        if ($doctorId !== null) {
            $citas = $eloquent->connection()->select('CALL sp_obtener_citas_medico(?)', [$doctorId]);
            return $this->json($response, ['data' => $citas], 200);
        }

        $patientId = $eloquent->table('pacientes')->where('usuario_id', $userId)->value('id');
        if ($patientId !== null) {
            $citas = $eloquent->connection()->select('CALL sp_obtener_citas_paciente(?)', [$patientId]);
            return $this->json($response, ['data' => $citas], 200);
        }

        return $this->json($response, ['error' => 'El usuario no tiene un médico o paciente asociado.'], 404);
    }

    public function filter(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');

        $offset = filter_var($args['offset'] ?? 0, FILTER_VALIDATE_INT);
        $limit = filter_var($args['limit'] ?? 20, FILTER_VALIDATE_INT);

        if ($offset === false || $offset < 0 || $limit === false || $limit < 1 || $limit > 100) {
            return $this->json($response, [
                'error' => 'El offset debe ser mayor o igual a 0 y el límite debe estar entre 1 y 100.',
            ], 422);
        }

        $params = $request->getQueryParams();
        $status = trim((string) ($params['estado'] ?? ''));
        $doctorId = trim((string) ($params['medico_id'] ?? ''));
        $patientId = trim((string) ($params['paciente_id'] ?? ''));
        $dateFrom = trim((string) ($params['fecha_desde'] ?? ''));
        $dateTo = trim((string) ($params['fecha_hasta'] ?? ''));

        $query = CitasModel::query()
            ->select([
                'citas.id',
                'citas.paciente_id',
                'pacientes.nombre_completo as paciente_nombre',
                'citas.medico_id',
                'medicos.nombre_completo as medico_nombre',
                'especialidades.nombre as especialidad_nombre',
                'citas.fecha_hora',
                'citas.estado',
                'citas.motivo',
            ])
            ->join('pacientes', 'citas.paciente_id', '=', 'pacientes.id')
            ->join('medicos', 'citas.medico_id', '=', 'medicos.id')
            ->join('especialidades', 'medicos.especialidad_id', '=', 'especialidades.id');

        if ($status !== '') {
            $query->where('citas.estado', $status);
        }
        if ($doctorId !== '') {
            $query->where('citas.medico_id', $doctorId);
        }
        if ($patientId !== '') {
            $query->where('citas.paciente_id', $patientId);
        }
        if ($dateFrom !== '') {
            $query->whereDate('citas.fecha_hora', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $query->whereDate('citas.fecha_hora', '<=', $dateTo);
        }

        $total = (clone $query)->count('citas.id');

        $citas = $query
            ->orderBy('citas.fecha_hora', 'desc')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->toArray();

        return $this->json($response, [
            'data' => $citas,
            'pagination' => [
                'offset' => $offset,
                'limit' => $limit,
                'total' => $total,
            ],
        ], 200);
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $eloquent = $this->container->get('eloquent');
        $cita = CitasModel::find($args['id'] ?? null);
        if ($cita === null) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }

        // RN-04, solo las citas Programada se pueden modificar
        if ($cita->estado !== 'Programada') {
            return $this->json($response, ['error' => 'Solo se pueden modificar citas en estado Programada.'], 409);
        }

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $changes = array_intersect_key($data, array_flip(['paciente_id', 'medico_id', 'fecha_hora', 'motivo']));

        $updatedDoctorId = $changes['medico_id'] ?? $cita->medico_id;
        $updatedPatientId = $changes['paciente_id'] ?? $cita->paciente_id;
        $updatedDateTime = $changes['fecha_hora'] ?? $cita->fecha_hora;
        if (
            CitasModel::query()
                ->where('medico_id', $updatedDoctorId)
                ->where('fecha_hora', $updatedDateTime)
                ->where('estado', 'Programada')
                ->where('id', '<>', $cita->id)
                ->exists()
        ) {
            return $this->json($response, ['error' => 'El médico ya tiene una cita programada en ese horario.'], 409);
        }

        // RN-03, un paciente no puede tener dos citas programadas a la misma hora
        if (
            CitasModel::query()
                ->where('paciente_id', $updatedPatientId)
                ->where('fecha_hora', $updatedDateTime)
                ->where('estado', 'Programada')
                ->where('id', '<>', $cita->id)
                ->exists()
        ) {
            return $this->json($response, ['error' => 'El paciente ya tiene una cita programada en ese horario.'], 409);
        }

        try {
            $cita->fill($changes);
            $cita->save();
        } catch (QueryException $exception) {
            if ($this->esDuplicado($exception)) {
                return $this->json($response, ['error' => $this->mensajeDuplicado($exception)], 409);
            }
            return $this->json($response, [
                'error' => 'No fue posible actualizar la cita. Verifique que el paciente y el médico existan.',
            ], 422);
        }

        return $this->json($response, ['data' => $cita->toArray()], 200);
    }

    public function cancel(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');
        $cita = CitasModel::find($args['id'] ?? null);
        if ($cita === null) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }

        // RN-04, solo las citas Programada se pueden cancelar
        if ($cita->estado !== 'Programada') {
            return $this->json($response, ['error' => 'Solo se pueden cancelar citas en estado Programada.'], 409);
        }

        $cita->estado = 'Cancelada';
        $cita->save();

        return $this->json($response, ['data' => $cita->toArray()], 200);
    }

    public function updateEstado(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');
        $cita = CitasModel::find($args['id'] ?? null);
        if ($cita === null) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }

        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $status = trim((string) ($data['estado'] ?? ''));

        if (!in_array($status, ['Completada', 'Cancelada'], true)) {
            return $this->json($response, ['error' => 'El estado debe ser Completada o Cancelada.'], 422);
        }

        // RN-04, una cita Cancelada o Completada no cambia de estado
        if ($cita->estado !== 'Programada') {
            return $this->json($response, ['error' => 'Solo se puede cambiar el estado de citas en estado Programada.'], 409);
        }

        // RN-05, una cita no se puede marcar como atendida antes de su fecha y hora
        if ($status === 'Completada' && strtotime((string) $cita->fecha_hora) > time()) {
            return $this->json($response, ['error' => 'No se puede marcar como atendida una cita antes de su fecha y hora.'], 409);
        }

        $cita->estado = $status;
        $cita->save();

        return $this->json($response, ['data' => $cita->toArray()], 200);
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        $this->container->get('eloquent');
        $cita = CitasModel::find($args['id'] ?? null);
        if ($cita === null) {
            return $this->json($response, ['error' => 'Cita no encontrada.'], 404);
        }

        // RN-07, solo se eliminan citas Cancelada; las Completada son historial
        if ($cita->estado !== 'Cancelada') {
            return $this->json($response, ['error' => 'Solo se pueden eliminar citas en estado Cancelada.'], 409);
        }

        $cita->delete();

        return $this->json($response, ['message' => 'Cita eliminada exitosamente.'], 200);
    }

    // 1062 = violación de índice único (uq_cita_medico_horario)
    private function esDuplicado(QueryException $exception): bool
    {
        return (int) ($exception->errorInfo[1] ?? 0) === 1062;
    }

    // Indica cuál índice único se violó, el del paciente (RN-03) o el del médico (RN-02)
    private function mensajeDuplicado(QueryException $exception): string
    {
        $message = (string) ($exception->errorInfo[2] ?? '');
        if (str_contains($message, 'uq_cita_paciente_horario')) {
            return 'El paciente ya tiene una cita programada en ese horario.';
        }
        return 'El médico ya tiene una cita programada en ese horario.';
    }

    private function json(Response $response, array $payload, int $status): Response
    {
        $response->getBody()->write(json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ));

        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($status);
    }
}