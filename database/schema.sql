-- ============================================================================
-- Base de Datos: restaurante_inventario (Normalizada 3FN - FIG-61)
-- Motor: InnoDB | Charset: utf8mb4
-- ============================================================================
CREATE DATABASE IF NOT EXISTS restaurante_inventario
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE restaurante_inventario;

-- 1. ROLES
CREATE TABLE roles (
    id_rol INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE,
    descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

-- 2. PERMISOS
CREATE TABLE permisos (
    id_permiso INT AUTO_INCREMENT PRIMARY KEY,
    modulo VARCHAR(80) NOT NULL,
    accion VARCHAR(80) NOT NULL,
    descripcion VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

-- 3. ROL_PERMISO
CREATE TABLE rol_permiso (
    id_rol INT NOT NULL,
    id_permiso INT NOT NULL,
    PRIMARY KEY (id_rol, id_permiso),
    CONSTRAINT fk_rp_rol FOREIGN KEY (id_rol) REFERENCES roles(id_rol) ON DELETE CASCADE,
    CONSTRAINT fk_rp_permiso FOREIGN KEY (id_permiso) REFERENCES permisos(id_permiso) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. USUARIOS
CREATE TABLE usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    id_rol INT NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    correo VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_usuarios_rol FOREIGN KEY (id_rol) REFERENCES roles(id_rol)
) ENGINE=InnoDB;

-- 5. BITACORA_AUDITORIA (RNF-03)
CREATE TABLE bitacora_auditoria (
    id_bitacora BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NULL,
    modulo VARCHAR(80) NOT NULL,
    accion VARCHAR(100) NOT NULL,
    entidad_afectada VARCHAR(80) NOT NULL,
    id_registro VARCHAR(50) NOT NULL,
    detalle TEXT NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_bitacora_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 6. PROVEEDORES
CREATE TABLE proveedores (
    id_proveedor INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL UNIQUE,
    razon_social VARCHAR(150) NOT NULL,
    telefono VARCHAR(25) NOT NULL,
    correo_contacto VARCHAR(120) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    CONSTRAINT fk_proveedores_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
) ENGINE=InnoDB;

-- 7. INGREDIENTES
CREATE TABLE ingredientes (
    id_ingrediente INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL UNIQUE,
    categoria VARCHAR(60) NOT NULL,
    unidad_medida VARCHAR(30) NOT NULL,
    existencia_actual DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    tope_minimo DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    costo_unitario DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    baja_existencia BOOLEAN NOT NULL DEFAULT FALSE,
    fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 8. SOLICITUDES_COMPRA
CREATE TABLE solicitudes_compra (
    id_solicitud INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario_solicitante INT NOT NULL,
    id_usuario_revisor INT NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estado ENUM('PENDIENTE','ATENDIDA','RECHAZADA') NOT NULL DEFAULT 'PENDIENTE',
    observaciones TEXT NULL,
    CONSTRAINT fk_sol_solicitante FOREIGN KEY (id_usuario_solicitante) REFERENCES usuarios(id_usuario),
    CONSTRAINT fk_sol_revisor FOREIGN KEY (id_usuario_revisor) REFERENCES usuarios(id_usuario)
) ENGINE=InnoDB;

-- 9. DETALLE_SOLICITUD_COMPRA
CREATE TABLE detalle_solicitud_compra (
    id_detalle_solicitud INT AUTO_INCREMENT PRIMARY KEY,
    id_solicitud INT NOT NULL,
    id_ingrediente INT NOT NULL,
    cantidad_sugerida DECIMAL(12,3) NOT NULL,
    CONSTRAINT fk_detsol_solicitud FOREIGN KEY (id_solicitud) REFERENCES solicitudes_compra(id_solicitud) ON DELETE CASCADE,
    CONSTRAINT fk_detsol_ingrediente FOREIGN KEY (id_ingrediente) REFERENCES ingredientes(id_ingrediente)
) ENGINE=InnoDB;

-- 10. PEDIDOS_PROVEEDOR
CREATE TABLE pedidos_proveedor (
    id_pedido INT AUTO_INCREMENT PRIMARY KEY,
    id_proveedor INT NOT NULL,
    id_usuario_emisor INT NOT NULL,
    id_solicitud INT NULL,
    fecha_emision DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_estimada_entrega DATE NULL,
    estado ENUM('PENDIENTE_PROGRAMAR','PROGRAMADO','RECIBIDO','CANCELADO') NOT NULL DEFAULT 'PENDIENTE_PROGRAMAR',
    fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_ped_proveedor FOREIGN KEY (id_proveedor) REFERENCES proveedores(id_proveedor),
    CONSTRAINT fk_ped_emisor FOREIGN KEY (id_usuario_emisor) REFERENCES usuarios(id_usuario),
    CONSTRAINT fk_ped_solicitud FOREIGN KEY (id_solicitud) REFERENCES solicitudes_compra(id_solicitud)
) ENGINE=InnoDB;

-- 11. DETALLE_PEDIDO_PROVEEDOR
CREATE TABLE detalle_pedido_proveedor (
    id_detalle_pedido INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    id_ingrediente INT NOT NULL,
    cantidad_solicitada DECIMAL(12,3) NOT NULL,
    costo_unitario_pactado DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    CONSTRAINT fk_detped_pedido FOREIGN KEY (id_pedido) REFERENCES pedidos_proveedor(id_pedido) ON DELETE CASCADE,
    CONSTRAINT fk_detped_ingrediente FOREIGN KEY (id_ingrediente) REFERENCES ingredientes(id_ingrediente)
) ENGINE=InnoDB;

-- 12. RECEPCIONES_MERCANCIA
CREATE TABLE recepciones_mercancia (
    id_recepcion INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL UNIQUE,
    id_usuario_validador INT NOT NULL,
    fecha_recepcion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    observaciones TEXT NULL,
    CONSTRAINT fk_rec_pedido FOREIGN KEY (id_pedido) REFERENCES pedidos_proveedor(id_pedido),
    CONSTRAINT fk_rec_validador FOREIGN KEY (id_usuario_validador) REFERENCES usuarios(id_usuario)
) ENGINE=InnoDB;

-- 13. DETALLE_RECEPCION
CREATE TABLE detalle_recepcion (
    id_detalle_recepcion INT AUTO_INCREMENT PRIMARY KEY,
    id_recepcion INT NOT NULL,
    id_ingrediente INT NOT NULL,
    cantidad_aceptada DECIMAL(12,3) NOT NULL,
    cantidad_rechazada DECIMAL(12,3) NOT NULL DEFAULT 0.000,
    costo_unitario_vigente DECIMAL(12,2) NOT NULL,
    CONSTRAINT fk_detrec_recepcion FOREIGN KEY (id_recepcion) REFERENCES recepciones_mercancia(id_recepcion) ON DELETE CASCADE,
    CONSTRAINT fk_detrec_ingrediente FOREIGN KEY (id_ingrediente) REFERENCES ingredientes(id_ingrediente)
) ENGINE=InnoDB;

-- 14. MOVIMIENTOS_INVENTARIO
CREATE TABLE movimientos_inventario (
    id_movimiento BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_ingrediente INT NOT NULL,
    id_usuario INT NOT NULL,
    id_recepcion INT NULL,
    tipo_movimiento ENUM('ENTRADA','SALIDA','MERMA') NOT NULL,
    cantidad DECIMAL(12,3) NOT NULL,
    costo_unitario_snapshot DECIMAL(12,2) NOT NULL,
    turno ENUM('MANANA','TARDE') NOT NULL,
    motivo_merma ENUM('CADUCIDAD','DESCOMPOSICION','ACCIDENTE','DESPERDICIO') NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mov_ingrediente FOREIGN KEY (id_ingrediente) REFERENCES ingredientes(id_ingrediente),
    CONSTRAINT fk_mov_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario),
    CONSTRAINT fk_mov_recepcion FOREIGN KEY (id_recepcion) REFERENCES recepciones_mercancia(id_recepcion)
) ENGINE=InnoDB;

-- 15. MENUS
CREATE TABLE menus (
    id_menu INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario_supervisor INT NOT NULL,
    tiempo_comida ENUM('DESAYUNO','COMIDA','CENA') NOT NULL,
    nombre_platillo VARCHAR(120) NOT NULL,
    descripcion TEXT NULL,
    precio_general DECIMAL(10,2) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_menu_supervisor FOREIGN KEY (id_usuario_supervisor) REFERENCES usuarios(id_usuario)
) ENGINE=InnoDB;

-- 16. PROPUESTAS_MENU
CREATE TABLE propuestas_menu (
    id_propuesta INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario_chef INT NOT NULL,
    id_usuario_supervisor INT NULL,
    id_menu INT NULL,
    tiempo_comida ENUM('DESAYUNO','COMIDA','CENA') NOT NULL,
    platillo_propuesto VARCHAR(120) NOT NULL,
    justificacion_disponibilidad TEXT NOT NULL,
    estado ENUM('PENDIENTE','AUTORIZADA','RECHAZADA') NOT NULL DEFAULT 'PENDIENTE',
    fecha_propuesta DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_resolucion DATETIME NULL,
    CONSTRAINT fk_prop_chef FOREIGN KEY (id_usuario_chef) REFERENCES usuarios(id_usuario),
    CONSTRAINT fk_prop_supervisor FOREIGN KEY (id_usuario_supervisor) REFERENCES usuarios(id_usuario),
    CONSTRAINT fk_prop_menu FOREIGN KEY (id_menu) REFERENCES menus(id_menu)
) ENGINE=InnoDB;

-- ============================================================================
-- DATOS INICIALES (ROLES, USUARIOS DEMO, INGREDIENTES, PROVEEDORES Y MENÚ)
-- ============================================================================
INSERT INTO roles (id_rol, nombre, descripcion) VALUES
(1, 'ACT-01', 'Encargado del inventariado'),
(2, 'ACT-02', 'Proveedor'),
(3, 'ACT-03', 'Cocinero (Chef)'),
(4, 'ACT-04', 'Supervisor de cocina'),
(5, 'ACT-05', 'Gerente'),
(6, 'ACT-06', 'Administrador del sistema');

INSERT INTO permisos (id_permiso, modulo, accion, descripcion) VALUES
(1, 'INVENTARIO', 'GESTION_CATALOGO', 'Registrar y modificar ingredientes, topes mínimos y alertas'),
(2, 'INVENTARIO', 'MOVIMIENTOS_ALMACEN', 'Registrar salidas a cocina y mermas'),
(3, 'COMPRAS', 'SOLICITAR_COMPRA', 'Generar solicitudes internas de compra'),
(4, 'RECEPCION', 'VALIDAR_MERCANCIA', 'Validar mercancía recibida y actualizar costos'),
(5, 'PROVEEDORES', 'GESTION_ENTREGAS', 'Consultar pedidos asignados y programar fecha de entrega'),
(6, 'COCINA', 'PROPONER_MENU', 'Consultar disponibilidad y proponer modificaciones al menú'),
(7, 'SUPERVISION', 'EMITIR_PEDIDOS_Y_MENU', 'Emitir pedidos a proveedores y autorizar cambios de menú'),
(8, 'GERENCIA', 'REPORTES_CONSOLIDADOS', 'Consultar reportes consolidados de inventario y mermas'),
(9, 'ADMIN', 'GESTION_USUARIOS_ROLES', 'Administrar cuentas, roles, permisos y bitácora');

INSERT INTO rol_permiso (id_rol, id_permiso) VALUES
(1,1),(1,2),(1,3),(1,4),(1,8),
(2,5),
(3,6),
(4,7),
(5,8),
(6,9);

-- Usuarios de prueba (Contraseña inicial: 123456 — verificada automáticamente en auth.php)
INSERT INTO usuarios (id_usuario, id_rol, nombre, correo, password_hash, activo) VALUES
(1, 1, 'Carlos López', 'carlos@restaurante.mx', 'DEMO_123456', TRUE),
(2, 2, 'Distribuidora Central S.A.', 'ventas@central.mx', 'DEMO_123456', TRUE),
(3, 3, 'Miguel Torres', 'miguel@restaurante.mx', 'DEMO_123456', TRUE),
(4, 4, 'Laura Méndez', 'laura@restaurante.mx', 'DEMO_123456', TRUE),
(5, 5, 'Roberto Gómez (Gerente)', 'gerente@restaurante.mx', 'DEMO_123456', TRUE),
(6, 6, 'Admin Sistema', 'admin@restaurante.mx', 'DEMO_123456', TRUE);

INSERT INTO proveedores (id_proveedor, id_usuario, razon_social, telefono, correo_contacto, activo) VALUES
(1, 2, 'Distribuidora Central S.A.', '5512345678', 'ventas@central.mx', TRUE);

INSERT INTO ingredientes (id_ingrediente, nombre, categoria, unidad_medida, existencia_actual, tope_minimo, costo_unitario, activo, baja_existencia) VALUES
(1, 'Arroz', 'Granos y Cereales', 'kg', 8.000, 10.000, 24.00, TRUE, TRUE),
(2, 'Pechuga de Pollo', 'Carnes y Aves', 'kg', 20.000, 12.000, 115.00, TRUE, FALSE),
(3, 'Leche Entera', 'Lácteos', 'L', 12.000, 12.000, 28.50, TRUE, TRUE),
(4, 'Aceite Vegetal', 'Abarrotes', 'L', 18.000, 10.000, 42.00, TRUE, FALSE),
(5, 'Crema Ácida', 'Lácteos', 'L', 4.000, 5.000, 48.00, TRUE, TRUE),
(6, 'Salmón Fresco', 'Pescados y Mariscos', 'kg', 1.000, 5.000, 320.00, TRUE, TRUE),
(7, 'Vegetales Frescos', 'Verduras', 'kg', 18.000, 8.000, 35.00, TRUE, FALSE);

INSERT INTO solicitudes_compra (id_solicitud, id_usuario_solicitante, estado, observaciones) VALUES
(1, 1, 'PENDIENTE', 'Reposición urgente por baja existencia de Arroz y Leche Entera.');

INSERT INTO detalle_solicitud_compra (id_solicitud, id_ingrediente, cantidad_sugerida) VALUES
(1, 1, 15.000),
(1, 3, 20.000);

INSERT INTO pedidos_proveedor (id_pedido, id_proveedor, id_usuario_emisor, fecha_emision, fecha_estimada_entrega, estado) VALUES
(1, 1, 4, '2026-12-01 09:00:00', NULL, 'PENDIENTE_PROGRAMAR'),
(2, 1, 4, '2026-11-28 10:00:00', '2026-12-04', 'PROGRAMADO');

INSERT INTO detalle_pedido_proveedor (id_pedido, id_ingrediente, cantidad_solicitada, costo_unitario_pactado) VALUES
(1, 1, 15.000, 24.00),
(1, 3, 20.000, 28.50),
(2, 2, 20.000, 115.00);

INSERT INTO menus (id_menu, id_usuario_supervisor, tiempo_comida, nombre_platillo, descripcion, precio_general, activo) VALUES
(1, 4, 'DESAYUNO', 'Chilaquiles Verdes con Pollo', 'Totopos bañados en salsa verde con pechuga deshebrada y crema.', 115.00, TRUE),
(2, 4, 'COMIDA', 'Bowl Vegetariano de Arroz y Vegetales', 'Arroz blanco al vapor con mezcla de vegetales salteados.', 125.00, TRUE),
(3, 4, 'CENA', 'Salmón a la Plancha', 'Filete de salmón fresco con guarnición de vegetales.', 245.00, TRUE);

INSERT INTO propuestas_menu (id_propuesta, id_usuario_chef, tiempo_comida, platillo_propuesto, justificacion_disponibilidad, estado) VALUES
(1, 3, 'CENA', 'Suspender temporalmente Salmón a la Plancha', 'Existencia actual de salmón es de 1 kg (tope mínimo 5 kg). Insuficiente para demanda de cena.', 'PENDIENTE');
