# Gestión Ganadera en AWS

Rama de despliegue de la aplicación web y su app de terreno instalable. El servidor usa PHP y PostgreSQL. La plantilla crea una EC2 para la aplicación y una instancia RDS privada dentro de una VPC.

Sigue las [instrucciones de despliegue](infra/aws/README.md). Copia `config.ejemplo.php` fuera del directorio público y complétalo con los valores de tu entorno. Conserva el código fuente y la infraestructura en Git y los secretos en el servidor.
