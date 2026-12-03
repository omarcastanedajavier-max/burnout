<?php
require_once 'conexion.php';

if (!isset($_SESSION['usuario'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'mensaje' => 'Inicia sesión para usar el chat.']);
    exit;
}

$miId   = (int)$_SESSION['usuario']['id'];
$accion = $_GET['accion'] ?? '';

// Enviar un mensaje
if ($accion === 'enviar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $destinatarioId = (int)($_POST['destinatario_id'] ?? 0);
    $productoId     = !empty($_POST['producto_id']) ? (int)$_POST['producto_id'] : null;
    $mensaje        = trim($_POST['mensaje'] ?? '');

    if ($destinatarioId <= 0 || $mensaje === '') {
        echo json_encode(['ok' => false, 'mensaje' => 'Escribe un mensaje válido.']);
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO mensajes (producto_id, remitente_id, destinatario_id, mensaje) VALUES (?, ?, ?, ?)");
    $stmt->execute([$productoId, $miId, $destinatarioId, $mensaje]);

    echo json_encode(['ok' => true]);
    exit;
}

// Leer conversación entre el usuario actual y otro usuario
if ($accion === 'historial') {
    $otroId = (int)($_GET['otro_id'] ?? 0);

    $stmt = $pdo->prepare("SELECT m.id, m.remitente_id, m.destinatario_id, m.mensaje, m.creado_en,
                                  u.nombre AS remitente_nombre
                           FROM mensajes m
                           JOIN usuarios u ON m.remitente_id = u.id
                           WHERE (m.remitente_id = ? AND m.destinatario_id = ?)
                              OR (m.remitente_id = ? AND m.destinatario_id = ?)
                           ORDER BY m.id ASC");
    $stmt->execute([$miId, $otroId, $otroId, $miId]);

    echo json_encode(['ok' => true, 'mensajes' => $stmt->fetchAll(), 'mi_id' => $miId]);
    exit;
}

// Listar personas que han escrito o con quienes hay chat (para el panel del productor)
if ($accion === 'conversaciones') {
    $stmt = $pdo->prepare("SELECT DISTINCT u.id, u.nombre, u.municipio
                           FROM usuarios u
                           JOIN mensajes m ON (m.remitente_id = u.id AND m.destinatario_id = ?)
                                           OR (m.destinatario_id = u.id AND m.remitente_id = ?)
                           WHERE u.id != ?");
    $stmt->execute([$miId, $miId, $miId]);

    echo json_encode(['ok' => true, 'contactos' => $stmt->fetchAll()]);
    exit;
}
?>