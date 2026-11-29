-- Tablas del Sistema
SET NAMES utf8mb4;

CREATE TABLE roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    rol_id INT NOT NULL,
    activo BOOLEAN DEFAULT 1,
    tkRef VARCHAR(255),
    FOREIGN KEY (rol_id) REFERENCES roles(id)
);

CREATE TABLE pacientes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT, -- Vinculado para login
    cedula VARCHAR(20) NOT NULL UNIQUE,
    nombre_completo VARCHAR(150) NOT NULL,
    fecha_nacimiento DATE NOT NULL,    
    telefono VARCHAR(20),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

CREATE TABLE especialidades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL
);

CREATE TABLE medicos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL, -- Vinculado para login
    especialidad_id INT NOT NULL,
    nombre_completo VARCHAR(150) NOT NULL,
    licencia VARCHAR(50) NOT NULL UNIQUE,
    telefono VARCHAR(20),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (especialidad_id) REFERENCES especialidades(id)
);

CREATE TABLE administradores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT, -- Vinculado para login
    nombre_completo VARCHAR(150) NOT NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
);

CREATE TABLE citas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    paciente_id INT NOT NULL,
    medico_id INT NOT NULL,
    fecha_hora DATETIME NOT NULL,
    estado ENUM('Programada', 'Completada', 'Cancelada') DEFAULT 'Programada',
    motivo VARCHAR(500),
    -- 1 solo cuando la cita está Programada; NULL en otro caso (UNIQUE admite varios NULL),
    -- así un horario cancelado o completado puede volver a agendarse
    slot_activo TINYINT GENERATED ALWAYS AS (IF(estado = 'Programada', 1, NULL)) STORED,
    FOREIGN KEY (paciente_id) REFERENCES pacientes(id),
    FOREIGN KEY (medico_id) REFERENCES medicos(id),
    -- evita dos citas programadas del mismo médico a la misma hora (incluso con peticiones simultáneas)
    UNIQUE KEY uq_cita_medico_horario (medico_id, fecha_hora, slot_activo),
    -- evita dos citas programadas del mismo paciente a la misma hora (RN-03)
    UNIQUE KEY uq_cita_paciente_horario (paciente_id, fecha_hora, slot_activo)
);

-- Procedimiento Almacenado: Agendar Cita con validación
DELIMITER //
CREATE PROCEDURE sp_crear_cita(
    IN p_paciente_id INT,
    IN p_medico_id INT,
    IN p_fecha_hora DATETIME,
    IN p_motivo VARCHAR(500),
    OUT p_resultado VARCHAR(100)
)
BEGIN
    DECLARE v_existe INT;

    -- Verificar que el médico no tenga otra cita en esa hora exacta
    SELECT COUNT(*) INTO v_existe 
    FROM citas 
    WHERE medico_id = p_medico_id 
      AND fecha_hora = p_fecha_hora 
      AND estado = 'Programada';

    IF v_existe > 0 THEN
        SET p_resultado = 'Error: El médico ya tiene una cita en ese horario.';
    ELSE
    
        -- Verificar que el paciente no tenga otra cita en esa hora exacta (RN-03)
        SELECT COUNT(*) INTO v_existe
        FROM citas
        WHERE paciente_id = p_paciente_id
            AND fecha_hora = p_fecha_hora
            AND estado = 'Programada';
    END IF;

    IF v_existe > 0 AND p_resultado IS NULL THEN
        SET p_resultado = 'Error: El paciente ya tiene una cita en ese horario.';
    ELSEIF p_resultado IS NULL THEN
        INSERT INTO citas (paciente_id, medico_id, fecha_hora, motivo)
        VALUES (p_paciente_id, p_medico_id, p_fecha_hora, p_motivo);
        SET p_resultado = 'Cita agendada exitosamente.';
    END IF;
END //

-- SP para obtener citas de un paciente
CREATE PROCEDURE sp_obtener_citas_paciente(
    IN p_paciente_id INT
)
BEGIN
    SELECT c.id, c.fecha_hora, c.estado, c.motivo, m.nombre_completo AS medico, e.nombre AS especialidad
    FROM citas c
    INNER JOIN medicos m ON c.medico_id = m.id
    INNER JOIN especialidades e ON m.especialidad_id = e.id
    WHERE c.paciente_id = p_paciente_id
    ORDER BY c.fecha_hora DESC;
END //

-- SP para obtener citas de un paciente
CREATE PROCEDURE sp_obtener_citas_medico(
    IN m_medico_id INT
)
BEGIN
    SELECT c.id, c.fecha_hora, c.estado, c.motivo, p.nombre_completo AS paciente
    FROM citas c
    INNER JOIN pacientes p ON c.paciente_id = p.id
    WHERE c.medico_id = m_medico_id
    ORDER BY c.fecha_hora DESC;
END //

DELIMITER ;

-- Esto es temporal

use citas_medicas;

insert into roles (nombre) values ('Administrador');
insert into roles (nombre) values ('Médico');
insert into roles (nombre) values ('Paciente');

insert into especialidades (nombre) values ('Cardiología');
insert into especialidades (nombre) values ('Dermatología');
insert into especialidades (nombre) values ('Pediatría');


-- Datos de prueba (usuarios y contraseñas en SUPUESTOS.md)
-- Contraseñas guardadas con password_hash (PASSWORD_DEFAULT), igual que al crear desde la capa Data
-- admin2026: Admin2026#  |  médicos: Medico2026#  |  pacientes: Paciente2026#

insert into usuarios (username, password, rol_id, activo) values ('admin2026', '$2y$10$MiWkpXccGoOJlJNhTgHq0.UJc6znzlDirXKqeXN1NqXqguiPjy4Oe', 1, 1);
insert into usuarios (username, password, rol_id, activo) values ('robertochaves', '$2y$10$RFMWGvLBFqC9j64oTtrffe2MLqlnXLnXumeQWiaFLcfCPhN60B9/q', 2, 1);
insert into usuarios (username, password, rol_id, activo) values ('danielasoto', '$2y$10$RFMWGvLBFqC9j64oTtrffe2MLqlnXLnXumeQWiaFLcfCPhN60B9/q', 2, 1);
insert into usuarios (username, password, rol_id, activo) values ('valeriacampos', '$2y$10$0MxH35Xn.hEsYRg0Zd5lKeWia41jNyK9oaoBGd9AW6u1Nn65ZGiPW', 3, 1);
insert into usuarios (username, password, rol_id, activo) values ('estebannavarro', '$2y$10$0MxH35Xn.hEsYRg0Zd5lKeWia41jNyK9oaoBGd9AW6u1Nn65ZGiPW', 3, 1);

insert into administradores (usuario_id, nombre_completo) values (1, 'Gabriela Méndez Ulate');

insert into medicos (usuario_id, especialidad_id, nombre_completo, licencia, telefono) values (2, 1, 'Roberto Chaves Arias', 'LIC-10001', '8888-1001');
insert into medicos (usuario_id, especialidad_id, nombre_completo, licencia, telefono) values (3, 3, 'Daniela Soto Brenes', 'LIC-10002', '8888-1002');

insert into pacientes (usuario_id, cedula, nombre_completo, fecha_nacimiento, telefono) values (4, '112340567', 'Valeria Campos Ruiz', '1995-04-12', '8777-2001');
insert into pacientes (usuario_id, cedula, nombre_completo, fecha_nacimiento, telefono) values (5, '205670890', 'Esteban Navarro Leiva', '1988-09-30', '8777-2002');

-- Citas en diferentes estados, las fechas se calculan a partir del día en que se ejecuta el script para más facilidad
-- También hay citas futuras y pasadas para poder probar las reglas de negocio
-- Programada, más de 24 horas a futuro, por lo que el paciente la puede cancelar (RF-02)
insert into citas (paciente_id, medico_id, fecha_hora, estado, motivo) values (1, 1, TIMESTAMP(CURDATE() + INTERVAL 3 DAY, '09:00:00'), 'Programada', 'Control de presión arterial');
-- Programada, menos de 24 horas a futuro, por que el paciente no la puede cancelar (RF-02)
insert into citas (paciente_id, medico_id, fecha_hora, estado, motivo) values (2, 2, DATE_FORMAT(NOW() + INTERVAL 6 HOUR, '%Y-%m-%d %H:00:00'), 'Programada', 'Revisión pediátrica de seguimiento');
-- Programada en el pasado, por lo que el médico la puede marcar como Completada (RN-05)
insert into citas (paciente_id, medico_id, fecha_hora, estado, motivo) values (1, 1, TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '10:00:00'), 'Programada', 'Dolor de pecho leve');
-- Completada, hay historial, no se elimina (RN-07)
insert into citas (paciente_id, medico_id, fecha_hora, estado, motivo) values (1, 2, TIMESTAMP(CURDATE() - INTERVAL 10 DAY, '11:00:00'), 'Completada', 'Consulta general');
-- Cancelada, por lo que el Admin la puede eliminar (RN-07)
insert into citas (paciente_id, medico_id, fecha_hora, estado, motivo) values (2, 1, TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '14:00:00'), 'Cancelada', 'Chequeo anual');
-- Programada a futuro de otro paciente con el fin de poder probar que un paciente no ve ni cancela citas ajenas (403)
insert into citas (paciente_id, medico_id, fecha_hora, estado, motivo) values (2, 1, TIMESTAMP(CURDATE() + INTERVAL 7 DAY, '10:00:00'), 'Programada', 'Electrocardiograma');