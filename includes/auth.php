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
    $alertas = [];
    if (!empty($_SESSION['flash_success'])) {
        $alertas[] = [
            'icon'  => 'success',
            'title' => 'Operación completada',
            'text'  => $_SESSION['flash_success'],
        ];
        unset($_SESSION['flash_success']);
    }
    if (!empty($_SESSION['flash_warning'])) {
        $alertas[] = [
            'icon'  => 'warning',
            'title' => 'Aviso del sistema',
            'text'  => $_SESSION['flash_warning'],
        ];
        unset($_SESSION['flash_warning']);
    }
    if (!empty($_SESSION['flash_error'])) {
        $alertas[] = [
            'icon'  => 'error',
            'title' => 'No se pudo completar',
            'text'  => $_SESSION['flash_error'],
        ];
        unset($_SESSION['flash_error']);
    }

    if (!empty($alertas)) {
        $json = json_encode($alertas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        echo "<script>
        document.addEventListener('DOMContentLoaded', async function() {
            const colaAlertas = {$json};
            for (const item of colaAlertas) {
                await Swal.fire({
                    icon: item.icon,
                    title: item.title,
                    text: item.text,
                    confirmButtonColor: '#2563eb',
                    confirmButtonText: 'Aceptar'
                });
            }
        });
        </script>";
    }
}
