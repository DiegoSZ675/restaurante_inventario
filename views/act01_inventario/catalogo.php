<?php
// views/act01_inventario/catalogo.php - Vista MK-02 (RF-02, RF-03, RF-04, RF-08, RF-09)
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';
$usuario = requerirRol(['ACT-01']);
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    try {
        if ($accion === 'registrar') { // CU-A1-02
            $nombre    = trim($_POST['nombre'] ?? '');
            $categoria = trim($_POST['categoria'] ?? '');
            $unidad    = trim($_POST['unidad_medida'] ?? '');
            $existencia = $_POST['existencia_actual'] ?? '';
            $tope      = $_POST['tope_minimo'] ?? '';
            $costo     = $_POST['costo_unitario'] ?? '';

            if ($nombre === '' || $categoria === '' || $unidad === '' || !is_numeric($existencia) || !is_numeric($tope) || !is_numeric($costo) || (float)$existencia < 0 || (float)$tope < 0 || (float)$costo <= 0) {
                setFlash('error', ERRORES['ERR-04']);
            } else {
                $chk = $pdo->prepare("SELECT COUNT(*) FROM ingredientes WHERE LOWER(nombre) = LOWER(:nombre)");
                $chk->execute([':nombre' => $nombre]);
                if ((int)$chk->fetchColumn() > 0) {
                    setFlash('error', ERRORES['ERR-03']);
                } else {
                    $baja = ((float)$existencia <= (float)$tope) ? 1 : 0; // RN-02
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare(
                        "INSERT INTO ingredientes (nombre, categoria, unidad_medida, existencia_actual, tope_minimo, costo_unitario, activo, baja_existencia)
                         VALUES (:nombre, :cat, :um, :ex, :tope, :costo, 1, :baja)"
                    );
                    $stmt->execute([
                        ':nombre' => $nombre, ':cat' => $categoria, ':um' => $unidad,
                        ':ex' => (float)$existencia, ':tope' => (float)$tope, ':costo' => (float)$costo, ':baja' => $baja
                    ]);
                    $idNuevo = $pdo->lastInsertId();
                    registrarBitacora($pdo, $usuario['id_usuario'], 'INVENTARIO', 'ALTA_INGREDIENTE', 'ingredientes', $idNuevo, "Alta de ingrediente: $nombre");
                    $pdo->commit();
                    setFlash('success', MENSAJES['MSG-01']);
                    if ($baja === 1) setFlash('warning', MENSAJES['MSG-07']);
                }
            }
        } elseif ($accion === 'modificar') { // CU-A1-03 y CU-A1-08
            $id        = (int)($_POST['id_ingrediente'] ?? 0);
            $nombre    = trim($_POST['nombre'] ?? '');
            $categoria = trim($_POST['categoria'] ?? '');
            $unidad    = trim($_POST['unidad_medida'] ?? '');
            $tope      = $_POST['tope_minimo'] ?? '';
            $activo    = isset($_POST['activo']) ? 1 : 0;

            if ($id <= 0 || $nombre === '' || $categoria === '' || $unidad === '' || !is_numeric($tope) || (float)$tope < 0) {
                setFlash('error', ERRORES['ERR-04']);
            } else {
                $pdo->beginTransaction();
                $cur = $pdo->prepare("SELECT existencia_actual FROM ingredientes WHERE id_ingrediente = :id FOR UPDATE");
                $cur->execute([':id' => $id]);
                $row = $cur->fetch();
                if ($row) {
                    $baja = ((float)$row['existencia_actual'] <= (float)$tope) ? 1 : 0; // RN-02
                    $upd = $pdo->prepare(
                        "UPDATE ingredientes SET nombre = :n, categoria = :c, unidad_medida = :u, tope_minimo = :t, activo = :a, baja_existencia = :b
                         WHERE id_ingrediente = :id"
                    );
                    $upd->execute([':n' => $nombre, ':c' => $categoria, ':u' => $unidad, ':t' => (float)$tope, ':a' => $activo, ':b' => $baja, ':id' => $id]);
                    registrarBitacora($pdo, $usuario['id_usuario'], 'INVENTARIO', 'MODIFICAR_INGREDIENTE', 'ingredientes', (string)$id, "Actualización de ingrediente y tope mínimo: $nombre");
                    $pdo->commit();
                    setFlash('success', MENSAJES['MSG-02'] . ' / ' . MENSAJES['MSG-06']);
                    if ($baja === 1 && $activo === 1) setFlash('warning', MENSAJES['MSG-07']);
                }
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        setFlash('error', ERRORES['ERR-10']);
    }
    header('Location: catalogo.php');
    exit;
}

// CU-A1-04 y CU-A1-09: Consulta con filtros
$buscar    = trim($_GET['buscar'] ?? '');
$categoria = trim($_GET['categoria'] ?? '');
$soloBaja  = isset($_GET['solo_baja']) && $_GET['solo_baja'] === '1';

$sql = "SELECT * FROM ingredientes WHERE 1=1";
$params = [];
if ($buscar !== '') {
    $sql .= " AND nombre LIKE :buscar";
    $params[':buscar'] = "%$buscar%";
}
if ($categoria !== '') {
    $sql .= " AND categoria = :cat";
    $params[':cat'] = $categoria;
}
if ($soloBaja) {
    $sql .= " AND activo = 1 AND existencia_actual <= tope_minimo";
}
$sql .= " ORDER BY baja_existencia DESC, nombre ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$ingredientes = $stmt->fetchAll();

$totalBaja = (int)$pdo->query("SELECT COUNT(*) FROM ingredientes WHERE activo = 1 AND existencia_actual <= tope_minimo")->fetchColumn();
$categorias = $pdo->query("SELECT DISTINCT categoria FROM ingredientes ORDER BY categoria")->fetchAll(PDO::FETCH_COLUMN);

$tituloPagina = 'MK-02 | Catálogo de Ingredientes y Alertas de Baja Existencia';
require_once __DIR__ . '/../../includes/layout_top.php';
?>

<?php if ($totalBaja > 0): ?>
<div class="alert alert-danger d-flex justify-content-between align-items-center">
    <div><i class="bi bi-exclamation-triangle-fill me-2"></i><strong>Alerta (RN-02):</strong> <?= $totalBaja ?> ingrediente(s) en baja existencia (Existencia &le; Tope Mínimo).</div>
    <div>
        <a href="catalogo.php?solo_baja=1" class="btn btn-sm btn-outline-danger me-1">Ver solo baja existencia</a>
        <a href="solicitudes.php" class="btn btn-sm btn-danger">Generar Solicitud de Compra</a>
    </div>
</div>
<?php endif; ?>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-bold">Buscar ingrediente (CU-A1-04)</label>
                <input type="text" name="buscar" class="form-control" value="<?= e($buscar) ?>" placeholder="Ej. Arroz, Pollo...">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Categoría</label>
                <select name="categoria" class="form-select">
                    <option value="">Todas las categorías</option>
                    <?php foreach ($categorias as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= $categoria === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-search me-1"></i>Filtrar</button>
            </div>
            <div class="col-md-3 text-end">
                <button type="button" class="btn btn-primary w-100" data-bs-toggle="modal" data-bs-target="#modalRegistrar">
                    <i class="bi bi-plus-lg me-1"></i>Registrar Ingrediente (CU-A1-02)
                </button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Ingrediente</th>
                    <th>Categoría</th>
                    <th>Existencia</th>
                    <th>Tope Mínimo</th>
                    <th>Costo Unit.</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($ingredientes as $ing):
                $esBaja = ((float)$ing['existencia_actual'] <= (float)$ing['tope_minimo']);
            ?>
                <tr>
                    <td>#<?= $ing['id_ingrediente'] ?></td>
                    <td class="fw-semibold"><?= e($ing['nombre']) ?> <?= !$ing['activo'] ? '<span class="badge bg-secondary">Inactivo</span>' : '' ?></td>
                    <td><?= e($ing['categoria']) ?></td>
                    <td><?= number_format((float)$ing['existencia_actual'], 2) . ' ' . e($ing['unidad_medida']) ?></td>
                    <td><?= number_format((float)$ing['tope_minimo'], 2) . ' ' . e($ing['unidad_medida']) ?></td>
                    <td>$<?= number_format((float)$ing['costo_unitario'], 2) ?></td>
                    <td>
                        <?php if ($esBaja): ?>
                            <span class="badge bg-danger">Baja Existencia</span>
                        <?php else: ?>
                            <span class="badge bg-success">Disponible</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalEditar<?= $ing['id_ingrediente'] ?>">
                            <i class="bi bi-pencil"></i> Editar / Tope
                        </button>
                    </td>
                </tr>

                <!-- Modal Editar / Tope Mínimo (CU-A1-03 y CU-A1-08) -->
                <div class="modal fade" id="modalEditar<?= $ing['id_ingrediente'] ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <form method="POST" class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Editar Ingrediente / Tope Mínimo</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="accion" value="modificar">
                                <input type="hidden" name="id_ingrediente" value="<?= $ing['id_ingrediente'] ?>">
                                <div class="mb-2">
                                    <label class="form-label">Nombre</label>
                                    <input type="text" name="nombre" class="form-control" value="<?= e($ing['nombre']) ?>" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Categoría</label>
                                    <input type="text" name="categoria" class="form-control" value="<?= e($ing['categoria']) ?>" required>
                                </div>
                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <label class="form-label">Unidad de medida</label>
                                        <input type="text" name="unidad_medida" class="form-control" value="<?= e($ing['unidad_medida']) ?>" required>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">Tope Mínimo (CU-A1-08)</label>
                                        <input type="number" step="0.001" min="0" name="tope_minimo" class="form-control" value="<?= e((string)$ing['tope_minimo']) ?>" required>
                                    </div>
                                </div>
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" name="activo" id="act<?= $ing['id_ingrediente'] ?>" <?= $ing['activo'] ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="act<?= $ing['id_ingrediente'] ?>">Ingrediente activo en catálogo</label>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" class="btn btn-primary">Guardar Cambios</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Registrar Ingrediente (CU-A1-02) -->
<div class="modal fade" id="modalRegistrar" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Registrar Nuevo Ingrediente (CU-A1-02)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="accion" value="registrar">
                <div class="mb-2">
                    <label class="form-label">Nombre del ingrediente *</label>
                    <input type="text" name="nombre" class="form-control" required>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label">Categoría *</label>
                        <input type="text" name="categoria" class="form-control" placeholder="Ej. Verduras" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Unidad de medida *</label>
                        <input type="text" name="unidad_medida" class="form-control" placeholder="kg, L, pz" required>
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-4">
                        <label class="form-label">Existencia inicial *</label>
                        <input type="number" step="0.001" min="0" name="existencia_actual" class="form-control" value="0" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label">Tope mínimo *</label>
                        <input type="number" step="0.001" min="0" name="tope_minimo" class="form-control" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label">Costo unitario ($) *</label>
                        <input type="number" step="0.01" min="0.01" name="costo_unitario" class="form-control" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar Ingrediente</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/layout_bottom.php'; ?>
