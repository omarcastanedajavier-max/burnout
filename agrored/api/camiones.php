<?php
require_once 'conexion.php';

if (!isset($_SESSION['usuario']) || $_SESSION['usuario']['rol'] !== 'productor') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'mensaje' => 'No autorizado']);
    exit;
}

$productor_id = $_SESSION['usuario']['id'];
$accion = $_GET['accion'] ?? 'listar';

if ($accion === 'crear' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $alias     = trim($_POST['alias_unidad'] ?? '');
    $tamano    = $_POST['tamano'] ?? '';
    $capacidad = (int)($_POST['capacidad_cajas'] ?? 0);
    $placas    = trim($_POST['placas'] ?? '');

    if (!$alias || !in_array($tamano, ['pequeno', 'mediano', 'grande']) || $capacidad <= 0) {
        echo json_encode(['ok' => false, 'mensaje' => 'Datos de unidad inválidos.']);
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO camiones (productor_id, alias_unidad, tamano, capacidad_cajas, placas) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$productor_id, $alias, $tamano, $capacidad, $placas]);
    echo json_encode(['ok' => true, 'mensaje' => 'Unidad registrada correctamente.']);
    exit;
}

if ($accion === 'listar') {
    $stmt = $pdo->prepare("SELECT * FROM camiones WHERE productor_id = ? ORDER BY capacidad_cajas ASC");
    $stmt->execute([$productor_id]);
    echo json_encode(['ok' => true, 'camiones' => $stmt->fetchAll()]);
    exit;
}

if ($accion === 'eliminar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $stmt = $pdo->prepare("DELETE FROM camiones WHERE id = ? AND productor_id = ?");
    $stmt->execute([$id, $productor_id]);
    echo json_encode(['ok' => true]);
    exit;
}
?>