# restaurante_inventario

## Ejecutar localmente en macOS

Desde la carpeta raíz del repositorio:

```bash
brew services start mariadb
# Solo la primera vez:
mysql < restaurante_inventario/database/schema.sql
# Inicia la aplicación:
DB_HOST=localhost DB_USER="$(whoami)" DB_PASS="" php -S 127.0.0.1:8080 -t .
```

Abre <http://127.0.0.1:8080/restaurante_inventario/>. El usuario de la base de datos debe tener acceso local a MariaDB; con la instalación de Homebrew predeterminada se usa la autenticación por socket.

Credenciales demo (contraseña `123456`):

- `carlos@restaurante.mx` (ACT-01)
- `ventas@central.mx` (ACT-02)
- `miguel@restaurante.mx` (ACT-03)
- `laura@restaurante.mx` (ACT-04)
- `gerente@restaurante.mx` (ACT-05)
- `admin@restaurante.mx` (ACT-06)