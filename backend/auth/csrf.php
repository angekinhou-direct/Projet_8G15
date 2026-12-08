<?php
declare(strict_types=1);

// GET /auth/csrf.php : renvoie le jeton CSRF de la session courante
require __DIR__ . '/../config/bootstrap.php';
require_method('GET');

json_out(['csrf_token' => csrf_token()]);
