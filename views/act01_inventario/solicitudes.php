<?php
// views/act01_inventario/solicitudes.php - Vista MK-04 (CU-A1-10: Generar Solicitudes de Compra, RF-10, RN-04)
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';
$usuario = requerirRol(['ACT-01']);
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idsIng = $_POST['id_ingrediente'] ?? [];
    $cants  = $_POST['cantidad_sugerida'] ?? [];
    $obs    = trim($_POST['observaciones'] ?? '');

    $itemsValidos = [];
    for ($i = 0; $i < count($idsIng); $i++) {
        $idI = (int)($idsIng[$i] ?? 0);
        $c   = $cants[$i] ?? '';
        if ($idI > 0 && is_numeric($c) && (float)$c > 0) {
            $itemsValidos[] = ['id_ingrediente' => $idI, 'cantidad' => (float)$c];
        }
    }

    if (empty($itemsValidos)) {
        setFlash('error', ERRORES['ERR-04']);
    } else {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO solicitudes_compra (id_usuario_solicitante, estado, observaciones) VALUES (:usr, 'PENDIENTE', :obs)");
            $stmt->execute([':usr' => $usuario['id_usuario'], ':obs' => $obs]);
            $idSol = (int)$pdo->lastInsertId();

            $det = $pdo->prepare("INSERT INTO detalle_solicitud_compra (id_solicitud, id_ingrediente, cantidad_sugerida) VALUES (:sol, :ing, :cant)");
            foreach ($itemsValidos as $it) {
                $det->execute([':sol' => $idSol, ':ing' => $it['id_ingrediente'], ':cant' => $it['cantidad']]);
            }
            registrarBitacora($pdo, $usuario['id_usuario'], 'COMPRAS', 'CREAR_SOLICITUD', 'solicitudes_compra', (string)$idSol, "Solicitud interna SOL-$idSol generada");
            $pdo->commit();
            setFlash('success', MENSAJES['MSG-08']);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            setFlash('error', ERRORES['ERR-10']);
        }
    }
    header('Location: solicitudes.php');
    exit;
}

$bajos = $pdo->query("SELECT * FROM ingredientes WHERE activo = 1 AND existencia_actual <= tope_minimo ORDER BY nombre")->fetchAll();
$todos = $pdo->query("SELECT * FROM ingredientes WHERE activo = 1 ORDER BY nombre")->fetchAll();
$historial = $pdo->query(
    "SELECT s.*, GROUP_CONCAT(CONCAT(i.nombre, ' (', ROUND(d.cantidad_sugerida,2), ' ', i.unidad_medida, ')') SEPARATOR ', ') AS resumen
     FROM solicitudes_compra s
     INNER JOIN detalle_solicitud_compra d ON s.id_solicitud = d.id_solicitud
     INNER JOIN ingredientes i ON d.id_ingrediente = i.id_ingrediente
     GROUP BY s.id_solicitud ORDER BY s.fecha_creacion DESC"
)->fetchAll();

$tituloPagina = 'MK-04 | Generar Solicitudes Internas de Compra (CU-A1-10)';
require_once __DIR__ . '/../../includes/layout_top.php';
?>

<div class="alert alert-info py-2">
    <i class="bi bi-info-circle me-1"></i><strong>Regla RN-04:</strong> Las solicitudes internas se envían al Supervisor de Cocina para su revisión y emisión formal hacia el proveedor.
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Nueva Solicitud de Compra</div>
            <div class="card-body">
                <form method="POST">
                    <div id="contenedorItems">
                        <?php if (!empty($bajos)): ?>
                            <?php foreach ($bajos as $b): ?>
                            <div class="row g-2 mb-2 align-items-center">
                                <div class="col-7">
                                    <select name="id_ingrediente[]" class="form-select" required>
                                        <?php foreach ($todos as $t): ?>
                                            <option value="<?= $t['id_ingrediente'] ?>" <?= $t['id_ingrediente'] === $b['id_ingrediente'] ? 'selected' : '' ?>>
                                                <?= e($t['nombre']) ?> (Stock: <?= (float)$t['existencia_actual'] ?> / Mín: <?= (float)$t['tope_minimo'] ?> <?= e($t['unidad_medida']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-4">
                                    <input type="number" step="0.001" min="0.001" name="cantidad_sugerida[]" class="form-control" placeholder="Cant. sugerida" value="<?= max(1, (float)$b['tope_minimo'] * 2 - (float)$b['existencia_actual']) ?>" required>
                                </div>
                                <div class="col-1">
                                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="this.closest('.row').remove()">&times;</button>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="row g-2 mb-2 align-items-center">
                                <div class="col-7">
                                    <select name="id_ingrediente[]" class="form-select" required>
                                        <option value="">Seleccione ingrediente...</option>
                                        <?php foreach ($todos as $t): ?>
                                            <option value="<?= $t['id_ingrediente'] ?>"><?= e($t['nombre']) ?> (<?= e($t['unidad_medida']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-4">
                                    <input type="number" step="0.001" min="0.001" name="cantidad_sugerida[]" class="form-control" placeholder="Cantidad" required>
                                </div>
                                <div class="col-1"></div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm mb-3" onclick="agregarFila()">+ Agregar ingrediente</button>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Observaciones para el Supervisor</label>
                        <textarea name="observaciones" class="form-control" rows="2" placeholder="Ej. Reabastecimiento urgente para turno mañana..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-send-check me-1"></i>Enviar Solicitud de Compra</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Solicitudes Enviadas</div>
            <div class="list-group list-group-flush">
                <?php foreach ($historial as $h): ?>
                <div class="list-group-item">
                    <div class="d-flex justify-content-between">
                        <strong>SOL-<?= str_pad((string)$h['id_solicitud'], 3, '0', STR_PAD_LEFT) ?></strong>
                        <span class="badge bg-<?= $h['estado'] === 'PENDIENTE' ? 'warning text-dark' : ($h['estado'] === 'ATENDIDA' ? 'success' : 'secondary') ?>">
                            <?= e($h['estado']) ?>
                        </span>
                    </div>
                    <div class="small mt-1"><?= e($h['resumen']) ?></div>
                    <small class="text-muted"><?= date('d/m/Y H:i', strtotime($h['fecha_creacion'])) ?></small>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<script>
function agregarFila() {
    const cont = document.getElementById('contenedorItems');
    const row = document.createElement('div');
    row.className = 'row g-2 mb-2 align-items-center';
    row.innerHTML = `
        <div class="col-7">
            <select name="id_ingrediente[]" class="form-select" required>
                <option value="">Seleccione ingrediente...</option>
                <?php foreach ($todos as $t): ?>
                    <option value="<?= $t['id_ingrediente'] ?>"><?= e($t['nombre']) ?> (<?= e($t['unidad_medida']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-4">
            <input type="number" step="0.001" min="0.001" name="cantidad_sugerida[]" class="form-control" placeholder="Cantidad" required>
        </div>
        <div class="col-1">
            <button type="button" class="btn btn-outline-danger btn-sm" onclick="this.closest('.row').remove()">&times;</button>
        </div>`;
    cont.appendChild(row);
}
</script>

<?php require_once __DIR__ . '/../../includes/layout_bottom.php'; ?>