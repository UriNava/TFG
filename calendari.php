<?php
session_start();
// Augmentem el temps perquè l'optimització geogràfica fa moltes més consultes
set_time_limit(1000); 

if (!isset($_SESSION['rol'])) { header('Location: index.php'); exit; }
require_once 'config.php';

// --- 1. CONFIGURACIÓ I DADES DE LA SEU ---
$stmt_conf = $pdo->query("SELECT * FROM configuracio LIMIT 1");
$conf = $stmt_conf->fetch(PDO::FETCH_ASSOC);

// Canvi realitzat: Ahora usa la constante definida en env.php
$api_key = GOOGLE_MAPS_API_KEY; 

$lat_seu = $conf['lat'];
$lng_seu = $conf['lng']; 
$hores_max_dia_minuts = $conf['hores_totals'] * 60; 
$num_flotes = $conf['numero_flotes'];
$hora_inici_jornada = $conf['hora_inici']; 

// --- DEFINICIÓ DE PALETA DE COLORS PER FLOTA ---
$colors_flotes = [
    1 => ['recollida' => '#1D3557', 'enviament' => '#457B9D'], // Blaus
    2 => ['recollida' => '#386641', 'enviament' => '#6A994E'], // Verds
    3 => ['recollida' => '#7B2D26', 'enviament' => '#D90429'], // Vermells
    4 => ['recollida' => '#482883', 'enviament' => '#6741D9'], // Liles
    5 => ['recollida' => '#D68C45', 'enviament' => '#FFB347']  // Taronges
];

// --- 2. FUNCIÓ PER CALCULAR TEMPS REAL ---
function calcularTempsGoogle($lat1, $lng1, $lat2, $lng2, $key) {
    $lat1 = trim($lat1); $lng1 = trim($lng1);
    $lat2 = trim($lat2); $lng2 = trim($lng2);

    $url = "https://maps.googleapis.com/maps/api/distancematrix/json?origins=$lat1,$lng1&destinations=$lat2,$lng2&key=$key";
    
    $res_json = @file_get_contents($url);
    if ($res_json === FALSE) return 15;
    $res = json_decode($res_json, true);
    if ($res['status'] !== 'OK') return 15; 

    if (isset($res['rows'][0]['elements'][0]['duration']['value'])) {
        return $res['rows'][0]['elements'][0]['duration']['value'] / 60; 
    } else {
        return 15;
    }
}

// --- ALGORISME D'OPTIMITZACIÓ GEOGRÀFICA (VEÍ MÉS PROPER) ---
function optimitzarLogistica($data_a_processar, $pdo, $lat_seu, $lng_seu, $max_minuts, $total_flotes, $key) {
    $sql = "SELECT * FROM comandes 
            WHERE ( `data 1` = :d OR `data 2` = :d OR `data 3` = :d ) 
            AND (ordre_ruta = 0 OR ordre_ruta IS NULL) 
            ORDER BY id ASC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':d' => $data_a_processar]);
    $comandes_pendents = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($comandes_pendents)) return;

    for ($f = 1; $f <= $total_flotes; $f++) {
        $temps_acumulat = 0; 
        $lat_act = $lat_seu; 
        $lng_act = $lng_seu; 
        $ordre = 1;

        while (!empty($comandes_pendents)) {
            $millor_idx = -1;
            $min_temps_viatge = 999999;

            foreach ($comandes_pendents as $idx => $c) {
                $t_viatge = calcularTempsGoogle($lat_act, $lng_act, $c['lat'], $c['lng'], $key);
                if ($t_viatge < $min_temps_viatge) {
                    $min_temps_viatge = $t_viatge;
                    $millor_idx = $idx;
                }
            }

            if ($millor_idx !== -1) {
                $c_seleccionada = $comandes_pendents[$millor_idx];
                $t_retorn = calcularTempsGoogle($c_seleccionada['lat'], $c_seleccionada['lng'], $lat_seu, $lng_seu, $key);

                if (($temps_acumulat + $min_temps_viatge + $c_seleccionada['temps_execucio'] + $t_retorn) <= $max_minuts) {
                    
                    $sql_upd = "UPDATE comandes SET 
                                ordre_ruta = ?, flota_assignada = ?, 
                                min_trajecte = ?, `data final` = ? 
                                WHERE id = ?";
                    
                    $pdo->prepare($sql_upd)->execute([
                        $ordre, $f, round($min_temps_viatge), $data_a_processar, $c_seleccionada['id']
                    ]);
                    
                    $temps_acumulat += ($min_temps_viatge + $c_seleccionada['temps_execucio']);
                    $lat_act = $c_seleccionada['lat']; 
                    $lng_act = $c_seleccionada['lng']; 
                    $ordre++;
                    
                    unset($comandes_pendents[$millor_idx]);
                    $comandes_pendents = array_values($comandes_pendents);
                } else {
                    break; 
                }
            } else {
                break;
            }
        }
    }
}

// Optimització de dates
$stmt_dates = $pdo->query("
    SELECT DISTINCT d FROM (
        SELECT `data 1` AS d FROM comandes WHERE (ordre_ruta = 0 OR ordre_ruta IS NULL) AND `data 1` IS NOT NULL
        UNION
        SELECT `data 2` AS d FROM comandes WHERE (ordre_ruta = 0 OR ordre_ruta IS NULL) AND `data 2` IS NOT NULL
        UNION
        SELECT `data 3` AS d FROM comandes WHERE (ordre_ruta = 0 OR ordre_ruta IS NULL) AND `data 3` IS NOT NULL
    ) AS dates_totals ORDER BY d ASC
");

foreach ($stmt_dates->fetchAll(PDO::FETCH_COLUMN) as $d) {
    optimitzarLogistica($d, $pdo, $lat_seu, $lng_seu, $hores_max_dia_minuts, $num_flotes, $api_key);
}

// --- 3. PREPARACIÓ EVENTS CALENDARI ---
$stmt_final = $pdo->query("SELECT * FROM comandes WHERE `data final` IS NOT NULL AND ordre_ruta > 0 ORDER BY `data final` ASC, flota_assignada ASC, ordre_ruta ASC");
$events_js = [];
$acumulats = [];

foreach ($stmt_final->fetchAll(PDO::FETCH_ASSOC) as $c) {
    $clau = $c['data final'] . "_" . $c['flota_assignada'];
    if (!isset($acumulats[$clau])) $acumulats[$clau] = 0;

    $min_t = $c['min_trajecte']; 
    $inici_visual_minuts = $acumulats[$clau];
    $final_minuts = $inici_visual_minuts + $min_t + $c['temps_execucio'];

    $st = date('Y-m-d\TH:i:s', strtotime($c['data final'] . " " . $hora_inici_jornada . " + " . round($inici_visual_minuts) . " minutes"));
    $et = date('Y-m-d\TH:i:s', strtotime($c['data final'] . " " . $hora_inici_jornada . " + " . round($final_minuts) . " minutes"));

    $acumulats[$clau] = $final_minuts;

    // --- LÒGICA DE COLORS PER FLOTA I TIPUS ---
    $f_id = $c['flota_assignada'];
    $tipus_op = (stripos($c['carrega_descarrega'], 'recollida') !== false) ? 'recollida' : 'enviament';
    
    // Si la flota no està al nostre array, posem un color gris per defecte
    $color_event = isset($colors_flotes[$f_id]) ? $colors_flotes[$f_id][$tipus_op] : '#888888';

    $events_js[] = [
        'id'    => $c['id'], 
        'title' => "F" . $c['flota_assignada'] . " | " . $c['empresa'],
        'start' => $st, 'end' => $et,
        'color' => $color_event, // Aplicació del nou color
        'extendedProps' => [
            'ubicacio' => $c['ubicacion']
        ]
    ];
}

$pageTitle = "Calendari Logístic"; 
include 'header.php'; 
?>

<link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.css" rel="stylesheet">
<style>
    #calendar { background: #FFF; border-radius: 8px; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); padding: 1.5rem; }
    .fc-event-main { padding: 4px; font-size: 0.85em; cursor: pointer; }
    .fc-timegrid-event { border-radius: 4px; border: none; }
</style>

<div id="calendar"></div>

<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
      var calendarEl = document.getElementById('calendar');
      new FullCalendar.Calendar(calendarEl, {
        initialView: 'timeGridWeek',
        locale: 'ca',
        buttonText: {
            today: 'Avui'
        },
        allDaySlot: false,
        slotMinTime: '<?php echo $hora_inici_jornada; ?>',
        slotMaxTime: '<?php echo $conf['hora_final']; ?>',
        events: <?php echo json_encode($events_js); ?>,
        eventClick: function(info) {
            if (info.event.id) {
                window.location.href = "comanda.php?id=" + info.event.id;
            }
        }
      }).render();
    });
</script>
</body>
</html>