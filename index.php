<?php
// index.php - Vista MK-01: Inicio de Sesión y Control de Acceso por Rol (RF-01, RNF-02, RNF-07)
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['usuario'])) {
    header('Location: ' . rutaInicioPorRol($_SESSION['usuario']['rol']));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $correo = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($correo === '' || $password === '') {
        setFlash('error', ERRORES['ERR-04']);
    } else {
        try {
            $pdo = getPDO();
            $stmt = $pdo->prepare(
                "SELECT u.id_usuario, u.nombre, u.correo, u.password_hash, u.activo,
                        r.nombre AS rol, r.descripcion AS rol_desc
                 FROM usuarios u
                 INNER JOIN roles r ON u.id_rol = r.id_rol
                 WHERE u.correo = :correo LIMIT 1"
            );
            $stmt->execute([':correo' => $correo]);
            $user = $stmt->fetch();

            $credencialValida = false;
            if ($user && (bool)$user['activo']) {
                // Soporta contraseña DEMO_123456 en el primer arranque y la actualiza a bcrypt (RNF-07)
                if ($user['password_hash'] === 'DEMO_123456' && $password === '123456') {
                    $nuevoHash = password_hash('123456', PASSWORD_BCRYPT);
                    $upd = $pdo->prepare("UPDATE usuarios SET password_hash = :h WHERE id_usuario = :id");
                    $upd->execute([':h' => $nuevoHash, ':id' => $user['id_usuario']]);
                    $credencialValida = true;
                } elseif (password_verify($password, $user['password_hash'])) {
                    $credencialValida = true;
                }
            }

            if ($credencialValida) {
                session_regenerate_id(true);
                $_SESSION['usuario'] = [
                    'id_usuario' => (int)$user['id_usuario'],
                    'nombre'     => $user['nombre'],
                    'correo'     => $user['correo'],
                    'rol'        => $user['rol'],
                    'rol_desc'   => $user['rol_desc'],
                ];
                registrarBitacora($pdo, (int)$user['id_usuario'], 'AUTENTICACION', 'INICIO_SESION', 'usuarios', (string)$user['id_usuario'], 'Inicio de sesión exitoso con rol ' . $user['rol']);
                header('Location: ' . rutaInicioPorRol($user['rol']));
                exit;
            } else {
                setFlash('error', ERRORES['ERR-01']);
            }
        } catch (Throwable $e) {
            setFlash('error', ERRORES['ERR-10']);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MK-01 | Inicio de Sesión - Inventario y Proveedores</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm border-0">
                <div class="card-body p-4">
                    <div class="text-center mb-3">
                        <div class="bg-dark text-white rounded-circle d-inline-flex align-items-center justify-content-center mb-2" style="width:54px;height:54px;">
                            <i class="bi bi-gear-wide-connected fs-4"></i>
                        </div>
                        <h5 class="fw-bold mb-0">Módulo de Inventario y Proveedores</h5>
                        <small class="text-muted">Inicio de Sesión por Rol (RF-01)</small>
                    </div>
                    <?php renderFlashes(); ?>
                    <form method="POST" action="index.php">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Correo electrónico</label>
                            <input type="email" name="correo" class="form-control" placeholder="ejemplo@restaurante.mx" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Contraseña</label>
                            <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                        </div>
                        <button type="submit" class="btn btn-dark w-100 fw-semibold">Iniciar sesión</button>
                    </form>
                    <hr>
                    <div class="small text-muted text-center">
                        Turnos fijos: Mañana (08:00-15:00) | Tarde (15:00-22:00)<br>
                        <span class="d-block mt-1">Cuentas demo (clave <code>123456</code>): <code>carlos@restaurante.mx</code> (ACT-01), <code>ventas@central.mx</code> (ACT-02), <code>miguel@restaurante.mx</code> (ACT-03), <code>laura@restaurante.mx</code> (ACT-04), <code>gerente@restaurante.mx</code> (ACT-05), <code>admin@restaurante.mx</code> (ACT-06)</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
