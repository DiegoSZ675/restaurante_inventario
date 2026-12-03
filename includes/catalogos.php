<?php
// includes/catalogos.php - Catálogo oficial de Mensajes (Tabla 7) y Errores (Tabla 8)
declare(strict_types=1);

const MENSAJES = [
    'MSG-01' => 'MSG-01: Ingrediente registrado correctamente en el catálogo de inventario.',
    'MSG-02' => 'MSG-02: Los datos del ingrediente se actualizaron satisfactoriamente.',
    'MSG-03' => 'MSG-03: Entrada de inventario registrada; las existencias y costos han sido actualizados.',
    'MSG-04' => 'MSG-04: Salida de inventario hacia cocina registrada correctamente.',
    'MSG-05' => 'MSG-05: Merma registrada correctamente; el saldo disponible ha sido descontado.',
    'MSG-06' => 'MSG-06: Tope mínimo actualizado; el sistema ha recalculado el estado de existencias.',
    'MSG-07' => 'MSG-07: Alerta: Uno o más ingredientes han alcanzado o descendido de su tope mínimo.',
    'MSG-08' => 'MSG-08: Solicitud de compra generada y enviada al supervisor de cocina para su revisión.',
    'MSG-09' => 'MSG-09: Pedido a proveedor emitido correctamente y disponible en el portal del proveedor.',
    'MSG-10' => 'MSG-10: Fecha estimada de entrega registrada satisfactoriamente para el pedido seleccionado.',
    'MSG-11' => 'MSG-11: Mercancía validada correctamente; el pedido ha sido marcado como recibido.',
    'MSG-12' => 'MSG-12: Reporte generado correctamente conforme a los filtros seleccionados.',
];

const ERRORES = [
    'ERR-01' => 'ERR-01: Usuario o contraseña incorrectos. Verifique sus credenciales e intente nuevamente.',
    'ERR-02' => 'ERR-02: No cuenta con los permisos necesarios para realizar esta operación.',
    'ERR-03' => 'ERR-03: Ya existe un ingrediente registrado con ese nombre en el catálogo.',
    'ERR-04' => 'ERR-04: Complete todos los campos obligatorios con valores numéricos válidos mayores o iguales a cero.',
    'ERR-05' => 'ERR-05: La cantidad solicitada supera la existencia actual disponible en almacén.',
    'ERR-06' => 'ERR-06: No es posible registrar una merma superior a la existencia física disponible.',
    'ERR-07' => 'ERR-07: El costo unitario del ingrediente debe ser un valor numérico mayor a cero.',
    'ERR-08' => 'ERR-08: La fecha programada de entrega no puede ser anterior a la fecha de emisión del pedido.',
    'ERR-09' => 'ERR-09: Este pedido ya fue validado anteriormente y no admite nuevas recepciones.',
    'ERR-10' => 'ERR-10: Ocurrió un error interno al procesar la operación. Intente nuevamente más tarde.',
];