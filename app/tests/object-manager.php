<?php

// Chargeur d'EntityManager pour phpstan-doctrine (n'ouvre aucune connexion à la base).

use App\Kernel;

require dirname(__DIR__).'/vendor/autoload.php';

$kernel = new Kernel('test', true);
$kernel->boot();

return $kernel->getContainer()->get('doctrine')->getManager();
