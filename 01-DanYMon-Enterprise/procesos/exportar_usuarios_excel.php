<?php
// procesos/exportar_usuarios_excel.php - Generador de Reporte de Usuarios y Roles en Formato Excel (.xls).
// ACCESO EXCLUSIVO: Solo Administradores y Super Usuarios revalidados (Anti-Formula Injection CWE-1236).

require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();

$dbConectado = false;
$nombreBd = 'stockmaster_db';

if (file_exists(__DIR__ . '/../auth/conexion.php')) {
    include __DIR__ . '/../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        if (isset($nombre_bd)) $nombreBd = $nombre_bd;
    }
}

exigirAdminExportacion($dbConectado ? $conexion : null);

$nombreArchivo = 'Directorio_Usuarios_' . date('Y-m-d_H-i-s') . '.xls';

header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');

echo "\xEF\xBB\xBF";

$usuariosDatos = [];
if ($dbConectado) {
    $sql = "SELECT id_usuario, nombre, apellido, correo, rol FROM usuarios ORDER BY id_usuario ASC";
    $queryResult = @$conexion->query($sql);

    if ($queryResult && $queryResult->num_rows > 0) {
        while ($row = $queryResult->fetch_assoc()) {
            $nombreCompleto = trim(($row['nombre'] ?? '') . ' ' . ($row['apellido'] ?? ''));
            if ($nombreCompleto === '') $nombreCompleto = 'Usuario Registrado';

            $rRaw = strtolower((string)($row['rol'] ?? 'standar'));
            $rolEtiqueta = in_array($rRaw, ['root', 'superadmin', 'super_admin'], true)
                ? 'Super Usuario (Root)'
                : ($rRaw === 'admin' ? 'Administrador' : ($rRaw === 'vendedor' ? 'Vendedor / Cajero' : 'Cliente / Estándar'));

            $usuariosDatos[] = [
                'id'      => '#USR-' . str_pad((string)$row['id_usuario'], 3, '0', STR_PAD_LEFT),
                'nombre'  => sanitizarParaExcel($nombreCompleto),
                'correo'  => sanitizarParaExcel((string)($row['correo'] ?? 'Sin Correo')),
                'rol'     => sanitizarParaExcel($rolEtiqueta),
                'rol_raw' => $rRaw,
            ];
        }
    }
}
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <style>
        th { background-color: #1e3a4b; color: #ffffff; font-family: Arial, sans-serif; font-size: 12px; font-weight: bold; text-align: center; border: 1px solid #2A3F4D; padding: 8px; }
        td { font-family: Arial, sans-serif; font-size: 11px; border: 1px solid #cccccc; padding: 6px; }
        .header-title { font-family: Arial, sans-serif; font-size: 16px; font-weight: bold; color: #1e3a4b; }
        .rol-root { color: #b45309; font-weight: bold; }
        .rol-admin { color: #8b5cf6; font-weight: bold; }
        .rol-standar { color: #3b82f6; font-weight: bold; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td colspan="5" class="header-title" style="font-size: 16px; text-align: center; background-color: #CCFF00; color: #000000; font-weight: bold; height: 35px;">
                DIRECTORIO DE USUARIOS Y ROLES DE ACCESO - StockMaster POS Enterprise
            </td>
        </tr>
        <tr>
            <td colspan="5" style="font-size: 10px; color: #555555; text-align: right;">
                Fecha de Reporte: <?php echo date('d/m/Y H:i:s'); ?> | Base de Datos: <?php echo htmlspecialchars($nombreBd, ENT_QUOTES, 'UTF-8'); ?>
            </td>
        </tr>
        <tr><td colspan="5"></td></tr>
        <thead>
            <tr>
                <th>ID / Folio</th>
                <th>Nombre del Usuario</th>
                <th>Correo Electrónico</th>
                <th>Rol de Acceso en Sistema</th>
                <th>Estado de Cuenta</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $totalRoots = 0;
            $totalAdmins = 0;
            $totalClientes = 0;

            foreach ($usuariosDatos as $user):
                if (in_array($user['rol_raw'], ['root', 'superadmin', 'super_admin'], true)) {
                    $totalRoots++;
                    $claseRol = 'rol-root';
                } elseif ($user['rol_raw'] === 'admin') {
                    $totalAdmins++;
                    $claseRol = 'rol-admin';
                } else {
                    $totalClientes++;
                    $claseRol = 'rol-standar';
                }
            ?>
                <tr>
                    <td style="text-align: center; font-weight: bold;"><?php echo htmlspecialchars($user['id'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($user['nombre'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($user['correo'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="<?php echo $claseRol; ?>" style="text-align: center;"><?php echo htmlspecialchars($user['rol'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td style="text-align: center; color: #10b981; font-weight: bold;">● Activa</td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" style="text-align: right; font-weight: bold; background-color: #f0f0f0;">TOTALES:</td>
                <td style="text-align: center; font-weight: bold; background-color: #f0f0f0; color: #1e3a4b;">
                    <?php echo $totalRoots; ?> Roots | <?php echo $totalAdmins; ?> Admins | <?php echo $totalClientes; ?> Clientes/Otros
                </td>
                <td style="text-align: center; font-weight: bold; background-color: #f0f0f0; color: #10b981;">
                    Total: <?php echo count($usuariosDatos); ?> Usuarios
                </td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
