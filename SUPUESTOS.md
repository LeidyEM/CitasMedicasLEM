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
- El PUT de pacientes en Business no validaba los datos; se agregó `validateUpdate` en `PacienteValidator`.
- No se elimina un paciente con citas programadas ni con historial (llave foránea y RN-07); se devuelve 409.

### Médicos
- El PUT de médicos en Business no validaba los datos; se agregó `validateUpdate` en `MedicoValidator`.

### Base de datos
- Se agregó el índice único `uq_cita_paciente_horario` para cumplir RN-03.
- El motivo de la cita se cambió a `VARCHAR(500)` para cumplir RN-06.
- Las fechas de las citas de prueba se calculan con la fecha en que se ejecuta el script.