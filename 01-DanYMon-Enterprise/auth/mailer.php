<?php
// auth/mailer.php — Motor centralizado de correo (SMTP TLS, Webhook HTTPS Anti-SSRF y mail())
// StockMaster POS — Hardened Mail Engine (Anti-CRLF / Anti-SSRF / Redacción de tokens)
if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso directo no permitido.');
}

require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/config_mail.php';
require_once __DIR__ . '/../logs/logger.php';

class StockMasterMailer {

    private static function sanitizarCabecera(string $valor): string {
        return trim((string)preg_replace('/[\r\n\x00-\x1F\x7F]+/', ' ', $valor));
    }

    public static function enviar($destinatario, $asunto, $cuerpoHtml, $nombreDestinatario = ''): array {
        $destinatario = self::sanitizarCabecera((string)$destinatario);
        $asunto       = self::sanitizarCabecera((string)$asunto);
        $nombreLimpio = self::sanitizarCabecera((string)$nombreDestinatario);

        if ($destinatario === '' || !filter_var($destinatario, FILTER_VALIDATE_EMAIL)) {
            return ['exito' => false, 'mensaje' => 'Dirección de correo electrónico no válida.'];
        }

        // Registrar copia censurada SOLO en entornos locales de desarrollo (nunca en producción)
        if (!esEntornoProduccion()) {
            self::registrarEnvioLocal($destinatario, $asunto, (string)$cuerpoHtml);
        }

        // Opción A: Webhook HTTPS saliente validado contra SSRF (si MAIL_WEBHOOK_URL está configurado)
        $webhookUrl = trim(leerVariableEntorno('MAIL_WEBHOOK_URL', ''));
        if ($webhookUrl !== '') {
            $payload = json_encode([
                'to'      => $destinatario,
                'name'    => $nombreLimpio,
                'subject' => $asunto,
                'html'    => (string)$cuerpoHtml,
            ], JSON_UNESCAPED_UNICODE);
            $resp = ejecutarPeticionHttpSegura($webhookUrl, [
                'solo_https' => true,
                'timeout'    => 10,
                'headers'    => ['Content-Type: application/json; charset=UTF-8'],
                'post_data'  => $payload,
            ]);
            if ($resp !== null) {
                StockMasterLogger::user('Correo', 'Correo enviado vía Webhook HTTPS seguro', ['destinatario' => $destinatario]);
                return ['exito' => true, 'mensaje' => 'Correo despachado vía webhook seguro.'];
            }
        }

        // Opción B: SMTP directo con TLS
        if (defined('MAIL_METODO') && MAIL_METODO === 'smtp' && !empty(SMTP_USUARIO) && !empty(SMTP_PASSWORD)) {
            return self::enviarSMTP($destinatario, $asunto, (string)$cuerpoHtml, $nombreLimpio);
        }

        return self::enviarMailPHP($destinatario, $asunto, (string)$cuerpoHtml, $nombreLimpio);
    }

    private static function enviarSMTP(string $destinatario, string $asunto, string $cuerpoHtml, string $nombreDestinatario = ''): array {
        $host            = self::sanitizarCabecera((string)SMTP_HOST);
        $puerto          = intval(SMTP_PUERTO);
        $usuario         = self::sanitizarCabecera((string)SMTP_USUARIO);
        $password        = (string)SMTP_PASSWORD;
        $remitenteNombre = self::sanitizarCabecera((string)MAIL_REMITENTE_NOMBRE);

        $timeout    = 10;
        $socketHost = (SMTP_SEGURIDAD === 'ssl') ? "ssl://{$host}" : "tcp://{$host}";

        $context = stream_context_create([
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
                'allow_self_signed'=> false,
            ],
        ]);
        $socket = @stream_socket_client("{$socketHost}:{$puerto}", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            StockMasterLogger::app('WARNING', 'Correo', 'Fallo de conexión SMTP', ['codigo' => $errno]);
            return self::enviarMailPHP($destinatario, $asunto, $cuerpoHtml, $nombreDestinatario);
        }

        stream_set_timeout($socket, $timeout);
        self::leerRespuesta($socket);

        fputs($socket, 'EHLO ' . self::sanitizarCabecera((string)gethostname()) . "\r\n");
        self::leerRespuesta($socket);

        if (SMTP_SEGURIDAD === 'tls') {
            fputs($socket, "STARTTLS\r\n");
            $respuesta = self::leerRespuesta($socket);
            if (substr($respuesta, 0, 3) !== '220') {
                fclose($socket);
                return ['exito' => false, 'mensaje' => 'Error al iniciar TLS en el servidor SMTP.'];
            }
            if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                fclose($socket);
                return ['exito' => false, 'mensaje' => 'Fallo al negociar cifrado TLS.'];
            }
            fputs($socket, 'EHLO ' . self::sanitizarCabecera((string)gethostname()) . "\r\n");
            self::leerRespuesta($socket);
        }

        fputs($socket, "AUTH LOGIN\r\n");
        self::leerRespuesta($socket);
        fputs($socket, base64_encode($usuario) . "\r\n");
        self::leerRespuesta($socket);
        fputs($socket, base64_encode($password) . "\r\n");
        $respuesta = self::leerRespuesta($socket);

        if (substr($respuesta, 0, 3) !== '235') {
            fclose($socket);
            StockMasterLogger::app('WARNING', 'Correo', 'Fallo de autenticación SMTP');
            return ['exito' => false, 'mensaje' => 'Error de autenticación con el servidor SMTP.'];
        }

        fputs($socket, "MAIL FROM: <{$usuario}>\r\n");
        self::leerRespuesta($socket);
        fputs($socket, "RCPT TO: <{$destinatario}>\r\n");
        self::leerRespuesta($socket);
        fputs($socket, "DATA\r\n");
        self::leerRespuesta($socket);

        $cabeceras  = 'From: =?UTF-8?B?' . base64_encode($remitenteNombre) . "?= <{$usuario}>\r\n";
        $cabeceras .= "To: {$destinatario}\r\n";
        $cabeceras .= 'Subject: =?UTF-8?B?' . base64_encode($asunto) . "?=\r\n";
        $cabeceras .= "MIME-Version: 1.0\r\n";
        $cabeceras .= "Content-Type: text/html; charset=UTF-8\r\n";
        $cabeceras .= "Content-Transfer-Encoding: 8bit\r\n";
        $cabeceras .= 'Date: ' . date('r') . "\r\n\r\n";

        $cuerpoSeguro = str_replace("\r\n.", "\r\n..", $cuerpoHtml);
        fputs($socket, $cabeceras . $cuerpoSeguro . "\r\n.\r\n");
        self::leerRespuesta($socket);
        fputs($socket, "QUIT\r\n");
        fclose($socket);

        StockMasterLogger::user('Correo', 'Correo enviado vía SMTP', ['destinatario' => $destinatario, 'asunto' => $asunto]);
        return ['exito' => true, 'mensaje' => 'Correo enviado exitosamente por SMTP.'];
    }

    private static function enviarMailPHP(string $destinatario, string $asunto, string $cuerpoHtml, string $nombreDestinatario = ''): array {
        $remitenteEmail  = self::sanitizarCabecera((string)MAIL_REMITENTE_EMAIL);
        $remitenteNombre = self::sanitizarCabecera((string)MAIL_REMITENTE_NOMBRE);

        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type: text/html; charset=UTF-8\r\n";
        $headers .= 'From: =?UTF-8?B?' . base64_encode($remitenteNombre) . "?= <{$remitenteEmail}>\r\n";
        $headers .= "Reply-To: {$remitenteEmail}\r\n";
        $headers .= "X-Mailer: StockMaster-Mailer/3.0\r\n";

        $asuntoCodificado = '=?UTF-8?B?' . base64_encode($asunto) . '?=';
        $ok = @mail($destinatario, $asuntoCodificado, $cuerpoHtml, $headers);
        if ($ok) {
            StockMasterLogger::user('Correo', 'Correo despachado vía mail()', ['destinatario' => $destinatario, 'asunto' => $asunto]);
            return ['exito' => true, 'mensaje' => 'Correo procesado correctamente.'];
        }
        return ['exito' => false, 'mensaje' => 'No hay un servidor de correo saliente activo en este entorno local.'];
    }

    private static function registrarEnvioLocal(string $destinatario, string $asunto, string $cuerpoHtml): void {
        $rutaLog     = __DIR__ . '/../logs/bandeja_salida.log';
        $marcaTiempo = date('Y-m-d H:i:s');
        $separador   = str_repeat('=', 60);

        $cuerpoLimpio = preg_replace('/([?&](?:token|t)=)[a-f0-9]{16,128}/i', '$1***REDACTED***', $cuerpoHtml) ?? $cuerpoHtml;
        $cuerpoLimpio = preg_replace('/\b([0-9]{3}\s?[0-9]{3})\b/', '***OTP***', $cuerpoLimpio) ?? $cuerpoLimpio;

        $registro = "{$separador}\nFECHA: {$marcaTiempo}\nPARA: {$destinatario}\nASUNTO: {$asunto}\nCONTENIDO HTML:\n{$cuerpoLimpio}\n{$separador}\n\n";
        @file_put_contents($rutaLog, $registro, FILE_APPEND | LOCK_EX);
    }

    private static function leerRespuesta($socket): string {
        $lineas = '';
        while ($str = fgets($socket, 512)) {
            $lineas .= $str;
            if (isset($str[3]) && $str[3] === ' ') {
                break;
            }
        }
        return $lineas;
    }
}
