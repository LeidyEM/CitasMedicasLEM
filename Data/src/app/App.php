<?php

use Slim\Factory\AppFactory;
use DI\Container;

require __DIR__ . '/../../vendor/autoload.php';


$dotenv = Dotenv\Dotenv::createImmutable('/var/www/html');
$dotenv->load();
// Las fechas de las citas se manejan en hora de Costa Rica 
// (RN-05)
date_default_timezone_set('America/Costa_Rica');

$container = new Container();

AppFactory::setContainer($container);

$app = AppFactory::create();
$app->addBodyParsingMiddleware();

require_once "routes.php";
require_once "config.php";
require_once "conexion.php";
require_once "eloquent.php";

$app->run();