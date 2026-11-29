# Supuestos - CitasMedicasLEM

## Pasos para levantar el proyecto
1. Copiar `Data/.env.example` a `Data/.env` y `Business/.env.example` a `Business/.env`.
2. Copiar `db_password.txt.example` a `db_password.txt` y usar la misma contraseña en `DB_PASSW` de `Data/.env`.
3. Ejecutar `docker compose up --build` (si existe la carpeta `mysql/`, borrarla antes para que se ejecute `scripts.sql`).

## Usuarios de prueba para el proyecto
| Usuario | Contraseña | Rol |
|---|---|---|
| admin2026 | Admin2026# | Admin |
| robertochaves | Medico2026# | Médico |
| danielasoto | Medico2026# | Médico |
| valeriacampos | Paciente2026# | Paciente |
| estebannavarro | Paciente2026# | Paciente |

## Supuestos y correcciones que consideré

### Pacientes (RF-04)
- La cédula no se modifica al editar un paciente, porque el update de Data no lo permite.
- El PUT de pacientes en Business no validaba los datos. Se agregó `validateUpdate` en `PacienteValidator`.
- No se elimina un paciente con citas programadas ni con historial (llave foránea y RN-07); se devuelve 409.

### Médicos
- El PUT de médicos en Business no validaba los datos. Se agregó `validateUpdate` en `MedicoValidator`.

### Base de datos
- Se agregó el índice único `uq_cita_paciente_horario` para cumplir RN-03.
- El motivo de la cita se cambió a `VARCHAR(500)` para cumplir RN-06.
- Las fechas de las citas de prueba se calculan con la fecha en que se ejecuta el script.

### Citas - Data
- `GET /citas/mis-citas/{usuario_id}` responde 200 con lista vacía si el usuario no tiene citas.
- `GET /citas/{id}` incluye el `usuario_id` del médico y del paciente para verificar el dueño en Business.
- Data también valida RN-04, RN-05 y RN-07 y responde 409, como respaldo de Business.


### Citas - Business
- RN-01 y RN-06 se validan en `CitasValidator`. Se agregó `validateEstado` para el cambio de estado.
- `mis-citas` toma el usuario del token (`sub`) y no recibe id en la URL.
- Cancelar con menos horas que `CITAS_HORAS_MIN_CANCELACION` responde 403 (operación no permitida para el Paciente).
- Se agregó el método `patch` a `DataService` para cancelar y cambiar estado.

### Seguridad por Roles
- Se creó `RoleMiddleware` en `Business/src/Middleware`. Este responde 403 si el rol del token no está permitido.
- Médicos y Pacientes quedan solo para el rol Admin en el frontend y en Business.