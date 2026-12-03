<?php
// views/act04_supervisor/emitir_pedido.php - Vista MK-04 (CU-A4-01: Emitir Pedidos a Proveedores, RF-11, RN-04)
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';
$usuario = requerirRol(['ACT-04']);
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    try {
        if ($accion === 'rechazar_solicitud') {
            $idSol = (int)($_POST['id_solicitud'] ?? 0);
            if ($idSol > 0) {
                $pdo->beginTransaction();
                $upd = $pdo->prepare("UPDATE solicitudes_compra SET estado = 'RECHAZADA', id_usuario_revisor = :rev WHERE id_solicitud = :id AND estado = 'PENDIENTE'");
                $upd->execute([':rev' => $usuario['id_usuario'], ':id' => $idSol]);
                registrarBitacora($pdo, $usuario['id_usuario'], 'SUPERVISION', 'RECHAZAR_SOLICITUD', 'solicitudes_compra', (string)$idSol, "Solicitud SOL-$idSol rechazada");
                $pdo->commit();
                setFlash('warning', "Solicitud SOL-$idSol marcada como rechazada.");
            }
        } elseif ($accion === 'emitir_pedido') { // CU-A4-01
            $idProveedor = (int)($_POST['id_proveedor'] ?? 0);
            $idSolicitud = !empty($_POST['id_solicitud']) ? (int)$_POST['id_solicitud'] : null;
            $idsIng      = $_POST['id_ingrediente'] ?? [];
            $cants       = $_POST['cantidad_solicitada'] ?? [];
            $costos      = $_POST['costo_unitario_pactado'] ?? [];

            $items = [];
            for ($i = 0; $i < count($idsIng); $i++) {
                $idI = (int)($idsIng[$i] ?? 0);
                $ca  = $cants[$i] ?? '';
                $co  = $costos[$i] ?? '';
                if ($idI > 0 && is_numeric($ca) && (float)$ca > 0 && is_numeric($co) && (float)$co > 0) {
                    $items[] = ['id_ingrediente' => $idI, 'cantidad' => (float)$ca, 'costo' => (float)$co];
                }
            }

            if ($idProveedor <= 0 || empty($items)) {
                setFlash('error', ERRORES['ERR-04']);
            } else {
                $pdo->beginTransaction();
                $insPed = $pdo->prepare(
                    "INSERT INTO pedidos_proveedor (id_proveedor, id_usuario_emisor, id_solicitud, estado)
                     VALUES (:prov, :emisor, :sol, 'PENDIENTE_PROGRAMAR')"
                );
                $insPed->execute([':prov' => $idProveedor, ':emisor' => $usuario['id_usuario'], ':sol' => $idSolicitud]);
                $idPedido = (int)$pdo->lastInsertId();

                $insDet = $pdo->prepare(
                    "INSERT INTO detalle_pedido_proveedor (id_pedido, id_ingrediente, cantidad_solicitada, costo_unitario_pactado)
                     VALUES (:ped, :ing, :cant, :costo)"
                );
                foreach ($items as $it) {
                    $insDet->execute([
                        ':ped'   => $idPedido,
                        ':ing'   => $it['id_ingrediente'],
                        ':cant'  => $it['cantidad'],
                        ':costo' => $it['costo'],
                    ]);
                }

                if ($idSolicitud !== null) {
                    $updSol = $pdo->prepare("UPDATE solicitudes_compra SET estado = 'ATENDIDA', id_usuario_revisor = :rev WHERE id_solicitud = :sol");
                    $updSol->execute([':rev' => $usuario['id_usuario'], ':sol' => $idSolicitud]);
                }

                registrarBitacora($pdo, $usuario['id_usuario'], 'SUPERVISION', 'EMITIR_PEDIDO', 'pedidos_proveedor', (string)$idPedido, "Pedido PED-$idPedido emitido al proveedor #$idProveedor");
                $pdo->commit();
                setFlash('success', MENSAJES['MSG-09']);
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        setFlash('error', ERRORES['ERR-10']);
    }
    header('Location: emitir_pedido.php');
    exit;
}

// Precargar datos si se selecciona atender una solicitud interna
$idSolCargar = (int)($_GET['atender_solicitud'] ?? 0);
$itemsPrecargados = [];
if ($idSolCargar > 0) {
    $stPre = $pdo->prepare(
        "SELECT d.id_ingrediente, d.cantidad_sugerida, i.costo_unitario
         FROM detalle_solicitud_compra d
         INNER JOIN ingredientes i ON d.id_ingrediente = i.id_ingrediente
         WHERE d.id_solicitud = :sol"
    );
    $stPre->execute([':sol' => $idSolCargar]);
    $itemsPrecargados = $stPre->fetchAll();
}

$solicitudesPendientes = $pdo->query(
    "SELECT s.*, u.nombre AS solicitante,
            GROUP_CONCAT(CONCAT(i.nombre, ' (', ROUND(d.cantidad_sugerida,2), ' ', i.unidad_medida, ')') SEPARATOR ', ') AS detalle
     FROM solicitudes_compra s
     INNER JOIN usuarios u ON s.id_usuario_solicitante = u.id_usuario
     INNER JOIN detalle_solicitud_compra d ON s.id_solicitud = d.id_solicitud
     INNER JOIN ingredientes i ON d.id_ingrediente = i.id_ingrediente
     WHERE s.estado = 'PENDIENTE'
     GROUP BY s.id_solicitud ORDER BY s.fecha_creacion ASC"
)->fetchAll();

$proveedores  = $pdo->query("SELECT * FROM proveedores WHERE activo = 1 ORDER BY razon_social")->fetchAll();
$ingredientes = $pdo->query("SELECT * FROM ingredientes WHERE activo = 1 ORDER BY nombre")->fetchAll();
$pedidosEmitidos = $pdo->query(
    "SELECT p.*, pr.razon_social,
            GROUP_CONCAT(CONCAT(i.nombre, ' (', ROUND(d.cantidad_solicitada,2), ' ', i.unidad_medida, ')') SEPARATOR ', ') AS productos
     FROM pedidos_proveedor p
     INNER JOIN proveedores pr ON p.id_proveedor = pr.id_proveedor
     INNER JOIN detalle_pedido_proveedor d ON p.id_pedido = d.id_pedido
     INNER JOIN ingredientes i ON d.id_ingrediente = i.id_ingrediente
     GROUP BY p.id_pedido ORDER BY p.fecha_emision DESC LIMIT 10"
)->fetchAll();

$tituloPagina = 'MK-04 | Revisión de Solicitudes y Emisión de Pedidos a Proveedores';
require_once __DIR__ . '/../../includes/layout_top.php';
?>

<!-- Solicitudes internas pendientes de ACT-01 -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold">Solicitudes Internas Pendientes (Enviadas por Encargado de Inventario)</div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Folio</th>
                    <th>Solicitante</th>
                    <th>Insumos Sugeridos</th>
                    <th>Observaciones</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($solicitudesPendientes)): ?>
                <tr><td colspan="5" class="text-center text-muted py-3">No hay solicitudes pendientes de revisión.</td></tr>
            <?php endif; ?>
            <?php foreach ($solicitudesPendientes as $sp): ?>
                <tr>
                    <td class="fw-bold">SOL-<?= str_pad((string)$sp['id_solicitud'], 3, '0', STR_PAD_LEFT) ?></td>
                    <td><?= e($sp['solicitante']) ?><br><small class="text-muted"><?= date('d/m/Y H:i', strtotime($sp['fecha_creacion'])) ?></small></td>
                    <td><?= e($sp['detalle']) ?></td>
                    <td><small><?= e($sp['observaciones'] ?: 'Sin observaciones') ?></small></td>
                    <td class="text-nowrap">
                        <a href="emitir_pedido.php?atender_solicitud=<?= $sp['id_solicitud'] ?>" class="btn btn-sm btn-primary">Cargar en Pedido</a>
                        <form method="POST" class="d-inline" onsubmit="return confirm('¿Rechazar esta solicitud interna?');">
                            <input type="hidden" name="accion" value="rechazar_solicitud">
                            <input type="hidden" name="id_solicitud" value="<?= $sp['id_solicitud'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Rechazar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Formulario de Emisión Formal de Pedido (CU-A4-01) -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold d-flex justify-content-between">
        <span>Emitir Orden de Pedido a Proveedor (CU-A4-01)</span>
        <?php if ($idSolCargar > 0): ?>
            <span class="badge bg-info text-dark">Atendiendo Solicitud SOL-<?= str_pad((string)$idSolCargar, 3, '0', STR_PAD_LEFT) ?></span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="POST">
            <input type="hidden" name="accion" value="emitir_pedido">
            <?php if ($idSolCargar > 0): ?>
                <input type="hidden" name="id_solicitud" value="<?= $idSolCargar ?>">
            <?php endif; ?>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Proveedor Asignado *</label>
                    <select name="id_proveedor" class="form-select" required>
                        <option value="">Seleccione proveedor...</option>
                        <?php foreach ($proveedores as $pr): ?>
                            <option value="<?= $pr['id_proveedor'] ?>"><?= e($pr['razon_social']) ?> (<?= e($pr['correo_contacto']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div id="filasPedido">
                <?php if (!empty($itemsPrecargados)): ?>
                    <?php foreach ($itemsPrecargados as $ip): ?>
                    <div class="row g-2 mb-2 align-items-center">
                        <div class="col-md-5">
                            <select name="id_ingrediente[]" class="form-select" required>
                                <?php foreach ($ingredientes as $ing): ?>
                                    <option value="<?= $ing['id_ingrediente'] ?>" <?= (int)$ing['id_ingrediente'] === (int)$ip['id_ingrediente'] ? 'selected' : '' ?>>
                                        <?= e($ing['nombre']) ?> (<?= e($ing['unidad_medida']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="0.001" min="0.001" name="cantidad_solicitada[]" class="form-control" value="<?= (float)$ip['cantidad_sugerida'] ?>" placeholder="Cantidad" required>
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="0.01" min="0.01" name="costo_unitario_pactado[]" class="form-control" value="<?= (float)$ip['costo_unitario'] ?>" placeholder="Costo pactado ($)" required>
                        </div>
                        <div class="col-md-1">
                            <button type="button" class="btn btn-outline-danger btn-sm" onclick="this.closest('.row').remove()">&times;</button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="row g-2 mb-2 align-items-center">
                        <div class="col-md-5">
                            <select name="id_ingrediente[]" class="form-select" required>
                                <option value="">Seleccione ingrediente...</option>
                                <?php foreach ($ingredientes as $ing): ?>
                                    <option value="<?= $ing['id_ingrediente'] ?>"><?= e($ing['nombre']) ?> (<?= e($ing['unidad_medida']) ?> — Ref: $<?= number_format((float)$ing['costo_unitario'], 2) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="0.001" min="0.001" name="cantidad_solicitada[]" class="form-control" placeholder="Cantidad requerida" required>
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="0.01" min="0.01" name="costo_unitario_pactado[]" class="form-control" placeholder="Costo unitario ($)" required>
                        </div>
                        <div class="col-md-1"></div>
                    </div>
                <?php endif; ?>
            </div>

            <button type="button" class="btn btn-outline-secondary btn-sm mb-3" onclick="agregarLineaPedido()">+ Agregar otro ingrediente</button>
            <div>
                <button type="submit" class="btn btn-success"><i class="bi bi-send-check me-1"></i>Emitir Pedido Formal al Proveedor</button>
            </div>
        </form>
    </div>
</div>

<!-- Historial de Pedidos Emitidos -->
<div class="card shadow-sm">
    <div class="card-header bg-white fw-bold">Últimos Pedidos Emitidos</div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th>Folio</th>
                    <th>Proveedor</th>
                    <th>Productos</th>
                    <th>Emisión</th>
                    <th>Entrega Estimada</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($pedidosEmitidos as $pe): ?>
                <tr>
                    <td class="fw-bold">PED-<?= str_pad((string)$pe['id_pedido'], 3, '0', STR_PAD_LEFT) ?></td>
                    <td><?= e($pe['razon_social']) ?></td>
                    <td><?= e($pe['productos']) ?></td>
                    <td><?= date('d/m/Y', strtotime($pe['fecha_emision'])) ?></td>
                    <td><?= e($pe['fecha_estimada_entrega'] ?? 'Pendiente') ?></td>
                    <td><span class="badge bg-<?= $pe['estado'] === 'RECIBIDO' ? 'success' : ($pe['estado'] === 'PROGRAMADO' ? 'primary' : 'warning text-dark') ?>"><?= e($pe['estado']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function agregarLineaPedido() {
    const cont = document.getElementById('filasPedido');
    const row = document.createElement('div');
    row.className = 'row g-2 mb-2 align-items-center';
    row.innerHTML = `
        <div class="col-md-5">
            <select name="id_ingrediente[]" class="form-select" required>
                <option value="">Seleccione ingrediente...</option>
                <?php foreach ($ingredientes as $ing): ?>
                    <option value="<?= $ing['id_ingrediente'] ?>"><?= e($ing['nombre']) ?> (<?= e($ing['unidad_medida']) ?> — Ref: $<?= number_format((float)$ing['costo_unitario'], 2) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <input type="number" step="0.001" min="0.001" name="cantidad_solicitada[]" class="form-control" placeholder="Cantidad requerida" required>
        </div>
        <div class="col-md-3">
            <input type="number" step="0.01" min="0.01" name="costo_unitario_pactado[]" class="form-control" placeholder="Costo unitario ($)" required>
        </div>
        <div class="col-md-1">
            <button type="button" class="btn btn-outline-danger btn-sm" onclick="this.closest('.row').remove()">&times;</button>
        </div>`;
    cont.appendChild(row);
}
</script>

<?php require_once __DIR__ . '/../../includes/layout_bottom.php'; ?>
