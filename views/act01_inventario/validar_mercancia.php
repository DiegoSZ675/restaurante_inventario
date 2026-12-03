<?php
// views/act01_inventario/validar_mercancia.php - Vista MK-06 (RF-05, RF-14, RF-15, RN-01, RN-06)
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';
$usuario = requerirRol(['ACT-01']);
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idPedido   = (int)($_POST['id_pedido'] ?? 0);
    $idsIng     = $_POST['id_ingrediente'] ?? [];
    $aceptadas  = $_POST['cantidad_aceptada'] ?? [];
    $rechazadas = $_POST['cantidad_rechazada'] ?? [];
    $costos     = $_POST['costo_unitario_vigente'] ?? [];
    $obs        = trim($_POST['observaciones'] ?? '');

    try {
        $pdo->beginTransaction(); // RNF-01 Atomicidad
        $pedStmt = $pdo->prepare("SELECT estado FROM pedidos_proveedor WHERE id_pedido = :id FOR UPDATE");
        $pedStmt->execute([':id' => $idPedido]);
        $pedido = $pedStmt->fetch();

        if (!$pedido || in_array($pedido['estado'], ['RECIBIDO', 'CANCELADO'], true)) { // ERR-09
            $pdo->rollBack();
            setFlash('error', ERRORES['ERR-09']);
            header('Location: validar_mercancia.php');
            exit;
        }

        // Validar datos y costos > 0 (RN-06 / ERR-07)
        $lineas = [];
        for ($i = 0; $i < count($idsIng); $i++) {
            $idI = (int)$idsIng[$i];
            $ac  = $aceptadas[$i] ?? '';
            $re  = $rechazadas[$i] ?? '0';
            $co  = $costos[$i] ?? '';

            if (!is_numeric($ac) || (float)$ac < 0 || !is_numeric($re) || (float)$re < 0 || !is_numeric($co)) {
                $pdo->rollBack();
                setFlash('error', ERRORES['ERR-04']);
                header("Location: validar_mercancia.php?pedido=$idPedido");
                exit;
            }
            if ((float)$co <= 0) { // ERR-07
                $pdo->rollBack();
                setFlash('error', ERRORES['ERR-07']);
                header("Location: validar_mercancia.php?pedido=$idPedido");
                exit;
            }
            $lineas[] = ['id_ingrediente' => $idI, 'aceptada' => (float)$ac, 'rechazada' => (float)$re, 'costo' => (float)$co];
        }

        // 1. Crear recepción validada (RN-01)
        $recStmt = $pdo->prepare("INSERT INTO recepciones_mercancia (id_pedido, id_usuario_validador, observaciones) VALUES (:ped, :usr, :obs)");
        $recStmt->execute([':ped' => $idPedido, ':usr' => $usuario['id_usuario'], ':obs' => $obs]);
        $idRecepcion = (int)$pdo->lastInsertId();

        $detRec = $pdo->prepare("INSERT INTO detalle_recepcion (id_recepcion, id_ingrediente, cantidad_aceptada, cantidad_rechazada, costo_unitario_vigente) VALUES (:rec, :ing, :ac, :re, :co)");
        $movIns = $pdo->prepare("INSERT INTO movimientos_inventario (id_ingrediente, id_usuario, id_recepcion, tipo_movimiento, cantidad, costo_unitario_snapshot, turno) VALUES (:ing, :usr, :rec, 'ENTRADA', :cant, :co, :turno)");
        $ingSel = $pdo->prepare("SELECT existencia_actual, tope_minimo FROM ingredientes WHERE id_ingrediente = :id FOR UPDATE");
        $ingUpd = $pdo->prepare("UPDATE ingredientes SET existencia_actual = :ex, costo_unitario = :co, baja_existencia = :baja WHERE id_ingrediente = :id");

        $turno = obtenerTurnoActual();
        foreach ($lineas as $l) {
            $detRec->execute([':rec' => $idRecepcion, ':ing' => $l['id_ingrediente'], ':ac' => $l['aceptada'], ':re' => $l['rechazada'], ':co' => $l['costo']]);

            $ingSel->execute([':id' => $l['id_ingrediente']]);
            $ingActual = $ingSel->fetch();
            $nuevoStock = (float)$ingActual['existencia_actual'] + $l['aceptada'];
            $baja = ($nuevoStock <= (float)$ingActual['tope_minimo']) ? 1 : 0;

            // Actualizar costo unitario (CU-A1-12) y stock (CU-A1-05)
            $ingUpd->execute([':ex' => $nuevoStock, ':co' => $l['costo'], ':baja' => $baja, ':id' => $l['id_ingrediente']]);

            if ($l['aceptada'] > 0) {
                $movIns->execute([
                    ':ing' => $l['id_ingrediente'], ':usr' => $usuario['id_usuario'], ':rec' => $idRecepcion,
                    ':cant' => $l['aceptada'], ':co' => $l['costo'], ':turno' => $turno
                ]);
            }
        }

        // Marcar pedido como RECIBIDO
        $pdo->prepare("UPDATE pedidos_proveedor SET estado = 'RECIBIDO' WHERE id_pedido = :id")->execute([':id' => $idPedido]);
        registrarBitacora($pdo, $usuario['id_usuario'], 'RECEPCION', 'VALIDAR_MERCANCIA', 'recepciones_mercancia', (string)$idRecepcion, "Validación de pedido PED-$idPedido");
        $pdo->commit();

        setFlash('success', MENSAJES['MSG-11'] . ' ' . MENSAJES['MSG-03']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        setFlash('error', ERRORES['ERR-10']);
    }
    header('Location: validar_mercancia.php');
    exit;
}

$pedidosPendientes = $pdo->query(
    "SELECT p.*, pr.razon_social
     FROM pedidos_proveedor p
     INNER JOIN proveedores pr ON p.id_proveedor = pr.id_proveedor
     WHERE p.estado IN ('PENDIENTE_PROGRAMAR', 'PROGRAMADO')
     ORDER BY p.fecha_emision DESC"
)->fetchAll();

$idSeleccionado = (int)($_GET['pedido'] ?? ($pedidosPendientes[0]['id_pedido'] ?? 0));
$pedidoDetalle = null;
$itemsPedido = [];
if ($idSeleccionado > 0) {
    $st = $pdo->prepare("SELECT p.*, pr.razon_social FROM pedidos_proveedor p INNER JOIN proveedores pr ON p.id_proveedor = pr.id_proveedor WHERE p.id_pedido = :id");
    $st->execute([':id' => $idSeleccionado]);
    $pedidoDetalle = $st->fetch();

    $it = $pdo->prepare(
        "SELECT d.*, i.nombre, i.categoria, i.unidad_medida, i.costo_unitario AS costo_actual
         FROM detalle_pedido_proveedor d
         INNER JOIN ingredientes i ON d.id_ingrediente = i.id_ingrediente
         WHERE d.id_pedido = :id"
    );
    $it->execute([':id' => $idSeleccionado]);
    $itemsPedido = $it->fetchAll();
}

$tituloPagina = 'MK-06 | Validación de Mercancía Recibida y Actualización de Costos';
require_once __DIR__ . '/../../includes/layout_top.php';
?>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label class="form-label fw-bold">Seleccione Pedido Pendiente de Recepción</label>
                <select name="pedido" class="form-select" onchange="this.form.submit()">
                    <?php if (empty($pedidosPendientes)): ?>
                        <option value="">No hay pedidos pendientes de validación</option>
                    <?php endif; ?>
                    <?php foreach ($pedidosPendientes as $pp): ?>
                        <option value="<?= $pp['id_pedido'] ?>" <?= $idSeleccionado === (int)$pp['id_pedido'] ? 'selected' : '' ?>>
                            PED-<?= str_pad((string)$pp['id_pedido'], 3, '0', STR_PAD_LEFT) ?> — <?= e($pp['razon_social']) ?> (Estado: <?= e($pp['estado']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>
</div>

<?php if ($pedidoDetalle && !in_array($pedidoDetalle['estado'], ['RECIBIDO', 'CANCELADO'], true)): ?>
<form method="POST" class="card shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <div>
            <strong>Validación de Mercancía — PED-<?= str_pad((string)$pedidoDetalle['id_pedido'], 3, '0', STR_PAD_LEFT) ?></strong><br>
            <small class="text-muted">Proveedor: <?= e($pedidoDetalle['razon_social']) ?> | Emisión: <?= date('d/m/Y', strtotime($pedidoDetalle['fecha_emision'])) ?></small>
        </div>
        <span class="badge bg-info text-dark"><?= e($pedidoDetalle['estado']) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Ingrediente</th>
                    <th>Cant. Pedida</th>
                    <th>Cant. Aceptada *</th>
                    <th>Cant. Rechazada</th>
                    <th>Costo Anterior</th>
                    <th>Costo Unit. Vigente ($) *</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($itemsPedido as $it): ?>
                <tr>
                    <td>
                        <input type="hidden" name="id_ingrediente[]" value="<?= $it['id_ingrediente'] ?>">
                        <strong><?= e($it['nombre']) ?></strong><br><small class="text-muted"><?= e($it['categoria']) ?></small>
                    </td>
                    <td><?= number_format((float)$it['cantidad_solicitada'], 2) . ' ' . e($it['unidad_medida']) ?></td>
                    <td style="width:150px;"><input type="number" step="0.001" min="0" name="cantidad_aceptada[]" class="form-control" value="<?= (float)$it['cantidad_solicitada'] ?>" required></td>
                    <td style="width:150px;"><input type="number" step="0.001" min="0" name="cantidad_rechazada[]" class="form-control" value="0" required></td>
                    <td>$<?= number_format((float)$it['costo_actual'], 2) ?></td>
                    <td style="width:170px;"><input type="number" step="0.01" min="0.01" name="costo_unitario_vigente[]" class="form-control" value="<?= (float)$it['costo_actual'] ?>" required></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="card-body border-top">
        <div class="mb-3">
            <label class="form-label small fw-bold">Observaciones de recepción física</label>
            <input type="text" name="observaciones" class="form-control" placeholder="Ej. Entrega completa y en buen estado.">
        </div>
        <input type="hidden" name="id_pedido" value="<?= $pedidoDetalle['id_pedido'] ?>">
        <div class="d-flex justify-content-between align-items-center">
            <small class="text-muted"><i class="bi bi-shield-check me-1"></i>Solo las cantidades aceptadas sumarán al stock disponible (RN-01) y actualizarán el costo vigente (RN-06).</small>
            <button type="submit" class="btn btn-success"><i class="bi bi-check-circle me-1"></i>Confirmar Validación y Actualizar Stock</button>
        </div>
    </div>
</form>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/layout_bottom.php'; ?>