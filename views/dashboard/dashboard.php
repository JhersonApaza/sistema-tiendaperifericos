<?php
if (!isset($usuarios)) {
    header('Location: index.php?action=dashboard');
    exit;
}
$es_admin = $es_admin ?? true;
$toastOk = $_SESSION['toast_ok'] ?? '';
$toastWarn = $_SESSION['toast_warn'] ?? '';
unset($_SESSION['toast_ok'], $_SESSION['toast_warn']);

$statTotal = count($usuarios);
$statOtp = 0;
$statRostro = 0;
foreach ($usuarios as $u) {
    if (!empty($u['otp_activo'])) {
        $statOtp++;
    }
    if (!empty($u['tiene_rostro'])) {
        $statRostro++;
    }
}
$statEventos14 = array_sum($dataDia ?? []);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard analítico</title>
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
</head>
<body class="dash-page">
    <div id="toast-container" class="toast-container" aria-live="polite"></div>

    <header class="dash-topbar">
        <div class="dash-topbar-brand">
            <span class="dash-topbar-logo" aria-hidden="true">PA</span>
            <div>
                <span class="dash-topbar-title">Panel analítico</span>
                <span class="dash-topbar-sub">Interacciones · Usuarios · Seguridad</span>
            </div>
        </div>
        <div class="dash-topbar-actions">
            <a href="index.php" class="dash-topbar-link">Inicio sesión</a>
            <a href="index.php?logout=1" class="dash-topbar-link dash-topbar-link--primary">Cerrar sesión</a>
        </div>
    </header>

    <main class="dash-main dash-main--wide">
        <section class="dash-hero">
            <div class="dash-hero-inner">
                <p class="dash-kicker"><?php echo $es_admin ? 'Resumen del sistema' : 'Tu panel'; ?></p>
                <h1 class="dash-title"><?php echo $es_admin ? 'Interacciones y usuarios' : 'Tu cuenta y actividad'; ?></h1>
                <p class="dash-desc">Visualiza el estado de las cuentas del sistema y la actividad reciente. Las cuentas con OTP vencido y sin validar se eliminan automáticamente (excepto <strong>admin</strong>).</p>
            </div>
        </section>

        <div class="dash-stats">
            <div class="dash-stat dash-stat--violet">
                <div class="dash-stat-label"><?php echo $es_admin ? 'Usuarios' : 'Cuenta'; ?></div>
                <div class="dash-stat-value"><?php echo $es_admin ? (int) $statTotal : '1'; ?></div>
            </div>
            <div class="dash-stat dash-stat--amber">
                <div class="dash-stat-label">OTP pendiente</div>
                <div class="dash-stat-value"><?php echo (int) $statOtp; ?></div>
            </div>
            <div class="dash-stat dash-stat--green">
                <div class="dash-stat-label">Con rostro</div>
                <div class="dash-stat-value"><?php echo (int) $statRostro; ?></div>
            </div>
            <div class="dash-stat">
                <div class="dash-stat-label">Eventos (14 días)</div>
                <div class="dash-stat-value"><?php echo (int) $statEventos14; ?></div>
            </div>
        </div>

        <div class="dash-grid-charts">
            <section class="dash-panel dash-chart-card">
                <div class="dash-chart-head">
                    <div>
                        <h2 class="dash-section-title"><?php echo $es_admin ? 'Accesos por día' : 'Tus accesos por día'; ?></h2>
                        <p class="dash-section-hint"><?php echo $es_admin ? 'Últimos 14 días (todo el sistema)' : 'Últimos 14 días (tu actividad)'; ?></p>
                    </div>
                    <span class="dash-chart-badge">Línea de tiempo</span>
                </div>
                <div class="dash-chart-body">
                    <canvas id="chartDias" height="220"></canvas>
                    <p class="dash-chart-empty" id="emptyDias" hidden>Aún no hay eventos registrados en el log de accesos.</p>
                </div>
            </section>
            <section class="dash-panel dash-chart-card">
                <div class="dash-chart-head">
                    <div>
                        <h2 class="dash-section-title"><?php echo $es_admin ? 'Eventos por tipo' : 'Tus eventos por tipo'; ?></h2>
                        <p class="dash-section-hint"><?php echo $es_admin ? 'Últimos 30 días (todo el sistema)' : 'Últimos 30 días (tu actividad)'; ?></p>
                    </div>
                    <span class="dash-chart-badge">Distribución</span>
                </div>
                <div class="dash-chart-body">
                    <canvas id="chartTipos" height="220"></canvas>
                    <p class="dash-chart-empty" id="emptyTipos" hidden>Sin datos por tipo en este periodo.</p>
                </div>
            </section>
        </div>

        <section class="dash-panel dash-panel--table">
            <div class="dash-table-head-row">
                <div>
                    <h2 class="dash-section-title">Usuarios registrados</h2>
                    <p class="dash-section-hint"><?php echo (int) $statTotal; ?> cuenta(s) en total</p>
                </div>
            </div>
            <div class="table-wrap">
                <table class="dash-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Usuario</th>
                            <th>Correo</th>
                            <th>Registro</th>
                            <th>OTP</th>
                            <th>Rostro</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usuarios as $u): ?>
                        <tr>
                            <td class="dash-id"><?php echo (int) $u['id']; ?></td>
                            <td><?php echo htmlspecialchars($u['usuario'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars((string) ($u['correo'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars((string) ($u['fecha_registro'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>
                                <?php if (!empty($u['otp_activo'])): ?>
                                    <span class="dash-badge dash-badge--yes">Activo</span>
                                <?php else: ?>
                                    <span class="dash-badge dash-badge--no">No</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($u['tiene_rostro'])): ?>
                                    <span class="dash-badge dash-badge--yes">Sí</span>
                                <?php else: ?>
                                    <span class="dash-badge dash-badge--no">No</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="dash-footer">
                <a href="index.php" class="dash-btn dash-btn--ghost">Volver al inicio de sesión</a>
            </div>
        </section>
    </main>

    <script type="application/json" id="dashboard-bootstrap"><?php
        echo json_encode([
            'toastOk' => $toastOk,
            'toastWarn' => $toastWarn,
            'labelsDia' => $labelsDia ?? [],
            'dataDia' => $dataDia ?? [],
            'labelsTipo' => $labelsTipo ?? [],
            'dataTipo' => $dataTipo ?? [],
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
    ?></script>
    <?php
    $dashJsPath = dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'dashboard.js';
    ?>
    <script src="assets/js/dashboard.js?m=<?php echo is_file($dashJsPath) ? (int) filemtime($dashJsPath) : 1; ?>"></script>
</body>
</html>
