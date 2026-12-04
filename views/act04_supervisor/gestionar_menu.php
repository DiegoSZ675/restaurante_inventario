<?php
// views/act04_supervisor/gestionar_menu.php - Vista MK-07 (CU-A4-02: Autorizar Cambios y Gestionar Menú, RF-16, RN-05)
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';
$usuario = requerirRol(['ACT-04']);
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    try {
        if ($accion === 'resolver_propuesta') {
            $idProp   = (int)($_POST['id_propuesta'] ?? 0);
            $decision = $_POST['decision'] ?? ''; // AUTORIZADA o RECHAZADA
            if ($idProp > 0 && in_array($decision, ['AUTORIZADA', 'RECHAZADA'], true)) {
                $pdo->beginTransaction();
                $upd = $pdo->prepare(
                    "UPDATE propuestas_menu
                     SET estado = :est, id_usuario_supervisor = :sup, fecha_resolucion = NOW()
                     WHERE id_propuesta = :id AND estado = 'PENDIENTE'"
                );
                $upd->execute([':est' => $decision, ':sup' => $usuario['id_usuario'], ':id' => $idProp]);
                registrarBitacora($pdo, $usuario['id_usuario'], 'SUPERVISION', "PROPUESTA_$decision", 'propuestas_menu', (string)$idProp, "Propuesta #$idProp marcada como $decision");
                $pdo->commit();
                setFlash('success', "Propuesta de menú #$idProp marcada como $decision correctamente.");
            }
        } elseif ($accion === 'crear_platillo') {
            $tiempo  = $_POST['tiempo_comida'] ?? '';
            $nombre  = trim($_POST['nombre_platillo'] ?? '');
            $desc    = trim($_POST['descripcion'] ?? '');
            $precio  = $_POST['precio_general'] ?? '';

            if (!in_array($tiempo, ['DESAYUNO', 'COMIDA', 'CENA'], true) || $nombre === '' || !is_numeric($precio) || (float)$precio <= 0) {
                setFlash('error', ERRORES['ERR-04']);
            } else {
                $pdo->beginTransaction();
                $ins = $pdo->prepare(
                    "INSERT INTO menus (id_usuario_supervisor, tiempo_comida, nombre_platillo, descripcion, precio_general, activo)
                     VALUES (:sup, :tiempo, :nombre, :desc, :precio, 1)"
                );
                $ins->execute([
                    ':sup'    => $usuario['id_usuario'],
                    ':tiempo' => $tiempo,
                    ':nombre' => $nombre,
                    ':desc'   => $desc,
                    ':precio' => (float)$precio,
                ]);
                $idMenu = $pdo->lastInsertId();
                registrarBitacora($pdo, $usuario['id_usuario'], 'SUPERVISION', 'ALTA_PLATILLO_MENU', 'menus', $idMenu, "Platillo publicado ($tiempo): $nombre");
                $pdo->commit();
                setFlash('success', "Platillo '$nombre' publicado en el menú vigente.");
            }
        } elseif ($accion === 'alternar_platillo') {
            $idMenu = (int)($_POST['id_menu'] ?? 0);
            if ($idMenu > 0) {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE menus SET activo = NOT activo, id_usuario_supervisor = :sup WHERE id_menu = :id")
                    ->execute([':sup' => $usuario['id_usuario'], ':id' => $idMenu]);
                registrarBitacora($pdo, $usuario['id_usuario'], 'SUPERVISION', 'CAMBIO_ESTADO_PLATILLO', 'menus', (string)$idMenu, "Cambio de disponibilidad en platillo #$idMenu");
                $pdo->commit();
                setFlash('success', 'Disponibilidad del platillo actualizada en el menú.');
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        setFlash('error', ERRORES['ERR-10']);
    }
    header('Location: gestionar_menu.php');
    exit;
}

$propuestas = $pdo->query(
    "SELECT p.*, u.nombre AS chef
     FROM propuestas_menu p
     INNER JOIN usuarios u ON p.id_usuario_chef = u.id_usuario
     ORDER BY p.fecha_propuesta DESC, p.id_propuesta DESC
     LIMIT 10"
)->fetchAll();

$menus = $pdo->query("SELECT * FROM menus ORDER BY FIELD(tiempo_comida,'DESAYUNO','COMIDA','CENA'), nombre_platillo")->fetchAll();
$ingredientes = $pdo->query(
    "SELECT nombre, categoria, existencia_actual, unidad_medida, tope_minimo
     FROM ingredientes
     WHERE activo = 1
     ORDER BY nombre"
)->fetchAll();
$ingredientesBajos = $pdo->query("SELECT * FROM ingredientes WHERE activo = 1 AND existencia_actual <= tope_minimo ORDER BY nombre")->fetchAll();

$tituloPagina = 'MK-07 | Disponibilidad de Ingredientes y Autorización de Menú (Supervisor)';
require_once __DIR__ . '/../../includes/layout_top.php';
?>

<?php if (!empty($ingredientesBajos)): ?>
<div class="alert alert-warning py-2">
    <i class="bi bi-exclamation-circle me-1"></i><strong>Insumos con baja existencia actual:</strong>
    <?php
    $nombresBajos = array_map(fn($i) => $i['nombre'] . ' (' . (float)$i['existencia_actual'] . ' ' . $i['unidad_medida'] . ')', $ingredientesBajos);
    echo e(implode(', ', $nombresBajos));
    ?>
</div>
<?php endif; ?>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold">Existencias de Ingredientes</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Ingrediente</th>
                    <th>Categoría</th>
                    <th>Existencia actual</th>
                    <th>Stock mínimo</th>
                    <th>Disponibilidad</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($ingredientes)): ?>
                <tr><td colspan="5" class="text-center text-muted py-3">No hay ingredientes activos en el inventario.</td></tr>
            <?php endif; ?>
            <?php foreach ($ingredientes as $ing):
                $existencia = (float)$ing['existencia_actual'];
                $esBaja = $existencia <= (float)$ing['tope_minimo'];
            ?>
                <tr>
                    <td class="fw-semibold"><?= e($ing['nombre']) ?></td>
                    <td><?= e($ing['categoria']) ?></td>
                    <td><?= number_format($existencia, 3) ?> <?= e($ing['unidad_medida']) ?></td>
                    <td><?= number_format((float)$ing['tope_minimo'], 3) ?> <?= e($ing['unidad_medida']) ?></td>
                    <td>
                        <?php if ($existencia <= 0): ?>
                            <span class="badge bg-danger">Sin existencia</span>
                        <?php elseif ($esBaja): ?>
                            <span class="badge bg-warning text-dark">Existencia baja</span>
                        <?php else: ?>
                            <span class="badge bg-success">Disponible</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Sección 1: Propuestas del Chef pendientes de autorización (RN-05) -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold">Propuestas de Ajuste al Menú Enviadas por Cocina — 10 más recientes (RN-05)</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Fecha</th>
                    <th>Chef</th>
                    <th>Tiempo</th>
                    <th>Propuesta</th>
                    <th>Justificación</th>
                    <th>Estado</th>
                    <th>Resolución</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($propuestas)): ?>
                <tr><td colspan="7" class="text-center text-muted py-3">No hay propuestas de menú.</td></tr>
            <?php endif; ?>
            <?php foreach ($propuestas as $pr): ?>
                <tr>
                    <td><?= date('d/m/Y H:i', strtotime($pr['fecha_propuesta'])) ?></td>
                    <td><?= e($pr['chef']) ?></td>
                    <td><span class="badge bg-secondary"><?= e($pr['tiempo_comida']) ?></span></td>
                    <td class="fw-semibold"><?= e($pr['platillo_propuesto']) ?></td>
                    <td><small><?= e($pr['justificacion_disponibilidad']) ?></small></td>
                    <td>
                        <span class="badge bg-<?= $pr['estado'] === 'PENDIENTE' ? 'warning text-dark' : ($pr['estado'] === 'AUTORIZADA' ? 'success' : 'danger') ?>">
                            <?= e($pr['estado']) ?>
                        </span>
                    </td>
                    <td class="text-nowrap">
                        <?php if ($pr['estado'] === 'PENDIENTE'): ?>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="accion" value="resolver_propuesta">
                                <input type="hidden" name="id_propuesta" value="<?= $pr['id_propuesta'] ?>">
                                <button type="submit" name="decision" value="AUTORIZADA" class="btn btn-sm btn-success">Autorizar</button>
                                <button type="submit" name="decision" value="RECHAZADA" class="btn btn-sm btn-outline-danger">Rechazar</button>
                            </form>
                        <?php else: ?>
                            <small class="text-muted">Resuelta</small>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Sección 2: Administración del Menú Vigente -->
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Publicar Nuevo Platillo</div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="accion" value="crear_platillo">
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Tiempo de comida *</label>
                        <select name="tiempo_comida" class="form-select" required>
                            <option value="DESAYUNO">Desayuno</option>
                            <option value="COMIDA">Comida</option>
                            <option value="CENA">Cena</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Nombre del platillo *</label>
                        <input type="text" name="nombre_platillo" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Descripción</label>
                        <textarea name="descripcion" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Precio general ($) *</label>
                        <input type="number" step="0.01" min="0.01" name="precio_general" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-plus-circle me-1"></i>Agregar al Menú</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Catálogo de Platillos del Menú</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Tiempo</th>
                            <th>Platillo</th>
                            <th>Precio</th>
                            <th>Estado</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($menus as $m): ?>
                        <tr>
                            <td><span class="badge bg-dark"><?= e($m['tiempo_comida']) ?></span></td>
                            <td>
                                <strong><?= e($m['nombre_platillo']) ?></strong><br>
                                <small class="text-muted"><?= e($m['descripcion']) ?></small>
                            </td>
                            <td>$<?= number_format((float)$m['precio_general'], 2) ?></td>
                            <td>
                                <?php if ($m['activo']): ?>
                                    <span class="badge bg-success">Activo</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Suspendido</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="POST">
                                    <input type="hidden" name="accion" value="alternar_platillo">
                                    <input type="hidden" name="id_menu" value="<?= $m['id_menu'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-<?= $m['activo'] ? 'warning' : 'success' ?>">
                                        <?= $m['activo'] ? 'Suspender' : 'Activar' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/layout_bottom.php'; ?>