<?php

return [
    'base_datos' => [
        'motor' => 'pgsql',
        'host' => '',
        'puerto' => 5432,
        'nombre' => 'ganaderia',
        'usuario' => 'ganaderia_app',
        'clave' => '',
        'sslmode' => 'verify-full',
        'sslrootcert' => '/etc/ganaderia/rds-ca.pem',
    ],
    'gestion_avanzada' => true,
    'demo' => false,
    'mostrar_errores' => false,
    'url_amigables' => false,
];
