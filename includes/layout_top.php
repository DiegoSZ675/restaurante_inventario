<?php
// includes/layout_top.php - Encabezado y navegación sin overscroll ni espacio blanco extra
$usuario = $_SESSION['usuario'] ?? null;
$rol = $usuario['rol'] ?? '';
$paginaActual = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($tituloPagina ?? 'Módulo de Inventario y Proveedores') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        html, body {
            background-color: #f4f6f9;
            overscroll-behavior: none; /* Evita el rebote superior/inferior que muestra fondo blanco */
            margin: 0;
            padding: 0;
        }
        .sidebar {
            background-color: #111827;
            color: #f9fafb;
        }
        @media (min-width: 768px) {
            .sidebar {
                position: sticky;
                top: 0;
                height: 100vh;
                overflow-y: auto;
            }
        }
        .sidebar .nav-link { color: #d1d5db; border-radius: .4rem; margin-bottom: .25rem; }
        .sidebar .nav-link:hover, .sidebar .nav-link.active { background-color: #2563eb; color: #ffffff; }
    </style>
</head>
<body>
<div class="container-fluid">
    <div class="row min-vh-100">
        <nav class="col-md-3 col-lg-2 d-md-block sidebar p-3">
            <div class="mb-4">
                <h6 class="text-uppercase fw-bold text-white mb-0"><i class="bi bi-box-seam me-2"></i>REST-INV</h6>
                <small class="text-secondary">Inventario y Proveedores</small>
            </div>
            <ul class="nav flex-column">
                <?php if ($rol === 'ACT-01'): ?>
                    <li class="nav-item"><a class="nav-link <?= $paginaActual === 'catalogo.php' ? 'active' : '' ?>" href="/restaurante_inventario/views/act01_inventario/catalogo.php"><i class="bi bi-card-list me-2"></i>Catálogo e Inventario</a></li>
                    <li class="nav-item"><a class="nav-link <?= $paginaActual === 'movimientos.php' ? 'active' : '' ?>" href="/restaurante_inventario/views/act01_inventario/movimientos.php"><i class="bi bi-arrow-left-right me-2"></i>Salidas y Mermas</a></li>
                    <li class="nav-item"><a class="nav-link <?= $paginaActual === 'solicitudes.php' ? 'active' : '' ?>" href="/restaurante_inventario/views/act01_inventario/solicitudes.php"><i class="bi bi-cart-plus me-2"></i>Solicitudes de Compra</a></li>
                    <li class="nav-item"><a class="nav-link <?= $paginaActual === 'validar_mercancia.php' ? 'active' : '' ?>" href="/restaurante_inventario/views/act01_inventario/validar_mercancia.php"><i class="bi bi-check2-square me-2"></i>Validar Mercancía</a></li>
                    <li class="nav-item"><a class="nav-link <?= $paginaActual === 'reportes.php' ? 'active' : '' ?>" href="/restaurante_inventario/views/act01_inventario/reportes.php"><i class="bi bi-bar-chart-line me-2"></i>Reportes y Mermas</a></li>
                <?php elseif ($rol === 'ACT-02'): ?>
                    <li class="nav-item"><a class="nav-link <?= $paginaActual === 'pedidos.php' ? 'active' : '' ?>" href="/restaurante_inventario/views/act02_proveedor/pedidos.php"><i class="bi bi-truck me-2"></i>Pedidos Asignados</a></li>
                <?php elseif ($rol === 'ACT-03'): ?>
                    <li class="nav-item"><a class="nav-link <?= $paginaActual === 'propuestas_menu.php' ? 'active' : '' ?>" href="/restaurante_inventario/views/act03_chef/propuestas_menu.php"><i class="bi bi-journal-text me-2"></i>Insumos y Propuestas</a></li>
                <?php elseif ($rol === 'ACT-04'): ?>
                    <li class="nav-item"><a class="nav-link <?= $paginaActual === 'emitir_pedido.php' ? 'active' : '' ?>" href="/restaurante_inventario/views/act04_supervisor/emitir_pedido.php"><i class="bi bi-send me-2"></i>Emitir Pedidos</a></li>
                    <li class="nav-item"><a class="nav-link <?= $paginaActual === 'gestionar_menu.php' ? 'active' : '' ?>" href="/restaurante_inventario/views/act04_supervisor/gestionar_menu.php"><i class="bi bi-ui-checks me-2"></i>Disponibilidad y Menú</a></li>
                <?php elseif ($rol === 'ACT-05'): ?>
                    <li class="nav-item"><a class="nav-link <?= $paginaActual === 'reportes.php' ? 'active' : '' ?>" href="/restaurante_inventario/views/act05_gerente/reportes.php"><i class="bi bi-graph-up-arrow me-2"></i>Reportes Consolidados</a></li>
                <?php elseif ($rol === 'ACT-06'): ?>
                    <li class="nav-item"><a class="nav-link <?= $paginaActual === 'usuarios.php' ? 'active' : '' ?>" href="/restaurante_inventario/views/act06_admin/usuarios.php"><i class="bi bi-people me-2"></i>Cuentas, Roles y Bitácora</a></li>
                <?php endif; ?>
            </ul>
            <hr class="border-secondary">
            <div class="small text-secondary mb-2">
                <i class="bi bi-person-circle me-1"></i> <?= e($usuario['nombre'] ?? '') ?><br>
                <span class="badge bg-primary mt-1"><?= e($rol) ?> - <?= e($usuario['rol_desc'] ?? '') ?></span>
            </div>
            <a href="/restaurante_inventario/logout.php" class="btn btn-outline-light btn-sm w-100 mt-2">
                <i class="bi bi-box-arrow-right me-1"></i>Cerrar sesión
            </a>
        </nav>
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-3">
            <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
                <h4 class="mb-0"><?= e($tituloPagina ?? '') ?></h4>
                <span class="badge bg-dark">
                    Turno: <?= obtenerTurnoActual() === 'MANANA' ? 'Mañana (08:00-15:00)' : 'Tarde (15:00-22:00)' ?> | <?= date('d/m/Y') ?>
                </span>
            </div>
            <?php renderFlashes(); ?>
