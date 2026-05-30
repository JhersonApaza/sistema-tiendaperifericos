<?php
session_start();
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: index.php');
    exit;
}
require_once 'config/conexion.php';
require_once 'controllers/AuthController.php';

$auth = new AuthController($pdo);
$action = $_GET['action'] ?? 'login';

if ($action === 'registro') {
    $auth->registro();
} elseif ($action === 'verificar') {
    $auth->verificarOtp();
} elseif ($action === 'login_face') {
    $auth->loginFace();
} elseif ($action === 'dashboard') {
    $auth->dashboard();
} else {
    $auth->login();
}
