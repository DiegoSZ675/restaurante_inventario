<?php
// views/act06_admin/usuarios.php - Vista MK-09 (CU-A6-01: Cuentas, Roles, Permisos y Bitácora, RF-18, RNF-02, RNF-03, RNF-07)
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';
$usuario = requerirRol(['ACT-06']);
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    try {
        if ($accion === 'crear_usuario') {
            $nombre   = trim($_POST['nombre'] ?? '');
            $correo   = trim($_POST['correo'] ?? '');
            $password = $_POST['password'] ?? '';
            $idRol    = (int)($_POST['id_rol'] ?? 0);
            $razon    = trim($_POST['razon_social'] ?? '');
            $telefono = trim($_POST['telefono'] ?? '');

            if ($nombre === '' || $correo === '' || $password === '' || $idRol <= 0) {
                setFlash('error', ERRORES['ERR-04']);
            } else {
                $chk = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE LOWER(correo) = LOWER(:c)");
                $chk->execute([':c' => $correo]);
                if ((int)$chk->fetchColumn() > 0) {
                    setFlash('error', 'Ya existe una cuenta registrada con ese correo electrónico.');
                } else {
                    $pdo->beginTransaction();
                    $hash = password_hash($password, PASSWORD_BCRYPT); // RNF-07
                    $ins = $pdo->prepare(
                        "INSERT INTO usuarios (id_rol, nombre, correo, password_hash, activo)
                         VALUES (:rol, :nombre, :correo, :hash, 1)"
                    );
                    $ins->execute([':rol' => $idRol, ':nombre' => $nombre, ':correo' => $correo, ':hash' => $hash]);
                    $idNuevo = (int)$pdo->lastInsertId();

                    // Si el rol es ACT-02 (id_rol = 2), registrar su ficha comercial en proveedores
                    if ($idRol === 2) {
                        $insProv = $pdo->prepare(
                            "INSERT INTO proveedores (id_usuario, razon_social, telefono, correo_contacto, activo)
                             VALUES (:usr, :razon, :tel, :correo, 1)"
                        );
                        $insProv->execute([
                            ':usr'    => $idNuevo,
                            ':razon'  => $razon !== '' ? $razon : $nombre,
                            ':tel'    => $telefono !== '' ? $telefono : '5500000000',
                            ':correo' => $correo,
                        ]);
                    }

                    registrarBitacora($pdo, $usuario['id_usuario'], 'ADMIN', 'CREAR_USUARIO', 'usuarios', (string)$idNuevo, "Alta de cuenta $correo con id_rol=$idRol");
                    $pdo->commit();
                    setFlash('success', "Cuenta de usuario '$nombre' creada correctamente.");
                }
            }
        } elseif ($accion === 'actualizar_usuario') {
            $idUsr  = (int)($_POST['id_usuario'] ?? 0);
            $idRol  = (int)($_POST['id_rol'] ?? 0);
            $activo = isset($_POST['activo']) ? 1 : 0;
            $nuevaPass = $_POST['nueva_password'] ?? '';

            if ($idUsr === (int)$usuario['id_usuario'] && $activo === 0) {
                setFlash('error', 'No puede desactivar su propia cuenta de administrador activa.');
            } elseif ($idUsr > 0 && $idRol > 0) {
                $pdo->beginTransaction();
                if ($nuevaPass !== '') {
                    $hash = password_hash($nuevaPass, PASSWORD_BCRYPT);
                    $upd = $pdo->prepare("UPDATE usuarios SET id_rol = :rol, activo = :act, password_hash = :h WHERE id_usuario = :id");
                    $upd->execute([':rol' => $idRol, ':act' => $activo, ':h' => $hash, ':id' => $idUsr]);
                } else {
                    $upd = $pdo->prepare("UPDATE usuarios SET id_rol = :rol, activo = :act WHERE id_usuario = :id");
                    $upd->execute([':rol' => $idRol, ':act' => $activo, ':id' => $idUsr]);
                }
                registrarBitacora($pdo, $usuario['id_usuario'], 'ADMIN', 'MODIFICAR_USUARIO', 'usuarios', (string)$idUsr, "Actualización de rol/estado de usuario #$idUsr");
                $pdo->commit();
                setFlash('success', 'Cuenta de usuario actualizada correctamente.');
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        setFlash('error', ERRORES['ERR-10']);
    }
    header('Location: usuarios.php');
    exit;
}

$roles    = $pdo->query("SELECT * FROM roles ORDER BY id_rol")->fetchAll();
$usuarios = $pdo->query(
    "SELECT u.*, r.nombre AS rol_codigo, r.descripcion AS rol_desc
     FROM usuarios u
     INNER JOIN roles r ON u.id_rol = r.id_rol
     ORDER BY u.id_usuario ASC"
)->fetchAll();

$matrizPermisos = $pdo->query(
    "SELECT r.nombre AS rol, r.descripcion AS rol_desc,
            GROUP_CONCAT(CONCAT(p.modulo, ': ', p.descripcion) SEPARATOR ' | ') AS permisos
     FROM roles r
     LEFT JOIN rol_permiso rp ON r.id_rol = rp.id_rol
     LEFT JOIN permisos p ON rp.id_permiso = p.id_permiso
     GROUP BY r.id_rol ORDER BY r.id_rol"
)->fetchAll();

$bitacora = $pdo->query(
    "SELECT b.*, u.nombre AS actor
     FROM bitacora_auditoria b
     LEFT JOIN usuarios u ON b.id_usuario = u.id_usuario
     ORDER BY b.fecha_hora DESC LIMIT 20"
)->fetchAll();

$tituloPagina = 'MK-09 | Administración de Cuentas, Roles RBAC y Bitácora (Admin)';
require_once __DIR__ . '/../../includes/layout_top.php';
?>

<div class="row g-4 mb-4">
    <!-- Alta de Nuevo Usuario -->
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Registrar Nueva Cuenta (CU-A6-01)</div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="accion" value="crear_usuario">
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Nombre completo *</label>
                        <input type="text" name="nombre" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Correo institucional *</label>
                        <input type="email" name="correo" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Contraseña inicial *</label>
                        <input type="password" name="password" class="form-control" minlength="6" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Rol asignado (RBAC) *</label>
                        <select name="id_rol" id="selectRolNuevo" class="form-select" onchange="toggleCamposProveedor()" required>
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= $r['id_rol'] ?>"><?= e($r['nombre']) ?> — <?= e($r['descripcion']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="datosProveedor" class="border rounded p-2 mb-2 bg-light d-none">
                        <small class="fw-bold d-block mb-1">Datos comerciales del Proveedor (ACT-02)</small>
                        <input type="text" name="razon_social" class="form-control form-control-sm mb-1" placeholder="Razón social">
                        <input type="text" name="telefono" class="form-control form-control-sm" placeholder="Teléfono de contacto">
                    </div>
                    <button type="submit" class="btn btn-primary w-100 mt-2"><i class="bi bi-person-plus me-1"></i>Crear Cuenta</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Listado y Edición de Usuarios -->
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Cuentas Registradas en el Sistema</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Usuario</th>
                            <th>Rol</th>
                            <th>Estado</th>
                            <th>Nueva Clave (Opcional)</th>
                            <th>Guardar</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($usuarios as $u): ?>
                        <tr>
                            <form method="POST">
                                <input type="hidden" name="accion" value="actualizar_usuario">
                                <input type="hidden" name="id_usuario" value="<?= $u['id_usuario'] ?>">
                                <td>
                                    <strong><?= e($u['nombre']) ?></strong><br>
                                    <small class="text-muted"><?= e($u['correo']) ?></small>
                                </td>
                                <td>
                                    <select name="id_rol" class="form-select form-select-sm">
                                        <?php foreach ($roles as $r): ?>
                                            <option value="<?= $r['id_rol'] ?>" <?= (int)$u['id_rol'] === (int)$r['id_rol'] ? 'selected' : '' ?>>
                                                <?= e($r['nombre']) ?> (<?= e($r['descripcion']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="activo" <?= $u['activo'] ? 'checked' : '' ?>>
                                        <label class="form-check-label small"><?= $u['activo'] ? 'Activo' : 'Inactivo' ?></label>
                                    </div>
                                </td>
                                <td style="width:150px;">
                                    <input type="password" name="nueva_password" class="form-control form-control-sm" placeholder="Sin cambio">
                                </td>
                                <td>
                                    <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-save"></i></button>
                                </td>
                            </form>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Matriz RBAC de Roles y Permisos -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold">Matriz de Permisos por Rol (RNF-02)</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th>Rol</th>
                    <th>Descripción</th>
                    <th>Permisos Autorizados</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($matrizPermisos as $mp): ?>
                <tr>
                    <td><span class="badge bg-dark"><?= e($mp['rol']) ?></span></td>
                    <td class="fw-semibold"><?= e($mp['rol_desc']) ?></td>
                    <td><small><?= e($mp['permisos']) ?></small></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Bitácora de Auditoría (RNF-03) -->
<div class="card shadow-sm">
    <div class="card-header bg-white fw-bold">Bitácora de Auditoría de Operaciones Críticas (RNF-03)</div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th>Fecha y Hora</th>
                    <th>Usuario</th>
                    <th>Módulo</th>
                    <th>Acción</th>
                    <th>Detalle</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($bitacora as $b): ?>
                <tr>
                    <td><?= date('d/m/Y H:i:s', strtotime($b['fecha_hora'])) ?></td>
                    <td><?= e($b['actor'] ?? 'Sistema') ?></td>
                    <td><span class="badge bg-secondary"><?= e($b['modulo']) ?></span></td>
                    <td><code><?= e($b['accion']) ?></code></td>
                    <td><small><?= e($b['detalle']) ?></small></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function toggleCamposProveedor() {
    const sel = document.getElementById('selectRolNuevo');
    const box = document.getElementById('datosProveedor');
    if (sel.value === '2') {
        box.classList.remove('d-none');
    } else {
        box.classList.add('d-none');
    }
}
</script>

<?php require_once __DIR__ . '/../../includes/layout_bottom.php'; ?>
