<?php
// views/act01_inventario/reportes.php - Vista MK-08 (CU-A1-13: Reportes de Inventario y Mermas, RF-17)
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';
$usuario = requerirRol(['ACT-01']);
$pdo = getPDO();

$fechaInicio   = $_GET['fecha_inicio'] ?? date('Y-m-01');
$fechaFin      = $_GET['fecha_fin'] ?? date('Y-m-d');
$turno         = $_GET['turno'] ?? '';
$idIngrediente = (int)($_GET['id_ingrediente'] ?? 0);

$sql = "SELECT m.*, i.nombre AS ingrediente, i.unidad_medida, u.nombre AS responsable
        FROM movimientos_inventario m
        INNER JOIN ingredientes i ON m.id_ingrediente = i.id_ingrediente
        INNER JOIN usuarios u ON m.id_usuario = u.id_usuario
        WHERE DATE(m.fecha_hora) BETWEEN :fi AND :ff";
$params = [':fi' => $fechaInicio, ':ff' => $fechaFin];

if ($turno !== '') {
    $sql .= " AND m.turno = :turno";
    $params[':turno'] = $turno;
}
if ($idIngrediente > 0) {
    $sql .= " AND m.id_ingrediente = :ing";
    $params[':ing'] = $idIngrediente;
}
$sql .= " ORDER BY m.fecha_hora DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$movimientos = $stmt->fetchAll();

$ingredientesActivos = (int)$pdo->query("SELECT COUNT(*) FROM ingredientes WHERE activo = 1")->fetchColumn();
$productosBaja       = (int)$pdo->query("SELECT COUNT(*) FROM ingredientes WHERE activo = 1 AND existencia_actual <= tope_minimo")->fetchColumn();
$listaIngredientes   = $pdo->query("SELECT id_ingrediente, nombre FROM ingredientes ORDER BY nombre")->fetchAll();

if (isset($_GET['filtrar'])) {
    setFlash('success', MENSAJES['MSG-12']);
}

$tituloPagina = 'MK-08 | Reportes de Inventario y Mermas (CU-A1-13)';
require_once __DIR__ . '/../../includes/layout_top.php';
?>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            <input type="hidden" name="filtrar" value="1">
            <div class="col-md-3">
                <label class="form-label small fw-bold">Fecha Inicio</label>
                <input type="date" name="fecha_inicio" class="form-control" value="<?= e($fechaInicio) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Fecha Fin</label>
                <input type="date" name="fecha_fin" class="form-control" value="<?= e($fechaFin) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Turno</label>
                <select name="turno" class="form-select">
                    <option value="">Todos</option>
                    <option value="MANANA" <?= $turno === 'MANANA' ? 'selected' : '' ?>>Mañana</option>
                    <option value="TARDE" <?= $turno === 'TARDE' ? 'selected' : '' ?>>Tarde</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Ingrediente</label>
                <select name="id_ingrediente" class="form-select">
                    <option value="0">Todos</option>
                    <?php foreach ($listaIngredientes as $li): ?>
                        <option value="<?= $li['id_ingrediente'] ?>" <?= $idIngrediente === (int)$li['id_ingrediente'] ? 'selected' : '' ?>><?= e($li['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel me-1"></i>Generar Reporte</button>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="card shadow-sm"><div class="card-body"><small class="text-muted">Ingredientes Activos</small><h3 class="mb-0"><?= $ingredientesActivos ?></h3></div></div></div>
    <div class="col-md-4"><div class="card shadow-sm"><div class="card-body"><small class="text-muted">Productos en Baja Existencia</small><h3 class="text-danger mb-0"><?= $productosBaja ?></h3></div></div></div>
    <div class="col-md-4"><div class="card shadow-sm"><div class="card-body"><small class="text-muted">Movimientos en Periodo</small><h3 class="text-primary mb-0"><?= count($movimientos) ?></h3></div></div></div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white fw-bold">Detalle de Movimientos y Mermas del Periodo</div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th>Fecha</th>
                    <th>Ingrediente</th>
                    <th>Tipo</th>
                    <th>Cantidad</th>
                    <th>Costo Unit.</th>
                    <th>Turno</th>
                    <th>Motivo / Responsable</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($movimientos as $m): ?>
                <tr>
                    <td><?= date('d/m/Y H:i', strtotime($m['fecha_hora'])) ?></td>
                    <td><?= e($m['ingrediente']) ?></td>
                    <td><span class="badge bg-<?= $m['tipo_movimiento'] === 'ENTRADA' ? 'success' : ($m['tipo_movimiento'] === 'SALIDA' ? 'primary' : 'danger') ?>"><?= e($m['tipo_movimiento']) ?></span></td>
                    <td><?= number_format((float)$m['cantidad'], 2) . ' ' . e($m['unidad_medida']) ?></td>
                    <td>$<?= number_format((float)$m['costo_unitario_snapshot'], 2) ?></td>
                    <td><?= e($m['turno']) ?></td>
                    <td><?= e(($m['motivo_merma'] ?? 'Operación normal') . ' — ' . $m['responsable']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/layout_bottom.php'; ?>