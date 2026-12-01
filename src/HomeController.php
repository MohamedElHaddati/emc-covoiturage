<?php
namespace App;

use Symfony\Component\HttpFoundation\Response;

final class HomeController
{
    public function __invoke(): Response
    {
        return new Response('Covoiturage régional — PFE Challenge EMC');
    }
}
