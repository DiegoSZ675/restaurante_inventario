<?php
// includes/auth.php - Control de Sesiones, RBAC (RF-01, RNF-02) y Bitácora (RNF-03)
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/catalogos.php';

function e(?string $str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function obtenerTurnoActual(): string {
    $hora = (int)date('H');
    return ($hora < 15) ? 'MANANA' : 'TARDE';
}

function rutaInicioPorRol(string $rol): string {
    return match ($rol) {
        'ACT-01' => '/restaurante_inventario/views/act01_inventario/catalogo.php',
        'ACT-02' => '/restaurante_inventario/views/act02_proveedor/pedidos.php',
        'ACT-03' => '/restaurante_inventario/views/act03_chef/propuestas_menu.php',
        'ACT-04' => '/restaurante_inventario/views/act04_supervisor/emitir_pedido.php',
        'ACT-05' => '/restaurante_inventario/views/act05_gerente/reportes.php',
        'ACT-06' => '/restaurante_inventario/views/act06_admin/usuarios.php',
        default  => '/restaurante_inventario/index.php',
    };
}

function requerirRol(array $rolesPermitidos): array {
    if (empty($_SESSION['usuario'])) {
        header('Location: /restaurante_inventario/index.php');
        exit;
    }
    $usuario = $_SESSION['usuario'];
    if (!in_array($usuario['rol'], $rolesPermitidos, true)) {
        $_SESSION['flash_error'] = ERRORES['ERR-02'];
        header('Location: ' . rutaInicioPorRol($usuario['rol']));
        exit;
    }
    return $usuario;
}

function registrarBitacora(PDO $pdo, ?int $idUsuario, string $modulo, string $accion, string $entidad, string $idRegistro, string $detalle): void {
    $stmt = $pdo->prepare(
        "INSERT INTO bitacora_auditoria (id_usuario, modulo, accion, entidad_afectada, id_registro, detalle)
         VALUES (:id_usuario, :modulo, :accion, :entidad, :id_reg, :detalle)"
    );
    $stmt->execute([
        ':id_usuario' => $idUsuario,
        ':modulo'     => $modulo,
        ':accion'     => $accion,
        ':entidad'    => $entidad,
        ':id_reg'     => $idRegistro,
        ':detalle'    => $detalle,
    ]);
}

function setFlash(string $tipo, string $texto): void {
    $_SESSION["flash_{$tipo}"] = $texto;
}

function renderFlashes(): void {
    if (!empty($_SESSION['flash_success'])) {
        echo '<div class="alert alert-success alert-dismissible fade show" role="alert">'
           . e($_SESSION['flash_success'])
           . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        unset($_SESSION['flash_success']);
    }
    if (!empty($_SESSION['flash_warning'])) {
        echo '<div class="alert alert-warning alert-dismissible fade show" role="alert">'
           . e($_SESSION['flash_warning'])
           . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        unset($_SESSION['flash_warning']);
    }
    if (!empty($_SESSION['flash_error'])) {
        echo '<div class="alert alert-danger alert-dismissible fade show" role="alert">'
           . e($_SESSION['flash_error'])
           . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        unset($_SESSION['flash_error']);
    }
}
