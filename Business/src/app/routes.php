<?php
namespace App\controllers;

use App\Middleware\RoleMiddleware;
use Slim\Routing\RouteCollectorProxy;

$app->group('/api', function(RouteCollectorProxy $api) {
    $api->group('/auth', function(RouteCollectorProxy $endpoint) {
        $endpoint->post('/login', Auth::class . ':login');
        $endpoint->delete('/loggout/{id}', Auth::class . ':loggout');
        $endpoint->patch('/refresh-session/{id}', Auth::class . ':refreshSession');
    });
    
    // CA-7, fuera de /api/auth para que JwtAuthentication valide el token
    $api->group('/usuarios', function(RouteCollectorProxy $endpoint) {
        $endpoint->patch('/password', Usuario::class . ':updatePassword'); //Todos los roles (usuario del token)
        $endpoint->patch('/reset-password/{id}', Usuario::class . ':resetPassword')->add(new RoleMiddleware([1])); //Solo Admin
    });

    $api->group('/medicos', function(RouteCollectorProxy $endpoint) {
        $endpoint->get('[/{id}]', Medico::class . ':read');
        $endpoint->get('/filter/{offset}/{limit}', Medico::class . ':filter');
        $endpoint->post('', Medico::class . ':create');
        $endpoint->put('/{id}', Medico::class . ':update');
        $endpoint->delete('/{id}', Medico::class . ':delete');
    })->add(new RoleMiddleware([1])); //Solo el Admin gestiona médicos

    $api->group('/pacientes', function(RouteCollectorProxy $endpoint) {
        $endpoint->get('[/{id}]', Paciente::class . ':read');
        $endpoint->get('/filter/{offset}/{limit}', Paciente::class . ':filter');
        $endpoint->post('', Paciente::class . ':create');
        $endpoint->put('/{id}', Paciente::class . ':update');
        $endpoint->delete('/{id}', Paciente::class . ':delete');
    })->add(new RoleMiddleware([1])); //Solo el Admin gestiona pacientes (RF-04)

    $api->group('/administradores', function(RouteCollectorProxy $endpoint) {
        $endpoint->get('[/{id}]', Administrador::class . ':read');
        $endpoint->get('/filter/{offset}/{limit}', Administrador::class . ':filter');
        $endpoint->post('', Administrador::class . ':create');
        $endpoint->put('/{id}', Administrador::class . ':update');
        $endpoint->delete('/{id}', Administrador::class . ':delete');
    })->add(new RoleMiddleware([1])); //Solo el Admin gestiona administrativos (RF-03)

    $api->group('/citas', function(RouteCollectorProxy $endpoint) {
        $endpoint->get('/filter/{offset}/{limit}', Citas::class . ':filter')->add(new RoleMiddleware([1])); //Solo es para el Admin
        $endpoint->get('/mis-citas', Citas::class . ':readMisCitas')->add(new RoleMiddleware([2, 3])); //Para el Médico y el Paciente
        $endpoint->get('/paciente/{id}', Citas::class . ':readPaciente')->add(new RoleMiddleware([1, 3])); //Admin o el paciente dueño
        $endpoint->get('/medico/{id}', Citas::class . ':readMedico')->add(new RoleMiddleware([1, 2])); //Admin o el médico dueño
        $endpoint->post('', Citas::class . ':create')->add(new RoleMiddleware([1])); //Solo para el Admin
        $endpoint->put('/{id}', Citas::class . ':update')->add(new RoleMiddleware([1])); //Solo para el Admin
        $endpoint->patch('/cancel/{id}', Citas::class . ':cancel')->add(new RoleMiddleware([1, 3])); // Para el Admin y Paciente dueño (RF-02)
        $endpoint->patch('/estado/{id}', Citas::class . ':updateEstado')->add(new RoleMiddleware([1, 2])); //Para el Admin y Médico dueño
        $endpoint->delete('/{id}', Citas::class . ':delete')->add(new RoleMiddleware([1])); //Solo para el Admin (RN-07)
    });

});
