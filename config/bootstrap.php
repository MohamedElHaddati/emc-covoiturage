<?php
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
return new App\Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
