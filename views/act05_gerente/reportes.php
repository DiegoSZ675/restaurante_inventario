<?php
// views/act05_gerente/reportes.php - Vista MK-08 Gerencial (CU-A5-01: Reportes Consolidados, RF-17)
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';
$usuario = requerirRol(['ACT-05']);
$pdo = getPDO();

$fechaInicio = $_GET['fecha_inicio'] ?? date('Y-m-01');
$fechaFin    = $_GET['fecha_fin'] ?? date('Y-m-d');
$turno       = $_GET['turno'] ?? '';
$categoria   = $_GET['categoria'] ?? '';

if (isset($_GET['filtrar'])) {
    setFlash('success', MENSAJES['MSG-12']);
}

// Indicadores ejecutivos globales
$valorInventario = (float)$pdo->query("SELECT COALESCE(SUM(existencia_actual * costo_unitario), 0) FROM ingredientes WHERE activo = 1")->fetchColumn();
$productosBaja   = (int)$pdo->query("SELECT COUNT(*) FROM ingredientes WHERE activo = 1 AND existencia_actual <= tope_minimo")->fetchColumn();

// Movimientos filtrados para costos de consumo y merma
$sqlMov = "SELECT m.*, i.nombre AS ingrediente, i.categoria, i.unidad_medida, u.nombre AS responsable
           FROM movimientos_inventario m
           INNER JOIN ingredientes i ON m.id_ingrediente = i.id_ingrediente
           INNER JOIN usuarios u ON m.id_usuario = u.id_usuario
           WHERE DATE(m.fecha_hora) BETWEEN :fi AND :ff";
$params = [':fi' => $fechaInicio, ':ff' => $fechaFin];

if ($turno !== '') {
    $sqlMov .= " AND m.turno = :turno";
    $params[':turno'] = $turno;
}
if ($categoria !== '') {
    $sqlMov .= " AND i.categoria = :cat";
    $params[':cat'] = $categoria;
}
$sqlMov .= " ORDER BY m.fecha_hora DESC";
$stmt = $pdo->prepare($sqlMov);
$stmt->execute($params);
$movimientos = $stmt->fetchAll();

$costoSalidas = 0.0;
$costoMermas  = 0.0;
$mermasPorMotivo = ['CADUCIDAD' => 0.0, 'DESCOMPOSICION' => 0.0, 'ACCIDENTE' => 0.0, 'DESPERDICIO' => 0.0];

foreach ($movimientos as $m) {
    $importe = (float)$m['cantidad'] * (float)$m['costo_unitario_snapshot'];
    if ($m['tipo_movimiento'] === 'SALIDA') {
        $costoSalidas += $importe;
    } elseif ($m['tipo_movimiento'] === 'MERMA') {
        $costoMermas += $importe;
        $mot = $m['motivo_merma'] ?? 'DESPERDICIO';
        $mermasPorMotivo[$mot] = ($mermasPorMotivo[$mot] ?? 0.0) + $importe;
    }
}

$categorias = $pdo->query("SELECT DISTINCT categoria FROM ingredientes ORDER BY categoria")->fetchAll(PDO::FETCH_COLUMN);

$tituloPagina = 'MK-08 | Reportes Ejecutivos Consolidados de Inventario y Mermas (Gerencia)';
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
                <label class="form-label small fw-bold">Categoría</label>
                <select name="categoria" class="form-select">
                    <option value="">Todas</option>
                    <?php foreach ($categorias as $c): ?>
                        <option value="<?= e($c) ?>" <?= $categoria === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel me-1"></i>Filtrar</button>
                <button type="button" class="btn btn-outline-secondary" onclick="window.print()" title="Imprimir / Guardar PDF"><i class="bi bi-printer"></i></button>
            </div>
        </form>
    </div>
</div>

<!-- Tarjetas KPI Gerenciales -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card shadow-sm border-start border-primary border-4">
            <div class="card-body">
                <small class="text-muted">Valorización Total Almacén</small>
                <h4 class="mb-0">$<?= number_format($valorInventario, 2) ?></h4>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-start border-success border-4">
            <div class="card-body">
                <small class="text-muted">Consumo Cocina (Periodo)</small>
                <h4 class="text-success mb-0">$<?= number_format($costoSalidas, 2) ?></h4>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-start border-danger border-4">
            <div class="card-body">
                <small class="text-muted">Pérdida por Mermas (Periodo)</small>
                <h4 class="text-danger mb-0">$<?= number_format($costoMermas, 2) ?></h4>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-start border-warning border-4">
            <div class="card-body">
                <small class="text-muted">Insumos en Baja Existencia</small>
                <h4 class="text-warning mb-0"><?= $productosBaja ?></h4>
            </div>
        </div>
    </div>
</div>

<!-- Desglose de Mermas por Motivo -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold">Impacto Económico de Mermas por Motivo</div>
    <div class="card-body">
        <div class="row text-center">
            <?php foreach ($mermasPorMotivo as $motivo => $monto): ?>
            <div class="col-md-3">
                <div class="border rounded p-2">
                    <small class="text-muted d-block"><?= e($motivo) ?></small>
                    <strong class="text-danger">$<?= number_format($monto, 2) ?></strong>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Tabla Detallada de Movimientos -->
<div class="card shadow-sm">
    <div class="card-header bg-white fw-bold">Trazabilidad de Movimientos Valorizados</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Fecha y Hora</th>
                    <th>Ingrediente</th>
                    <th>Categoría</th>
                    <th>Tipo</th>
                    <th>Cantidad</th>
                    <th>Costo Unit.</th>
                    <th>Importe Total</th>
                    <th>Turno / Responsable</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($movimientos)): ?>
                <tr><td colspan="8" class="text-center text-muted py-3">Sin movimientos en el rango seleccionado.</td></tr>
            <?php endif; ?>
            <?php foreach ($movimientos as $m):
                $totalLinea = (float)$m['cantidad'] * (float)$m['costo_unitario_snapshot'];
            ?>
                <tr>
                    <td><?= date('d/m/Y H:i', strtotime($m['fecha_hora'])) ?></td>
                    <td class="fw-semibold"><?= e($m['ingrediente']) ?></td>
                    <td><?= e($m['categoria']) ?></td>
                    <td><span class="badge bg-<?= $m['tipo_movimiento'] === 'ENTRADA' ? 'success' : ($m['tipo_movimiento'] === 'SALIDA' ? 'primary' : 'danger') ?>"><?= e($m['tipo_movimiento']) ?></span></td>
                    <td><?= number_format((float)$m['cantidad'], 2) . ' ' . e($m['unidad_medida']) ?></td>
                    <td>$<?= number_format((float)$m['costo_unitario_snapshot'], 2) ?></td>
                    <td class="fw-bold">$<?= number_format($totalLinea, 2) ?></td>
                    <td><small><?= e($m['turno']) ?> — <?= e($m['responsable']) ?></small></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/layout_bottom.php'; ?>
