# Gestión Ganadera en AWS

La plantilla [ganaderia.yml](ganaderia.yml) crea una Virtual Private Cloud (VPC), una EC2 para Apache y PHP y una instancia independiente de RDS para PostgreSQL. La EC2 tiene HTTPS público y SSH limitado a la IP de administración. RDS usa dos subredes privadas, carece de IP pública y acepta el puerto 5432 solo desde el grupo de seguridad de la web. La base tiene almacenamiento cifrado, respaldos y una instantánea al eliminar el stack.

## Aprovisionamiento

1. En CloudFormation, crea el stack con `ganaderia.yml` en la región elegida. Indica un par de claves EC2 y tu IP pública con máscara `/32`. La EC2 y RDS generan cargos. Revisa también los cargos de la instantánea retenida al eliminar el stack.
2. Tras `CREATE_COMPLETE`, toma `WebAddress`, `DatabaseHost` y `AdminSecretArn` de las salidas. Entra por SSH como `ubuntu` y espera a que termine `sudo cloud-init status --wait`.
3. Instala el [certificado raíz de RDS](https://docs.aws.amazon.com/AmazonRDS/latest/UserGuide/UsingWithRDS.SSL.html) en `/etc/ganaderia/rds-ca.pem`. Desde la EC2, conéctate mediante `psql` al nombre de host de RDS con `sslmode=verify-full` y el certificado. Usa la contraseña administrada de Secrets Manager cuando `psql` la solicite.
4. Crea un usuario exclusivo para PHP en la base vacía `ganaderia`. Ejecuta estos comandos desde una sesión `psql` como administrador. El comando `\password` pide la clave sin escribirla en el SQL.

```sql
CREATE ROLE ganaderia_app LOGIN;
\password ganaderia_app
GRANT CONNECT ON DATABASE ganaderia TO ganaderia_app;
GRANT USAGE, CREATE ON SCHEMA public TO ganaderia_app;
```

## Aplicación web

Sube los archivos web siguiendo la estructura del proyecto. Incluye `index.php`, `.htaccess`, `esquema.pgsql.sql`, `app.js`, `estilos.css` y las carpetas `src/`, `app/`, `fuentes/` y `datos/`. Conserva los `.htaccess` internos. El código lo escribe el administrador y Apache solo necesita escribir en `datos/`. Usa Apache con HTTPS, un certificado válido y `AllowOverride All` en el directorio del proyecto para que se apliquen las reglas del paquete.

Dentro del proyecto, crea un `config.php` que devuelva `require '/etc/ganaderia/config.php';`. Guarda este archivo de configuración fuera del directorio público con acceso exclusivo para el administrador y el grupo de Apache.

```php
<?php
return [
    'base_datos' => [
        'motor' => 'pgsql',
        'host' => 'HOST_RDS_DE_LA_PANTALLA_DE_SALIDAS',
        'puerto' => 5432,
        'nombre' => 'ganaderia',
        'usuario' => 'ganaderia_app',
        'clave' => 'CLAVE_DEL_USUARIO_DE_LA_APLICACION',
        'sslmode' => 'verify-full',
        'sslrootcert' => '/etc/ganaderia/rds-ca.pem',
    ],
    'gestion_avanzada' => true,
    'demo' => false,
    'mostrar_errores' => false,
    'url_amigables' => false,
];
```

La primera visita crea las tablas de PostgreSQL. Prepara la cuenta inicial antes de habilitar el acceso público. Comprueba el ingreso, el alta y consulta de un animal, y el catálogo de la app web de terreno. La base de este despliegue arranca vacía. Pasar datos de una instalación existente requiere una migración separada, incluido el resguardo de la clave usada para las huellas de validación.
