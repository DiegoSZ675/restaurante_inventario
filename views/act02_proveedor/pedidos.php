<?php
// views/act02_proveedor/pedidos.php - Vista MK-05 (RF-12, RF-13, RN-01, RN-07, RNF-02)
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';
$usuario = requerirRol(['ACT-02']);
$pdo = getPDO();

// Obtener el proveedor asociado exclusivamente al usuario autenticado (RNF-02)
$stProv = $pdo->prepare("SELECT * FROM proveedores WHERE id_usuario = :usr LIMIT 1");
$stProv->execute([':usr' => $usuario['id_usuario']]);
$proveedor = $stProv->fetch();
$idProveedor = (int)($proveedor['id_proveedor'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idPedido     = (int)($_POST['id_pedido'] ?? 0);
    $fechaEntrega = trim($_POST['fecha_estimada_entrega'] ?? '');

    if ($idPedido <= 0 || $fechaEntrega === '') {
        setFlash('error', ERRORES['ERR-04']);
    } else {
        try {
            $pdo->beginTransaction();
            $stPed = $pdo->prepare("SELECT id_pedido, DATE(fecha_emision) AS fecha_emision, estado FROM pedidos_proveedor WHERE id_pedido = :ped AND id_proveedor = :prov FOR UPDATE");
            $stPed->execute([':ped' => $idPedido, ':prov' => $idProveedor]);
            $ped = $stPed->fetch();

            if (!$ped) {
                $pdo->rollBack();
                setFlash('error', ERRORES['ERR-02']);
            } elseif (in_array($ped['estado'], ['RECIBIDO', 'CANCELADO'], true)) {
                $pdo->rollBack();
                setFlash('error', ERRORES['ERR-09']);
            } elseif ($fechaEntrega < $ped['fecha_emision']) { // RN-07 / ERR-08
                $pdo->rollBack();
                setFlash('error', ERRORES['ERR-08']);
            } else {
                $upd = $pdo->prepare("UPDATE pedidos_proveedor SET fecha_estimada_entrega = :fe, estado = 'PROGRAMADO' WHERE id_pedido = :ped");
                $upd->execute([':fe' => $fechaEntrega, ':ped' => $idPedido]);
                registrarBitacora($pdo, $usuario['id_usuario'], 'PROVEEDORES', 'PROGRAMAR_ENTREGA', 'pedidos_proveedor', (string)$idPedido, "Fecha estimada de entrega: $fechaEntrega");
                $pdo->commit();
                setFlash('success', MENSAJES['MSG-10']);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            setFlash('error', ERRORES['ERR-10']);
        }
    }
    header('Location: pedidos.php');
    exit;
}

// CU-A2-02: Consultar únicamente pedidos asignados al proveedor autenticado
$stLista = $pdo->prepare(
    "SELECT p.*,
            GROUP_CONCAT(CONCAT(i.nombre, ' (', ROUND(d.cantidad_solicitada, 2), ' ', i.unidad_medida, ')') SEPARATOR ', ') AS productos
     FROM pedidos_proveedor p
     INNER JOIN detalle_pedido_proveedor d ON p.id_pedido = d.id_pedido
     INNER JOIN ingredientes i ON d.id_ingrediente = i.id_ingrediente
     WHERE p.id_proveedor = :prov
     GROUP BY p.id_pedido
     ORDER BY p.fecha_emision DESC"
);
$stLista->execute([':prov' => $idProveedor]);
$pedidos = $stLista->fetchAll();

$tituloPagina = 'MK-05 | Portal de Proveedores — Pedidos Asignados';
require_once __DIR__ . '/../../includes/layout_top.php';
?>

<div class="alert alert-secondary py-2">
    <i class="bi bi-building me-1"></i><strong>Proveedor Autenticado:</strong> <?= e($proveedor['razon_social'] ?? $usuario['nombre']) ?> (Aislamiento estricto por cuenta — RNF-02)
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white fw-bold">Lista de Pedidos Asignados (CU-A2-02 y CU-A2-03)</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Folio</th>
                    <th>Fecha Emisión</th>
                    <th>Productos y Cantidades Requeridas</th>
                    <th>Estado</th>
                    <th>Fecha Estimada de Entrega</th>
                    <th>Acción</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($pedidos)): ?>
                <tr><td colspan="6" class="text-center text-muted py-3">No tiene pedidos asignados actualmente.</td></tr>
            <?php endif; ?>
            <?php foreach ($pedidos as $p):
                $editable = in_array($p['estado'], ['PENDIENTE_PROGRAMAR', 'PROGRAMADO'], true);
            ?>
                <tr>
                    <td class="fw-bold">PED-<?= str_pad((string)$p['id_pedido'], 3, '0', STR_PAD_LEFT) ?></td>
                    <td><?= date('d/m/Y', strtotime($p['fecha_emision'])) ?></td>
                    <td><?= e($p['productos']) ?></td>
                    <td>
                        <?php if ($p['estado'] === 'PENDIENTE_PROGRAMAR'): ?>
                            <span class="badge bg-warning text-dark">Pendiente de programar</span>
                        <?php elseif ($p['estado'] === 'PROGRAMADO'): ?>
                            <span class="badge bg-primary">Programado</span>
                        <?php elseif ($p['estado'] === 'RECIBIDO'): ?>
                            <span class="badge bg-success">Recibido</span>
                        <?php else: ?>
                            <span class="badge bg-secondary">Cancelado</span>
                        <?php endif; ?>
                    </td>
                    <td colspan="2">
                        <?php if ($editable): ?>
                        <form method="POST" class="d-flex gap-2">
                            <input type="hidden" name="id_pedido" value="<?= $p['id_pedido'] ?>">
                            <input type="date" name="fecha_estimada_entrega" class="form-control form-control-sm" min="<?= date('Y-m-d', strtotime($p['fecha_emision'])) ?>" value="<?= e($p['fecha_estimada_entrega'] ?? '') ?>" required>
                            <button type="submit" class="btn btn-sm btn-primary text-nowrap">
                                <?= $p['estado'] === 'PROGRAMADO' ? 'Reprogramar' : 'Guardar Fecha' ?>
                            </button>
                        </form>
                        <?php else: ?>
                            <span class="text-muted"><?= e($p['fecha_estimada_entrega'] ?? 'N/A') ?> (Cerrado)</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/layout_bottom.php'; ?>
