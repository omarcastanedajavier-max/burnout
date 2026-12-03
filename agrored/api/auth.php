<?php
require_once 'conexion.php';

$accion = $_GET['accion'] ?? '';

if ($accion === 'registro' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre    = trim($_POST['nombre'] ?? '');
    $correo    = trim($_POST['correo'] ?? '');
    $password  = $_POST['password'] ?? '';
    $rol       = $_POST['rol'] ?? '';
    $municipio = $_POST['municipio'] ?? '';

    if (!$nombre || !$correo || !$password || !in_array($rol, ['productor', 'comprador'])) {
        echo json_encode(['ok' => false, 'mensaje' => 'Completa todos los campos correctamente.']);
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, correo, password, rol, municipio) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$nombre, $correo, $hash, $rol, $municipio]);
        echo json_encode(['ok' => true, 'mensaje' => 'Cuenta creada. Ahora puedes iniciar sesión.']);
    } catch (PDOException $e) {
        echo json_encode(['ok' => false, 'mensaje' => 'Ese correo ya está registrado.']);
    }
    exit;
}

if ($accion === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $correo   = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE correo = ?");
    $stmt->execute([$correo]);
    $usuario = $stmt->fetch();

    if ($usuario && password_verify($password, $usuario['password'])) {
        $_SESSION['usuario'] = [
            'id'               => $usuario['id'],
            'nombre'           => $usuario['nombre'],
            'rol'              => $usuario['rol'],
            'municipio'        => $usuario['municipio'],
            'membresia_activa' => $usuario['membresia_activa']
        ];

        $destino = match($usuario['rol']) {
            'productor' => 'productor.html',
            'comprador' => 'comprador.html',
            'dueno'     => 'dueno.html',
            default     => 'index.html'
        };

        echo json_encode(['ok' => true, 'destino' => $destino]);
    } else {
        echo json_encode(['ok' => false, 'mensaje' => 'Correo o contraseña incorrectos.']);
    }
    exit;
}

if ($accion === 'sesion') {
    if (isset($_SESSION['usuario'])) {
        // Refrescar estado de membresía desde BD por si acaba de pagarla
        $stmt = $pdo->prepare("SELECT membresia_activa FROM usuarios WHERE id = ?");
        $stmt->execute([$_SESSION['usuario']['id']]);
        $_SESSION['usuario']['membresia_activa'] = $stmt->fetchColumn();

        echo json_encode(['ok' => true, 'usuario' => $_SESSION['usuario']]);
    } else {
        echo json_encode(['ok' => false]);
    }
    exit;
}

if ($accion === 'logout') {
    session_destroy();
    echo json_encode(['ok' => true]);
    exit;
}
?>