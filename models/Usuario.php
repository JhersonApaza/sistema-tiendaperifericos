<?php
class Usuario {
    private $db;

    public function __construct($pdo) {
        $this->db = $pdo;
    }

    public function obtenerPorNombre($usuario) {
        $stmt = $this->db->prepare(
            "SELECT id, usuario, correo, password, face_descriptor,
                COALESCE(admin_otp_completado, 0) AS admin_otp_completado
             FROM usuarios WHERE usuario = ?"
        );
        $stmt->execute([$usuario]);
        return $stmt->fetch();
    }

    public function obtenerPorId(int $id): ?array {
        $stmt = $this->db->prepare("SELECT id FROM usuarios WHERE id = ?");
        $stmt->execute([$id]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** id + correo + usuario (p. ej. para enviar OTP tras login con rostro). */
    public function obtenerUsuarioOtpPorId(int $id): ?array {
        $stmt = $this->db->prepare(
            "SELECT id, usuario, correo, COALESCE(admin_otp_completado, 0) AS admin_otp_completado
             FROM usuarios WHERE id = ?"
        );
        $stmt->execute([$id]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** Marca que el admin (id 1) ya cumplió el OTP una vez; siguientes logins no lo pedirán. */
    public function marcarAdminOtpCompletado(int $id): void {
        if ($id !== 1) {
            return;
        }
        try {
            $this->db->prepare("UPDATE usuarios SET admin_otp_completado = 1 WHERE id = 1")->execute();
        } catch (PDOException $e) {
            // columna ausente en BD antigua
        }
    }

    public function existeUsuarioOCorreo(string $usuario, string $correo): bool {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM usuarios WHERE usuario = ? OR correo = ?");
        $stmt->execute([$usuario, $correo]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function actualizarOTP($otp, $expiracion, $id) {
        $update = $this->db->prepare("UPDATE usuarios SET otp_code = ?, otp_expiracion = ? WHERE id = ?");
        return $update->execute([$otp, $expiracion, $id]);
    }

    public function registrar($usuario, $correo, $password_hash, ?string $face_descriptor_json) {
        $stmt = $this->db->prepare("INSERT INTO usuarios (usuario, correo, password, face_descriptor) VALUES (?, ?, ?, ?)");
        return $stmt->execute([$usuario, $correo, $password_hash, $face_descriptor_json]);
    }

    public function validarOTP($id, $otp_ingresado) {
        $stmt = $this->db->prepare("SELECT * FROM usuarios WHERE id = ? AND otp_code = ? AND otp_expiracion > NOW()");
        $stmt->execute([$id, $otp_ingresado]);
        return $stmt->fetch();
    }

    public function limpiarOTP($id) {
        $stmt = $this->db->prepare("UPDATE usuarios SET otp_code = NULL, otp_expiracion = NULL WHERE id=?");
        return $stmt->execute([$id]);
    }

    public function listarConDescriptorFacial() {
        $stmt = $this->db->query("SELECT id, usuario, face_descriptor FROM usuarios WHERE face_descriptor IS NOT NULL AND TRIM(face_descriptor) <> ''");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Listado para dashboard (sin password). Requiere columna fecha_registro (ver script.sql). */
    public function listarResumenUsuarios(): array {
        $sql = "SELECT id, usuario, correo,
            IFNULL(fecha_registro, '') AS fecha_registro,
            (CASE WHEN otp_code IS NOT NULL AND otp_expiracion > NOW() THEN 1 ELSE 0 END) AS otp_activo,
            (CASE WHEN face_descriptor IS NOT NULL AND TRIM(face_descriptor) <> '' THEN 1 ELSE 0 END) AS tiene_rostro
            FROM usuarios ORDER BY id ASC";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Misma fila que listarResumenUsuarios, para un solo usuario (dashboard no admin). */
    public function obtenerResumenUsuarioPorId(int $id): ?array {
        $stmt = $this->db->prepare(
            "SELECT id, usuario, correo,
                IFNULL(fecha_registro, '') AS fecha_registro,
                (CASE WHEN otp_code IS NOT NULL AND otp_expiracion > NOW() THEN 1 ELSE 0 END) AS otp_activo,
                (CASE WHEN face_descriptor IS NOT NULL AND TRIM(face_descriptor) <> '' THEN 1 ELSE 0 END) AS tiene_rostro
             FROM usuarios WHERE id = ?"
        );
        $stmt->execute([$id]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    public function registrarAcceso(?int $usuarioId, string $tipoEvento, ?string $detalle, ?string $ip): void {
        try {
            $stmt = $this->db->prepare("INSERT INTO accesos_log (usuario_id, tipo_evento, detalle, ip) VALUES (?, ?, ?, ?)");
            $stmt->execute([$usuarioId, $tipoEvento, $detalle, $ip]);
        } catch (PDOException $e) {
            // tabla opcional en instalaciones viejas
        }
    }

    /** Accesos por día (últimos N días) para gráfico */
    public function conteoAccesosPorDia(int $dias = 14): array {
        try {
            $stmt = $this->db->query("SELECT DATE(creado) AS dia, COUNT(*) AS total FROM accesos_log
                WHERE creado >= DATE_SUB(CURDATE(), INTERVAL " . (int) $dias . " DAY)
                GROUP BY DATE(creado) ORDER BY dia ASC");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }

    /** Accesos por día solo del usuario (dashboard usuario). */
    public function conteoAccesosPorDiaUsuario(int $usuarioId, int $dias = 14): array {
        try {
            $stmt = $this->db->prepare(
                "SELECT DATE(creado) AS dia, COUNT(*) AS total FROM accesos_log
                 WHERE usuario_id = ? AND creado >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                 GROUP BY DATE(creado) ORDER BY dia ASC"
            );
            $stmt->execute([$usuarioId, $dias]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }

    /** Totales por tipo de evento (gráfico circular) */
    public function conteoAccesosPorTipo(int $dias = 30): array {
        try {
            $stmt = $this->db->query("SELECT tipo_evento, COUNT(*) AS total FROM accesos_log
                WHERE creado >= DATE_SUB(NOW(), INTERVAL " . (int) $dias . " DAY)
                GROUP BY tipo_evento ORDER BY total DESC");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }

    /** Eventos por tipo solo del usuario (dashboard usuario). */
    public function conteoAccesosPorTipoUsuario(int $usuarioId, int $dias = 30): array {
        try {
            $stmt = $this->db->prepare(
                "SELECT tipo_evento, COUNT(*) AS total FROM accesos_log
                 WHERE usuario_id = ? AND creado >= DATE_SUB(NOW(), INTERVAL ? DAY)
                 GROUP BY tipo_evento ORDER BY total DESC"
            );
            $stmt->execute([$usuarioId, $dias]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }

    /**
     * Elimina cuentas (excepto admin) que tenían OTP pendiente y ya venció el plazo sin validar.
     */
    public function eliminarUsuariosSinOtpVerificado(): int {
        try {
            $stmt = $this->db->exec("DELETE FROM usuarios WHERE otp_code IS NOT NULL AND otp_expiracion < NOW() AND id <> 1");
            return (int) $stmt;
        } catch (PDOException $e) {
            return 0;
        }
    }
}
