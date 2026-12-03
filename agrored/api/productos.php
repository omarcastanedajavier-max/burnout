<?php
require_once 'conexion.php';

$accion = $_GET['accion'] ?? 'listar_catalogo';

// Activar membresía del productor (simulada para el hackathon)
if ($accion === 'activar_membresia' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_SESSION['usuario']) || $_SESSION['usuario']['rol'] !== 'productor') {
        echo json_encode(['ok' => false, 'mensaje' => 'No autorizado']);
        exit;
    }
    $pid = $_SESSION['usuario']['id'];
    $monto = 250.00;

    $pdo->beginTransaction();
    $pdo->prepare("UPDATE usuarios SET membresia_activa = 1 WHERE id = ?")->execute([$pid]);
    $pdo->prepare("INSERT INTO membresias (productor_id, monto) VALUES (?, ?)")->execute([$pid, $monto]);
    $pdo->commit();

    $_SESSION['usuario']['membresia_activa'] = 1;
    echo json_encode(['ok' => true, 'mensaje' => 'Membresía activada. Ya puedes publicar tus productos.']);
    exit;
}

// Alta o Edición de producto (solo productores con membresía activa)
if ($accion === 'guardar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_SESSION['usuario']) || $_SESSION['usuario']['rol'] !== 'productor') {
        echo json_encode(['ok' => false, 'mensaje' => 'No autorizado']);
        exit;
    }
    $pid = $_SESSION['usuario']['id'];
    $municipio = $_SESSION['usuario']['municipio'];

    // Validar membresía
    $stmtMem = $pdo->prepare("SELECT membresia_activa FROM usuarios WHERE id = ?");
    $stmtMem->execute([$pid]);
    if (!$stmtMem->fetchColumn()) {
        echo json_encode(['ok' => false, 'mensaje' => 'Debes activar tu membresía antes de publicar.']);
        exit;
    }

    $id          = (int)($_POST['id'] ?? 0);
    $nombre      = trim($_POST['nombre'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $precio      = (float)($_POST['precio_caja'] ?? 0);
    $cajas       = (int)($_POST['cajas_disponibles'] ?? 0);

    if (!$nombre || $precio <= 0 || $cajas < 0) {
        echo json_encode(['ok' => false, 'mensaje' => 'Verifica nombre, precio y cajas disponibles.']);
        exit;
    }

    // Procesar foto si se subió
    $foto_url = null;
    if (!empty($_FILES['foto']['name'])) {
        $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            $nombreArchivo = 'prod_' . $pid . '_' . time() . '.' . $ext;
            $rutaDestino = '../uploads/' . $nombreArchivo;
            if (move_uploaded_file($_FILES['foto']['tmp_name'], $rutaDestino)) {
                $foto_url = 'uploads/' . $nombreArchivo;
            }
        }
    }

    if ($id > 0) {
        if ($foto_url) {
            $stmt = $pdo->prepare("UPDATE productos SET nombre=?, descripcion=?, precio_caja=?, cajas_disponibles=?, foto_url=? WHERE id=? AND productor_id=?");
            $stmt->execute([$nombre, $descripcion, $precio, $cajas, $foto_url, $id, $pid]);
        } else {
            $stmt = $pdo->prepare("UPDATE productos SET nombre=?, descripcion=?, precio_caja=?, cajas_disponibles=? WHERE id=? AND productor_id=?");
            $stmt->execute([$nombre, $descripcion, $precio, $cajas, $id, $pid]);
        }
        echo json_encode(['ok' => true, 'mensaje' => 'Producto actualizado.']);
    } else {
        $rutaFinal = $foto_url ?? 'https://via.placeholder.com/400x250?text=Producto+Agricola';
        $stmt = $pdo->prepare("INSERT INTO productos (productor_id, nombre, descripcion, precio_caja, cajas_disponibles, municipio, foto_url, es_prueba) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
        $stmt->execute([$pid, $nombre, $descripcion, $precio, $cajas, $municipio, $rutaFinal]);
        echo json_encode(['ok' => true, 'mensaje' => 'Producto publicado en el catálogo.']);
    }
    exit;
}

// Baja de producto
if ($accion === 'eliminar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $pid = $_SESSION['usuario']['id'] ?? 0;
    $id  = (int)($_POST['id'] ?? 0);
    $stmt = $pdo->prepare("DELETE FROM productos WHERE id = ? AND productor_id = ?");
    $stmt->execute([$id, $pid]);
    echo json_encode(['ok' => true]);
    exit;
}

// Listar productos del productor logueado
if ($accion === 'mis_productos') {
    $pid = $_SESSION['usuario']['id'] ?? 0;
    $stmt = $pdo->prepare("SELECT * FROM productos WHERE productor_id = ? ORDER BY id DESC");
    $stmt->execute([$pid]);
    echo json_encode(['ok' => true, 'productos' => $stmt->fetchAll()]);
    exit;
}

// Catálogo público/comprador con filtro por municipio y nombre
if ($accion === 'listar_catalogo') {
    $municipio = trim($_GET['municipio'] ?? '');
    $busqueda  = trim($_GET['q'] ?? '');

    $sql = "SELECT p.*, u.nombre AS productor_nombre 
            FROM productos p 
            JOIN usuarios u ON p.productor_id = u.id 
            WHERE p.cajas_disponibles > 0";
    $params = [];

    if ($municipio !== '') {
        $sql .= " AND p.municipio = ?";
        $params[] = $municipio;
    }
    if ($busqueda !== '') {
        $sql .= " AND (p.nombre LIKE ? OR p.descripcion LIKE ?)";
        $params[] = "%$busqueda%";
        $params[] = "%$busqueda%";
    }

    $sql .= " ORDER BY p.id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    echo json_encode(['ok' => true, 'productos' => $stmt->fetchAll()]);
    exit;
}
?>