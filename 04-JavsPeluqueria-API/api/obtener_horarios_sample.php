<?php
/**
 * 04-JavsPeluqueria-API/api/obtener_horarios_sample.php
 * Consulta en tiempo real de disponibilidad y eventos ocupados en Google Calendar
 */

header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('America/Mexico_City');

$date   = trim(htmlspecialchars($_GET['date'] ?? ''));
$barber = trim(htmlspecialchars($_GET['barber'] ?? ''));

if (empty($date)) {
    echo json_encode(['status' => 'success', 'occupiedTimes' => []]);
    exit;
}

$credentialsPath = __DIR__ . '/../config/service-account-credentials.json';
$vendorPath      = __DIR__ . '/../vendor/autoload.php';
$calendarId      = getenv('GOOGLE_CALENDAR_ID') ?: 'tu-calendario-empresarial@gmail.com';
$occupiedTimes   = [];

if (file_exists($credentialsPath) && file_exists($vendorPath)) {
    try {
        require_once $vendorPath;
        $client = new Google\Client();
        $client->setAuthConfig($credentialsPath);
        $client->addScope(Google\Service\Calendar::CALENDAR);

        $service = new Google\Service\Calendar($client);

        // Ventana de tiempo del día solicitado
        $timeMin = "{$date}T00:00:00-06:00";
        $timeMax = "{$date}T23:59:59-06:00";

        $events = $service->events->listEvents($calendarId, [
            'timeMin'      => $timeMin,
            'timeMax'      => $timeMax,
            'singleEvents' => true,
            'orderBy'      => 'startTime',
        ]);

        foreach ($events->getItems() as $event) {
            $start = $event->getStart()->getDateTime();
            if ($start) {
                $dt = new DateTime($start, new DateTimeZone('America/Mexico_City'));
                $occupiedTimes[] = strtoupper($dt->format('h:i A'));
                $occupiedTimes[] = strtoupper($dt->format('g:i A'));
            }
        }
    } catch (Throwable $e) {
        // En caso de excepción se maneja de forma controlada
    }
} else {
    // Datos simulados de muestra para testing / portafolio showcase
    $occupiedTimes = ['11:00 AM', '03:00 PM'];
}

echo json_encode([
    'status'        => 'success',
    'date'          => $date,
    'occupiedTimes' => array_values(array_unique($occupiedTimes))
]);
