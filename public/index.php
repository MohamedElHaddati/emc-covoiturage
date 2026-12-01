<?php
use Symfony\Component\HttpFoundation\Request;

$kernel = require dirname(__DIR__).'/config/bootstrap.php';
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
