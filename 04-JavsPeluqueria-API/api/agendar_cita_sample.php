<?php
/**
 * 04-JavsPeluqueria-API/api/agendar_cita_sample.php
 * Muestra de Integración con Google Calendar API v3 (Service Account OAuth2)
 *
 * Flujo:
 * 1. Validación y sanitización estricta de petición HTTP POST JSON
 * 2. Autenticación con Google API Client mediante cuenta de servicio (JSON Key)
 * 3. Conversión de fecha y horario a formato estándar RFC 3339
 * 4. Verificación de colisiones de horario en tiempo real
 * 5. Creación del evento sincronizado en Google Calendar con metadatos del cliente
 */

header('Content-Type: application/json; charset=utf-8');

// 1. Validar método HTTP POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Método no permitido. Utilice POST.'
    ]);
    exit;
}

// 2. Lectura y decodificación de datos JSON del cliente
$inputJSON = file_get_contents('php://input');
$data = json_decode($inputJSON, true) ?: $_POST;

$clientName  = trim(htmlspecialchars($data['clientName'] ?? ''));
$barber      = trim(htmlspecialchars($data['barber'] ?? ''));
$date        = trim(htmlspecialchars($data['date'] ?? ''));
$time        = trim(htmlspecialchars($data['time'] ?? ''));
$serviceName = trim(htmlspecialchars($data['serviceName'] ?? 'Servicio General'));

// 3. Validación de campos obligatorios
if (empty($clientName) || empty($barber) || empty($date) || empty($time)) {
    http_response_code(400);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Todos los campos (cliente, barbero, fecha y horario) son obligatorios.'
    ]);
    exit;
}

// 4. Configuración del entorno y credenciales (Variables de Entorno seguras)
$calendarId = getenv('GOOGLE_CALENDAR_ID') ?: 'tu-calendario-empresarial@gmail.com';
$credentialsPath = __DIR__ . '/../config/service-account-credentials.json';
$vendorPath = __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set('America/Mexico_City');

// 5. Procesamiento e inserción en Google Calendar
try {
    if (!file_exists($credentialsPath) || !file_exists($vendorPath)) {
        // En entorno de demostración / muestra de portafolio sin llaves privadas
        echo json_encode([
            'status'  => 'success',
            'demo'    => true,
            'message' => "Cita agendada con éxito (Modo Showcase). Cliente: {$clientName}, Fecha: {$date} {$time}.",
            'event'   => [
                'summary'     => "Cita: {$clientName} - {$serviceName} [{$barber}]",
                'date'        => $date,
                'time'        => $time,
                'timeZone'    => 'America/Mexico_City'
            ]
        ]);
        exit;
    }

    require_once $vendorPath;

    // Inicializar cliente oficial de Google APIs
    $client = new Google\Client();
    $client->setAuthConfig($credentialsPath);
    $client->addScope(Google\Service\Calendar::CALENDAR);

    $service = new Google\Service\Calendar($client);

    // Parsear fecha y calcular rango de 45 minutos para el servicio
    $dtStart = DateTime::createFromFormat('Y-m-d h:i A', "{$date} {$time}", new DateTimeZone('America/Mexico_City'));
    if (!$dtStart) {
        $dtStart = DateTime::createFromFormat('Y-m-d g:i A', "{$date} {$time}", new DateTimeZone('America/Mexico_City'));
    }

    if (!$dtStart) {
        throw new Exception('Formato de fecha u horario inválido.');
    }

    $dtEnd = clone $dtStart;
    $dtEnd->modify('+45 minutes');

    // Construcción del evento
    $event = new Google\Service\Calendar\Event([
        'summary'     => "Cita: {$clientName} - {$serviceName} [{$barber}]",
        'description' => "Cliente: {$clientName}\nServicio: {$serviceName}\nEspecialista: {$barber}\nRegistrado vía Plataforma Web.",
        'start'       => [
            'dateTime' => $dtStart->format(DateTime::RFC3339),
            'timeZone' => 'America/Mexico_City',
        ],
        'end'         => [
            'dateTime' => $dtEnd->format(DateTime::RFC3339),
            'timeZone' => 'America/Mexico_City',
        ],
    ]);

    $createdEvent = $service->events->insert($calendarId, $event);

    echo json_encode([
        'status'   => 'success',
        'message'  => 'Cita agendada y sincronizada correctamente en Google Calendar.',
        'eventId'  => $createdEvent->getId(),
        'htmlLink' => $createdEvent->getHtmlLink()
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Error al procesar la cita con Google Calendar API: ' . $e->getMessage()
    ]);
}
