<?php
require_once 'conexion.php';

if (!isset($_SESSION['usuario']) || $_SESSION['usuario']['rol'] !== 'dueno') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'mensaje' => 'Acceso restringido al dueño']);
    exit;
}

$ingresosMembresias = (float)$pdo->query("SELECT COALESCE(SUM(monto), 0) FROM membresias")->fetchColumn();
$totalMembresiasPagadas = (int)$pdo->query("SELECT COUNT(*) FROM membresias")->fetchColumn();

$ingresosComisionesLiberadas = (float)$pdo->query("SELECT COALESCE(SUM(ganancia_plataforma), 0) FROM pedidos WHERE dinero_liberado = 1")->fetchColumn();
$comisionesPendientesLiberar = (float)$pdo->query("SELECT COALESCE(SUM(ganancia_plataforma), 0) FROM pedidos WHERE dinero_liberado = 0 AND estado != 'cancelado'")->fetchColumn();

$stmtMov = $pdo->query("SELECT pe.id, pe.cantidad_cajas, pe.subtotal, pe.porcentaje_comision,
                               pe.ganancia_plataforma, pe.estado, pe.dinero_liberado,
                               pr.nombre AS producto_nombre, pr.municipio,
                               prod.nombre AS productor_nombre
                        FROM pedidos pe
                        JOIN productos pr ON pe.producto_id = pr.id
                        JOIN usuarios prod ON pe.productor_id = prod.id
                        ORDER BY pe.id DESC");
$movimientos = $stmtMov->fetchAll();

echo json_encode([
    'ok' => true,
    'resumen' => [
        'membresias_total'      => round($ingresosMembresias, 2),
        'membresias_cantidad'   => $totalMembresiasPagadas,
        'comisiones_liberadas'  => round($ingresosComisionesLiberadas, 2),
        'comisiones_retenidas'  => round($comisionesPendientesLiberar, 2),
        'ganancia_total_neta'   => round($ingresosMembresias + $ingresosComisionesLiberadas, 2)
    ],
    'movimientos' => $movimientos
]);
?>