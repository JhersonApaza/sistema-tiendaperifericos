<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'assets/phpMailer/Exception.php';
require 'assets/phpMailer/PHPMailer.php';
require 'assets/phpMailer/SMTP.php';

require_once 'models/Usuario.php';

class AuthController {
    private const UMBRAL_ROSTRO = 0.52;
    /** Usuario administrador por convención (mismo criterio que en BD y limpieza OTP). */
    private const ADMIN_USER_ID = 1;
    /** Correo donde recibes alertas (duplicados, etc.). Debe ser una bandeja que revises. */
    private const ADMIN_ALERT_EMAIL = 'sanchez.22.yas@gmail.com';

    private $modelo;

    public function __construct($pdo) {
        $this->modelo = new Usuario($pdo);
    }

    private function ipCliente(): string {
        return $_SERVER['REMOTE_ADDR'] ?? '';
    }

    private function configurarSMTP(PHPMailer $mail): void {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'sanchez.22.yas@gmail.com';
        $mail->Password   = 'gmrg obzi kldj uoht';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = 465;
        $mail->CharSet    = 'UTF-8';
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ],
        ];
        $mail->setFrom('sanchez.22.yas@gmail.com', 'Sistema Login');
    }

    /** Política mínima de contraseña en registro (servidor). */
    private function analizarPassword(string $p): array {
        $ok = strlen($p) >= 8 && preg_match('/[a-z]/', $p) && preg_match('/[A-Z]/', $p) && preg_match('/[0-9]/', $p);
        return ['ok' => $ok];
    }

    private function notificarIntentoRegistroDuplicado(string $usuarioIntento, string $correoIntento): void {
        $mail = new PHPMailer(true);
        try {
            $this->configurarSMTP($mail);
            $mail->addAddress(self::ADMIN_ALERT_EMAIL, 'Administrador');
            $mail->isHTML(true);
            $mail->Subject = 'ALERTA: Intento de registro duplicado';
            date_default_timezone_set('America/Lima');
            $fecha = date('d-m-Y H:i:s');
            $ip = htmlspecialchars($this->ipCliente(), ENT_QUOTES, 'UTF-8');
            $mail->Body = "<h2>Incidente de duplicidad</h2>
                <p>Se intentó registrar un usuario o correo que ya existe.</p>
                <p><b>Usuario intentado:</b> " . htmlspecialchars($usuarioIntento, ENT_QUOTES, 'UTF-8') . "<br>
                <b>Correo intentado:</b> " . htmlspecialchars($correoIntento, ENT_QUOTES, 'UTF-8') . "<br>
                <b>Fecha:</b> {$fecha}<br>
                <b>IP:</b> {$ip}</p>";
            $mail->send();
        } catch (Exception $e) {
            error_log('Mail duplicado admin: ' . $e->getMessage());
        }
    }

    private function distanciaDescriptores(array $a, array $b): ?float {
        if (count($a) !== 128 || count($b) !== 128) {
            return null;
        }
        $s = 0.0;
        for ($i = 0; $i < 128; $i++) {
            $d = (float) $a[$i] - (float) $b[$i];
            $s += $d * $d;
        }
        return sqrt($s);
    }

    private function normalizarDescriptor(?string $json): ?array {
        if ($json === null || trim($json) === '') {
            return null;
        }
        $d = json_decode($json, true);
        if (!is_array($d) || count($d) !== 128) {
            return null;
        }
        foreach ($d as $v) {
            if (!is_numeric($v)) {
                return null;
            }
        }
        return array_map('floatval', $d);
    }

    /**
     * Genera OTP, guarda sesión temporal y envía correo; redirige a verificación.
     * Quita sesión plena anterior para que siempre haya que validar OTP al entrar.
     */
    private function enviarOtpYRedirigir(array $user, string $detalleLog): void {
        $uid = (int) ($user['id'] ?? 0);
        $adminOtpHecho = (int) ($user['admin_otp_completado'] ?? 0);
        if ($uid === self::ADMIN_USER_ID && $adminOtpHecho === 1) {
            unset($_SESSION['temp_user_id']);
            $_SESSION['user_id'] = self::ADMIN_USER_ID;
            $this->modelo->limpiarOTP(self::ADMIN_USER_ID);
            $this->modelo->registrarAcceso(self::ADMIN_USER_ID, 'login_ok', $detalleLog . ' (admin, sin OTP tras primera verificación)', $this->ipCliente());
            $_SESSION['toast_ok'] = 'Sesión iniciada correctamente.';
            header('Location: index.php?action=dashboard');
            exit;
        }

        unset($_SESSION['user_id']);
        $otp = random_int(100000, 999999);
        $expiracion = date("Y-m-d H:i:s", strtotime('+5 minutes'));
        $this->modelo->actualizarOTP($otp, $expiracion, (int) $user['id']);
        $_SESSION['temp_user_id'] = (int) $user['id'];

        $correoDestino = trim((string) ($user['correo'] ?? ''));
        if ($correoDestino === '' || !filter_var($correoDestino, FILTER_VALIDATE_EMAIL)) {
            $this->modelo->limpiarOTP((int) $user['id']);
            unset($_SESSION['temp_user_id']);
            $_SESSION['toast_warn'] = 'Tu cuenta no tiene un correo válido. Registra un correo real en la base de datos o crea el usuario de nuevo con correo.';
            header('Location: index.php?action=login');
            exit;
        }

        $this->modelo->registrarAcceso((int) $user['id'], 'otp_enviado', $detalleLog, $this->ipCliente());

        $mail = new PHPMailer(true);
        try {
            $this->configurarSMTP($mail);
            $mail->addAddress($correoDestino);
            $mail->isHTML(true);
            $mail->Subject = 'Codigo de Seguridad OTP';
            $mail->Body    = "Su codigo de seguridad es: <b>$otp</b>";
            $mail->send();
            $_SESSION['toast_ok'] = 'Te enviamos un código de 6 dígitos. Revísalo en tu correo (también en spam).';
            header('Location: index.php?action=verificar');
            exit;
        } catch (Exception $e) {
            error_log('PHPMailer OTP: ' . $e->getMessage());
            $this->modelo->limpiarOTP((int) $user['id']);
            unset($_SESSION['temp_user_id']);
            $_SESSION['toast_warn'] = 'Error al enviar el correo. Revisa la contraseña de aplicación de Gmail y el log de PHP.';
            header('Location: index.php?action=login');
            exit;
        }
    }

    public function loginFace(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php');
            exit;
        }
        $vec = $this->normalizarDescriptor($_POST['face_descriptor'] ?? null);
        if ($vec === null) {
            $_SESSION['toast_warn'] = 'Descriptor facial inválido. Intenta capturar de nuevo.';
        } else {
            $mejorId = null;
            $mejorDist = PHP_FLOAT_MAX;
            foreach ($this->modelo->listarConDescriptorFacial() as $fila) {
                $almacenado = $this->normalizarDescriptor($fila['face_descriptor']);
                if ($almacenado === null) continue;
                $dist = $this->distanciaDescriptores($vec, $almacenado);
                if ($dist !== null && $dist < $mejorDist) {
                    $mejorDist = $dist;
                    $mejorId = (int) $fila['id'];
                }
            }
            if ($mejorId !== null && $mejorDist <= self::UMBRAL_ROSTRO) {
                $user = $this->modelo->obtenerUsuarioOtpPorId($mejorId);
                if ($user) {
                    $this->modelo->registrarAcceso($mejorId, 'login_facial_ok', 'Rostro reconocido; OTP enviado', $this->ipCliente());
                    $this->enviarOtpYRedirigir($user, 'Código OTP tras reconocimiento facial');
                } else {
                    $_SESSION['toast_warn'] = 'No se pudo cargar la cuenta. Intenta de nuevo.';
                }
            } else {
                $_SESSION['toast_warn'] = 'No se reconoció el rostro o no coincide con ningún usuario registrado.';
                $this->modelo->registrarAcceso(null, 'login_facial_fallido', 'Rostro no reconocido', $this->ipCliente());
            }
        }
        require 'views/login/index.php';
    }

    public function login(): void {
        $this->modelo->eliminarUsuariosSinOtpVerificado();
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $usuario = $_POST['usuario'];
            $password = $_POST['password'];
            $user = $this->modelo->obtenerPorNombre($usuario);

            if ($user && password_verify($password, $user['password'])) {
                $this->enviarOtpYRedirigir($user, 'Código OTP tras validar contraseña');
            } else {
                $_SESSION['toast_warn'] = "Usuario o contraseña incorrectos.";
                $this->modelo->registrarAcceso(null, 'login_fallido', 'Usuario: ' . substr($usuario, 0, 40), $this->ipCliente());
            }
        }
        require 'views/login/index.php';
    }

    public function registro(): void {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $usuario = trim($_POST['usuario']);
            $correo = trim($_POST['correo']);
            $password = $_POST['password'];
            $confirm_password = $_POST['confirm_password'];

            if ($password !== $confirm_password) {
                $_SESSION['toast_warn'] = "Las contraseñas no coinciden.";
            } else {
                $pwdInfo = $this->analizarPassword($password);
                if (!$pwdInfo['ok']) {
                    $_SESSION['toast_warn'] = "La contraseña no cumple el nivel mínimo requerido.";
                } elseif ($this->modelo->existeUsuarioOCorreo($usuario, $correo)) {
                    $this->notificarIntentoRegistroDuplicado($usuario, $correo);
                    $this->modelo->registrarAcceso(null, 'registro_duplicado', "Usuario: {$usuario}, correo: {$correo}", $this->ipCliente());
                    $_SESSION['toast_warn'] = "El usuario o correo ya existen. Se notificó al administrador.";
                } else {
                    $faceJson = isset($_POST['face_descriptor']) ? trim((string) $_POST['face_descriptor']) : '';
                    $vec = $this->normalizarDescriptor($faceJson);
                    if ($vec === null) {
                        $_SESSION['toast_warn'] = "Debes capturar tu rostro antes de registrarte.";
                    } else {
                        $password_hash = password_hash($password, PASSWORD_BCRYPT);
                        $descriptorGuardar = json_encode($vec, JSON_UNESCAPED_UNICODE);
                        try {
                            if ($this->modelo->registrar($usuario, $correo, $password_hash, $descriptorGuardar)) {
                                $this->notificarAdmin($usuario, $correo);
                                $this->modelo->registrarAcceso(null, 'registro_ok', "Usuario: {$usuario}", $this->ipCliente());
                                $_SESSION['toast_ok'] = "Registro exitoso. Ya puedes iniciar sesión.";
                                header('Location: index.php?action=login');
                                exit;
                            }
                        } catch (PDOException $e) {
                            $_SESSION['toast_warn'] = "Error en el registro: " . ($e->getCode() == 23000 ? "Usuario duplicado." : "Fallo de base de datos.");
                        }
                    }
                }
            }
        }
        require 'views/registrar/registro.php';
    }

    public function verificarOtp(): void {
        if (!isset($_SESSION['temp_user_id'])) {
            header('Location: index.php');
            exit;
        }
        $this->modelo->eliminarUsuariosSinOtpVerificado();
        if (!$this->modelo->obtenerPorId((int) $_SESSION['temp_user_id'])) {
            unset($_SESSION['temp_user_id']);
            $_SESSION['toast_warn'] = 'Tu sesión de verificación expiró o la cuenta fue eliminada por no validar el OTP a tiempo.';
            header('Location: index.php');
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $otp_ingresado = $_POST['otp'];
            $id = $_SESSION['temp_user_id'];

            $user = $this->modelo->validarOTP($id, $otp_ingresado);

            if ($user) {
                $this->modelo->limpiarOTP($id);
                if ($id === self::ADMIN_USER_ID) $this->modelo->marcarAdminOtpCompletado($id);
                $_SESSION['user_id'] = $id;
                unset($_SESSION['temp_user_id']);
                $this->modelo->registrarAcceso($id, 'login_otp_ok', 'OTP validado correctamente', $this->ipCliente());
                $_SESSION['toast_ok'] = 'Sesión iniciada correctamente.';
                header('Location: index.php?action=dashboard');
                exit;
            }
            $_SESSION['toast_warn'] = "Código inválido o expirado.";
            $this->modelo->registrarAcceso($id, 'otp_fallido', 'Código incorrecto o expirado', $this->ipCliente());
        }
        require 'views/verificar_OTP/verificar_otp.php';
    }

    /** Panel analítico + limpieza OTP vencido */
    public function dashboard(): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: index.php');
            exit;
        }

        $eliminados = $this->modelo->eliminarUsuariosSinOtpVerificado();
        if ($eliminados > 0) {
            $_SESSION['toast_warn'] = "Se eliminaron {$eliminados} cuenta(s) que no validaron el OTP a tiempo (plazo vencido).";
        }

        $sessionUid = (int) $_SESSION['user_id'];
        $esAdmin = ($sessionUid === self::ADMIN_USER_ID);

        // Todos los usuarios ven la lista completa de usuarios (Requerimiento 6)
        $usuarios = $this->modelo->listarResumenUsuarios();
        
        if ($esAdmin) {
            $porDia = $this->modelo->conteoAccesosPorDia(14);
            $porTipo = $this->modelo->conteoAccesosPorTipo(30);
        } else {
            $porDia = $this->modelo->conteoAccesosPorDiaUsuario($sessionUid, 14);
            $porTipo = $this->modelo->conteoAccesosPorTipoUsuario($sessionUid, 30);
        }

        $labelsDia = [];
        $dataDia = [];
        foreach ($porDia as $row) {
            $labelsDia[] = $row['dia'];
            $dataDia[] = (int) $row['total'];
        }

        $labelsTipo = [];
        $dataTipo = [];
        foreach ($porTipo as $row) {
            $labelsTipo[] = $row['tipo_evento'];
            $dataTipo[] = (int) $row['total'];
        }

        $es_admin = $esAdmin;
        require 'views/dashboard/dashboard.php';
    }

    private function notificarAdmin($nuevoUsuario, $correoUsuario): void {
        $mail = new PHPMailer(true);
        try {
            $this->configurarSMTP($mail);
            $mail->addAddress(self::ADMIN_ALERT_EMAIL, 'Administrador');
            $mail->addAddress($correoUsuario, $nuevoUsuario);

            date_default_timezone_set('America/Lima');
            $fecha_hora = date('d-m-Y H:i:s');

            $mail->isHTML(true);
            $mail->Subject = 'Nuevo Registro en el Sistema';
            $mail->Body    = "Se ha completado un nuevo registro.<br><br>
                              <b>Usuario:</b> {$nuevoUsuario}<br>
                              <b>Correo:</b> {$correoUsuario}<br>
                              <b>Fecha y Hora de registro:</b> {$fecha_hora}";

            $mail->send();
        } catch (Exception $e) {
            // silencioso
        }
    }
}
