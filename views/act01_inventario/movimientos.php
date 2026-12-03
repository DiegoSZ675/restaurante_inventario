<?php
// views/act01_inventario/movimientos.php - Vista MK-03 (RF-06, RF-07, RN-02, RN-03, RNF-01)
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';
$usuario = requerirRol(['ACT-01']);
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipo          = $_POST['tipo_movimiento'] ?? ''; // SALIDA o MERMA
    $idIngrediente = (int)($_POST['id_ingrediente'] ?? 0);
    $cantidad      = $_POST['cantidad'] ?? '';
    $turno         = $_POST['turno'] ?? obtenerTurnoActual();
    $motivoMerma   = $_POST['motivo_merma'] ?? null;

    if (!in_array($tipo, ['SALIDA', 'MERMA'], true) || $idIngrediente <= 0 || !is_numeric($cantidad) || (float)$cantidad <= 0 || ($tipo === 'MERMA' && empty($motivoMerma))) {
        setFlash('error', ERRORES['ERR-04']);
    } else {
        try {
            $pdo->beginTransaction(); // RNF-01 Atomicidad
            $stmt = $pdo->prepare("SELECT nombre, existencia_actual, tope_minimo, costo_unitario FROM ingredientes WHERE id_ingrediente = :id FOR UPDATE");
            $stmt->execute([':id' => $idIngrediente]);
            $ing = $stmt->fetch();

            if (!$ing) {
                $pdo->rollBack();
                setFlash('error', ERRORES['ERR-10']);
            } elseif ((float)$cantidad > (float)$ing['existencia_actual']) { // RN-03
                $pdo->rollBack();
                setFlash('error', $tipo === 'SALIDA' ? ERRORES['ERR-05'] : ERRORES['ERR-06']);
            } else {
                $nuevoStock = (float)$ing['existencia_actual'] - (float)$cantidad;
                $baja = ($nuevoStock <= (float)$ing['tope_minimo']) ? 1 : 0; // RN-02

                $upd = $pdo->prepare("UPDATE ingredientes SET existencia_actual = :s, baja_existencia = :b WHERE id_ingrediente = :id");
                $upd->execute([':s' => $nuevoStock, ':b' => $baja, ':id' => $idIngrediente]);

                $ins = $pdo->prepare(
                    "INSERT INTO movimientos_inventario (id_ingrediente, id_usuario, tipo_movimiento, cantidad, costo_unitario_snapshot, turno, motivo_merma)
                     VALUES (:ing, :usr, :tipo, :cant, :costo, :turno, :motivo)"
                );
                $ins->execute([
                    ':ing'    => $idIngrediente,
                    ':usr'    => $usuario['id_usuario'],
                    ':tipo'   => $tipo,
                    ':cant'   => (float)$cantidad,
                    ':costo'  => (float)$ing['costo_unitario'],
                    ':turno'  => $turno,
                    ':motivo' => $tipo === 'MERMA' ? $motivoMerma : null,
                ]);
                $idMov = $pdo->lastInsertId();
                registrarBitacora($pdo, $usuario['id_usuario'], 'INVENTARIO', "REGISTRO_$tipo", 'movimientos_inventario', $idMov, "$tipo de $cantidad en {$ing['nombre']}");
                $pdo->commit();

                setFlash('success', $tipo === 'SALIDA' ? MENSAJES['MSG-04'] : MENSAJES['MSG-05']);
                if ($baja === 1) setFlash('warning', MENSAJES['MSG-07']);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            setFlash('error', ERRORES['ERR-10']);
        }
    }
    header('Location: movimientos.php');
    exit;
}

$ingredientes = $pdo->query("SELECT id_ingrediente, nombre, unidad_medida, existencia_actual FROM ingredientes WHERE activo = 1 ORDER BY nombre")->fetchAll();
$recientes = $pdo->query(
    "SELECT m.*, i.nombre AS ingrediente, i.unidad_medida
     FROM movimientos_inventario m
     INNER JOIN ingredientes i ON m.id_ingrediente = i.id_ingrediente
     ORDER BY m.fecha_hora DESC LIMIT 12"
)->fetchAll();

$tituloPagina = 'MK-03 | Registro de Movimientos de Almacén (Salidas y Mermas)';
require_once __DIR__ . '/../../includes/layout_top.php';
?>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <ul class="nav nav-tabs card-header-tabs" role="tablist">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabSalida" type="button">Salida a Cocina (CU-A1-06)</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMerma" type="button">Registro de Merma (CU-A1-07)</button></li>
        </ul>
    </div>
    <div class="card-body tab-content">
        <!-- Tab Salida a Cocina -->
        <div class="tab-pane fade show active" id="tabSalida">
            <form method="POST" class="row g-3">
                <input type="hidden" name="tipo_movimiento" value="SALIDA">
                <div class="col-md-5">
                    <label class="form-label fw-semibold">Ingrediente *</label>
                    <select name="id_ingrediente" class="form-select" required>
                        <option value="">Seleccione ingrediente...</option>
                        <?php foreach ($ingredientes as $ing): ?>
                            <option value="<?= $ing['id_ingrediente'] ?>">
                                <?= e($ing['nombre']) ?> (Stock: <?= number_format((float)$ing['existencia_actual'], 2) . ' ' . e($ing['unidad_medida']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Cantidad a despachar *</label>
                    <input type="number" step="0.001" min="0.001" name="cantidad" class="form-control" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Turno operativo *</label>
                    <select name="turno" class="form-select">
                        <option value="MANANA" <?= obtenerTurnoActual() === 'MANANA' ? 'selected' : '' ?>>Mañana (08:00 - 15:00)</option>
                        <option value="TARDE" <?= obtenerTurnoActual() === 'TARDE' ? 'selected' : '' ?>>Tarde (15:00 - 22:00)</option>
                    </select>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-box-arrow-up-right me-1"></i>Registrar Salida a Cocina</button>
                </div>
            </form>
        </div>

        <!-- Tab Registro de Merma -->
        <div class="tab-pane fade" id="tabMerma">
            <form method="POST" class="row g-3">
                <input type="hidden" name="tipo_movimiento" value="MERMA">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Ingrediente *</label>
                    <select name="id_ingrediente" class="form-select" required>
                        <option value="">Seleccione ingrediente...</option>
                        <?php foreach ($ingredientes as $ing): ?>
                            <option value="<?= $ing['id_ingrediente'] ?>">
                                <?= e($ing['nombre']) ?> (Stock: <?= number_format((float)$ing['existencia_actual'], 2) . ' ' . e($ing['unidad_medida']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold">Cantidad merma *</label>
                    <input type="number" step="0.001" min="0.001" name="cantidad" class="form-control" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Motivo de merma *</label>
                    <select name="motivo_merma" class="form-select" required>
                        <option value="CADUCIDAD">Caducidad</option>
                        <option value="DESCOMPOSICION">Descomposición</option>
                        <option value="ACCIDENTE">Accidente</option>
                        <option value="DESPERDICIO">Desperdicio operativo</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Turno operativo *</label>
                    <select name="turno" class="form-select">
                        <option value="MANANA" <?= obtenerTurnoActual() === 'MANANA' ? 'selected' : '' ?>>Mañana (08:00 - 15:00)</option>
                        <option value="TARDE" <?= obtenerTurnoActual() === 'TARDE' ? 'selected' : '' ?>>Tarde (15:00 - 22:00)</option>
                    </select>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-danger"><i class="bi bi-trash3 me-1"></i>Registrar Merma</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white fw-bold">Movimientos Recientes</div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th>Fecha y Hora</th>
                    <th>Tipo</th>
                    <th>Ingrediente</th>
                    <th>Cantidad</th>
                    <th>Turno / Motivo</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recientes as $mov): ?>
                <tr>
                    <td><?= date('d/m/Y H:i', strtotime($mov['fecha_hora'])) ?></td>
                    <td>
                        <?php if ($mov['tipo_movimiento'] === 'ENTRADA'): ?>
                            <span class="badge bg-success">Entrada</span>
                        <?php elseif ($mov['tipo_movimiento'] === 'SALIDA'): ?>
                            <span class="badge bg-primary">Salida a Cocina</span>
                        <?php else: ?>
                            <span class="badge bg-danger">Merma</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e($mov['ingrediente']) ?></td>
                    <td><?= number_format((float)$mov['cantidad'], 2) . ' ' . e($mov['unidad_medida']) ?></td>
                    <td><?= e($mov['turno']) . ($mov['motivo_merma'] ? ' / ' . e($mov['motivo_merma']) : ' / Cocina') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/layout_bottom.php'; ?>