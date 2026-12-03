<?php
// views/act03_chef/propuestas_menu.php - Vista MK-07 Sección Chef (RF-11, RF-16, RN-05)
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';
$usuario = requerirRol(['ACT-03']);
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tiempoComida  = $_POST['tiempo_comida'] ?? '';
    $idMenu        = !empty($_POST['id_menu']) ? (int)$_POST['id_menu'] : null;
    $platillo      = trim($_POST['platillo_propuesto'] ?? '');
    $justificacion = trim($_POST['justificacion_disponibilidad'] ?? '');

    if (!in_array($tiempoComida, ['DESAYUNO', 'COMIDA', 'CENA'], true) || $platillo === '' || $justificacion === '') {
        setFlash('error', ERRORES['ERR-04']);
    } else {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "INSERT INTO propuestas_menu (id_usuario_chef, id_menu, tiempo_comida, platillo_propuesto, justificacion_disponibilidad, estado)
                 VALUES (:chef, :menu, :tiempo, :platillo, :just, 'PENDIENTE')"
            );
            $stmt->execute([
                ':chef'     => $usuario['id_usuario'],
                ':menu'     => $idMenu,
                ':tiempo'   => $tiempoComida,
                ':platillo' => $platillo,
                ':just'     => $justificacion,
            ]);
            $idProp = $pdo->lastInsertId();
            registrarBitacora($pdo, $usuario['id_usuario'], 'COCINA', 'PROPONER_CAMBIO_MENU', 'propuestas_menu', $idProp, "Propuesta de menú ($tiempoComida): $platillo");
            $pdo->commit();
            setFlash('success', 'Propuesta de modificación al menú registrada y enviada al Supervisor de cocina para su autorización (RN-05).');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            setFlash('error', ERRORES['ERR-10']);
        }
    }
    header('Location: propuestas_menu.php');
    exit;
}

// CU-A3-02: Consultar disponibilidad de ingredientes en tiempo real
$buscar = trim($_GET['buscar'] ?? '');
$sqlIng = "SELECT * FROM ingredientes WHERE activo = 1";
$params = [];
if ($buscar !== '') {
    $sqlIng .= " AND (nombre LIKE :b OR categoria LIKE :b)";
    $params[':b'] = "%$buscar%";
}
$sqlIng .= " ORDER BY baja_existencia DESC, nombre ASC";
$stIng = $pdo->prepare($sqlIng);
$stIng->execute($params);
$ingredientes = $stIng->fetchAll();

// Menú vigente y propuestas enviadas por el chef
$menusActivos = $pdo->query("SELECT * FROM menus WHERE activo = 1 ORDER BY FIELD(tiempo_comida,'DESAYUNO','COMIDA','CENA'), nombre_platillo")->fetchAll();
$stProp = $pdo->prepare(
    "SELECT p.*, m.nombre_platillo AS platillo_base, u.nombre AS revisor
     FROM propuestas_menu p
     LEFT JOIN menus m ON p.id_menu = m.id_menu
     LEFT JOIN usuarios u ON p.id_usuario_supervisor = u.id_usuario
     WHERE p.id_usuario_chef = :chef
     ORDER BY p.fecha_propuesta DESC"
);
$stProp->execute([':chef' => $usuario['id_usuario']]);
$misPropuestas = $stProp->fetchAll();

$tituloPagina = 'MK-07 | Disponibilidad de Ingredientes y Propuestas de Menú (Chef)';
require_once __DIR__ . '/../../includes/layout_top.php';
?>

<div class="alert alert-info py-2">
    <i class="bi bi-info-circle me-1"></i><strong>Regla RN-05:</strong> Como Cocinero (Chef) puedes consultar el inventario en tiempo real y enviar propuestas de ajuste al menú; la autorización final corresponde exclusivamente al Supervisor de cocina.
</div>

<div class="row g-4">
    <!-- Columna Izquierda: CU-A3-02 Disponibilidad de Ingredientes -->
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-bold">Disponibilidad de Insumos (CU-A3-02)</span>
                <form method="GET" class="d-flex gap-1">
                    <input type="text" name="buscar" class="form-control form-control-sm" placeholder="Buscar insumo..." value="<?= e($buscar) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-search"></i></button>
                </form>
            </div>
            <div class="table-responsive" style="max-height: 520px;">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th>Ingrediente</th>
                            <th>Categoría</th>
                            <th>Existencia</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($ingredientes as $ing):
                        $esBaja = ((float)$ing['existencia_actual'] <= (float)$ing['tope_minimo']);
                    ?>
                        <tr>
                            <td class="fw-semibold"><?= e($ing['nombre']) ?></td>
                            <td><small class="text-muted"><?= e($ing['categoria']) ?></small></td>
                            <td><?= number_format((float)$ing['existencia_actual'], 2) . ' ' . e($ing['unidad_medida']) ?></td>
                            <td>
                                <?php if ((float)$ing['existencia_actual'] <= 0): ?>
                                    <span class="badge bg-dark">Agotado</span>
                                <?php elseif ($esBaja): ?>
                                    <span class="badge bg-danger">Baja Existencia</span>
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
    </div>

    <!-- Columna Derecha: CU-A3-03 Proponer Modificaciones al Menú -->
    <div class="col-lg-6">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white fw-bold">Proponer Modificación al Menú (CU-A3-03)</div>
            <div class="card-body">
                <form method="POST">
                    <div class="row g-2 mb-3">
                        <div class="col-md-5">
                            <label class="form-label fw-semibold">Tiempo de comida *</label>
                            <select name="tiempo_comida" class="form-select" required>
                                <option value="DESAYUNO">Desayuno</option>
                                <option value="COMIDA">Comida</option>
                                <option value="CENA">Cena</option>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label fw-semibold">Platillo actual relacionado (Opcional)</label>
                            <select name="id_menu" class="form-select">
                                <option value="">-- Nuevo platillo / Ajuste general --</option>
                                <?php foreach ($menusActivos as $m): ?>
                                    <option value="<?= $m['id_menu'] ?>">[<?= e($m['tiempo_comida']) ?>] <?= e($m['nombre_platillo']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Propuesta de platillo o ajuste *</label>
                        <input type="text" name="platillo_propuesto" class="form-control" placeholder="Ej. Sustituir Salmón a la Plancha por Pechuga a las Finas Hierbas" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Justificación por disponibilidad de ingredientes *</label>
                        <textarea name="justificacion_disponibilidad" class="form-control" rows="3" placeholder="Detalle qué ingredientes están bajos o disponibles para respaldar el cambio..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-send me-1"></i>Enviar Propuesta al Supervisor</button>
                </form>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Mis Propuestas Enviadas</div>
            <div class="list-group list-group-flush">
                <?php if (empty($misPropuestas)): ?>
                    <div class="list-group-item text-muted small">Aún no has enviado propuestas de menú.</div>
                <?php endif; ?>
                <?php foreach ($misPropuestas as $p): ?>
                <div class="list-group-item">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold">[<?= e($p['tiempo_comida']) ?>] <?= e($p['platillo_propuesto']) ?></span>
                        <span class="badge bg-<?= $p['estado'] === 'PENDIENTE' ? 'warning text-dark' : ($p['estado'] === 'AUTORIZADA' ? 'success' : 'danger') ?>">
                            <?= e($p['estado']) ?>
                        </span>
                    </div>
                    <p class="small mb-1 mt-1 text-secondary"><?= e($p['justificacion_disponibilidad']) ?></p>
                    <small class="text-muted">Enviada: <?= date('d/m/Y H:i', strtotime($p['fecha_propuesta'])) ?><?= $p['revisor'] ? ' | Revisó: ' . e($p['revisor']) : '' ?></small>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/layout_bottom.php'; ?>
