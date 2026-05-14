<?php
use CodeIgniter\Router\RouteCollection;


$routes->get('/', 'Site::index');

// TEST controller VIA web
$routes->get('testingestion', 'TestIngestionController::index');

// spark command to run -  php spark rag:ingest

$routes->post('executing', 'BitrixBotController::index');
