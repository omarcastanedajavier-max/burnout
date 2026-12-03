<?php
require_once 'conexion.php';

$accion = $_GET['accion'] ?? '';

function calcularComisionOculta(int $cajas): float {
    // A mayor volumen de cajas, menor porcentaje (entre 8% y 17%)
    if ($cajas >= 200) return 8.00;
    if ($cajas >= 120) return 10.50;
    if ($cajas >= 60)  return 13.00;
    if ($cajas >= 25)  return 15.00;
    return 17.00;
}

// Comprador crea solicitud de pedido
if ($accion === 'crear' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_SESSION['usuario']) || $_SESSION['usuario']['rol'] !== 'comprador') {
        http_response_code(403);
        echo json_encode(['ok' => false, 'mensaje' => 'Solo compradores pueden solicitar pedidos.']);
        exit;
    }

    $comprador_id = $_SESSION['usuario']['id'];
    $producto_id  = (int)($_POST['producto_id'] ?? 0);
    $cajas        = (int)($_POST['cantidad_cajas'] ?? 0);

    $stmt = $pdo->prepare("SELECT * FROM productos WHERE id = ?");
    $stmt->execute([$producto_id]);
    $prod = $stmt->fetch();

    if (!$prod || $cajas <= 0 || $cajas > (int)$prod['cajas_disponibles']) {
        echo json_encode(['ok' => false, 'mensaje' => 'Cantidad inválida o superior a las cajas disponibles.']);
        exit;
    }

    $subtotal = round($cajas * (float)$prod['precio_caja'], 2);
    $pct      = calcularComisionOculta($cajas);
    $ganancia = round($subtotal * ($pct / 100), 2);
    $netoProd = round($subtotal - $ganancia, 2);

    $stmtIns = $pdo->prepare("INSERT INTO pedidos 
        (producto_id, comprador_id, productor_id, cantidad_cajas, subtotal, porcentaje_comision, ganancia_plataforma, pago_neto_productor, estado, dinero_liberado)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pendiente', 0)");
    $stmtIns->execute([
        $producto_id,
        $comprador_id,
        $prod['productor_id'],
        $cajas,
        $subtotal,
        $pct,
        $ganancia,
        $netoProd
    ]);

    echo json_encode(['ok' => true, 'mensaje' => 'Solicitud enviada al productor.']);
    exit;
}

// Listar pedidos del comprador
if ($accion === 'mis_compras') {
    if (!isset($_SESSION['usuario']) || $_SESSION['usuario']['rol'] !== 'comprador') {
        echo json_encode(['ok' => false]);
        exit;
    }
    $cid = $_SESSION['usuario']['id'];
    $stmt = $pdo->prepare("SELECT pe.id, pe.cantidad_cajas, pe.subtotal, pe.estado, pe.creado_en,
                                  pr.nombre AS producto_nombre, pr.municipio,
                                  c.alias_unidad, c.tamano
                           FROM pedidos pe
                           JOIN productos pr ON pe.producto_id = pr.id
                           LEFT JOIN camiones c ON pe.camion_id = c.id
                           WHERE pe.comprador_id = ?
                           ORDER BY pe.id DESC");
    $stmt->execute([$cid]);
    echo json_encode(['ok' => true, 'pedidos' => $stmt->fetchAll()]);
    exit;
}

// Listar pedidos recibidos por el productor + camiones aptos según capacidad
if ($accion === 'recibidos_productor') {
    if (!isset($_SESSION['usuario']) || $_SESSION['usuario']['rol'] !== 'productor') {
        echo json_encode(['ok' => false]);
        exit;
    }
    $pid = $_SESSION['usuario']['id'];

    $stmt = $pdo->prepare("SELECT pe.id, pe.cantidad_cajas, pe.subtotal, pe.camion_id, pe.estado, pe.dinero_liberado,
                                  pr.nombre AS producto_nombre,
                                  u.nombre AS comprador_nombre, u.municipio AS comprador_municipio
                           FROM pedidos pe
                           JOIN productos pr ON pe.producto_id = pr.id
                           JOIN usuarios u ON pe.comprador_id = u.id
                           WHERE pe.productor_id = ?
                           ORDER BY pe.id DESC");
    $stmt->execute([$pid]);
    $pedidos = $stmt->fetchAll();

    $stmtCam = $pdo->prepare("SELECT id, alias_unidad, tamano, capacidad_cajas FROM camiones WHERE productor_id = ? ORDER BY capacidad_cajas ASC");
    $stmtCam->execute([$pid]);
    $camiones = $stmtCam->fetchAll();

    echo json_encode(['ok' => true, 'pedidos' => $pedidos, 'camiones' => $camiones]);
    exit;
}

// Actualizar camión asignado y/o estado del pedido
if ($accion === 'actualizar_estado' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_SESSION['usuario']) || $_SESSION['usuario']['rol'] !== 'productor') {
        echo json_encode(['ok' => false, 'mensaje' => 'No autorizado']);
        exit;
    }

    $pid       = $_SESSION['usuario']['id'];
    $pedido_id = (int)($_POST['pedido_id'] ?? 0);
    $camion_id = !empty($_POST['camion_id']) ? (int)$_POST['camion_id'] : null;
    $estado    = $_POST['estado'] ?? 'pendiente';

    if (!in_array($estado, ['pendiente', 'en_camino', 'completado', 'cancelado'])) {
        echo json_encode(['ok' => false, 'mensaje' => 'Estado no válido.']);
        exit;
    }

    $pdo->beginTransaction();

    $stmtP = $pdo->prepare("SELECT * FROM pedidos WHERE id = ? AND productor_id = ? FOR UPDATE");
    $stmtP->execute([$pedido_id, $pid]);
    $pedido = $stmtP->fetch();

    if (!$pedido) {
        $pdo->rollBack();
        echo json_encode(['ok' => false, 'mensaje' => 'Pedido no encontrado.']);
        exit;
    }

    // Validar capacidad del camión si se eligió uno
    if ($camion_id !== null) {
        $stmtC = $pdo->prepare("SELECT capacidad_cajas FROM camiones WHERE id = ? AND productor_id = ?");
        $stmtC->execute([$camion_id, $pid]);
        $cap = $stmtC->fetchColumn();
        if ($cap === false || (int)$cap < (int)$pedido['cantidad_cajas']) {
            $pdo->rollBack();
            echo json_encode(['ok' => false, 'mensaje' => 'El camión seleccionado no tiene suficiente capacidad para esas cajas.']);
            exit;
        }
    }

    $liberado = (int)$pedido['dinero_liberado'];

    // Al concretarse la venta ('completado'), se libera el dinero y se descuentan cajas
    if ($estado === 'completado' && $pedido['estado'] !== 'completado') {
        $stmtProd = $pdo->prepare("UPDATE productos SET cajas_disponibles = GREATEST(0, cajas_disponibles - ?) WHERE id = ?");
        $stmtProd->execute([$pedido['cantidad_cajas'], $pedido['producto_id']]);
        $liberado = 1;
    }

    $stmtUpd = $pdo->prepare("UPDATE pedidos SET camion_id = ?, estado = ?, dinero_liberado = ? WHERE id = ?");
    $stmtUpd->execute([$camion_id, $estado, $liberado, $pedido_id]);

    $pdo->commit();
    echo json_encode(['ok' => true, 'mensaje' => 'Pedido actualizado.']);
    exit;
}
?>