<?php
// funcions_logistica.php

/**
 * Calcula el temps entre dos punts consultant l'API de Google Maps.
 * Si s'envia un timestamp, calcula el temps segons el trànsit previst per a aquella hora.
 */
function calcularTempsGoogle($lat1, $lng1, $lat2, $lng2, $key, $timestamp_sortida = null) {
    if (!$lat1 || !$lng1 || !$lat2 || !$lng2) return 15;

    $url = "https://maps.googleapis.com/maps/api/distancematrix/json?origins=$lat1,$lng1&destinations=$lat2,$lng2&key=$key";
    
    if ($timestamp_sortida) {
        $url .= "&departure_time=" . $timestamp_sortida;
    }

    $res_json = @file_get_contents($url);
    if ($res_json === FALSE) return 15;
    
    $res = json_decode($res_json, true);
    
    if (isset($res['rows'][0]['elements'][0]['duration_in_traffic']['value'])) {
        return $res['rows'][0]['elements'][0]['duration_in_traffic']['value'] / 60;
    } 
    elseif (isset($res['rows'][0]['elements'][0]['duration']['value'])) {
        return $res['rows'][0]['elements'][0]['duration']['value'] / 60; 
    }
    
    return 15;
}

/**
 * Funció auxiliar per calcular la distància física mínima (línia recta)
 * Retorna el temps aproximat en minuts suposant una velocitat constant de 90km/h.
 */
function estimacioMinimaFisica($lat1, $lng1, $lat2, $lng2) {
    // Distància euclidiana simple multiplicada per 111 (aprox km per grau)
    $distancia_km = sqrt(pow($lat1 - $lat2, 2) + pow($lng1 - $lng2, 2)) * 111;
    // Retornem minuts si anéssim a 90 km/h (velocitat generosa per no descartar opcions viables)
    return ($distancia_km / 90) * 60;
}

/**
 * Intenta assignar una comanda buscant el millor lloc a la ruta tenint en compte l'horari.
 */
function intentarAssignarComandaOptimitzada($comanda_id, $conf, $pdo) {
    // Canvi realitzat: Ahora usa la constante definida en env.php[cite: 9]
    $api_key = GOOGLE_MAPS_API_KEY;
    $lat_seu = $conf['lat'];
    $lng_seu = $conf['lng'];
    $max_minuts = $conf['hores_totals'] * 60;
    $num_flotes = $conf['numero_flotes'];
    $hora_inici_flota = $conf['hora_inici'];

    $stmt = $pdo->prepare("SELECT * FROM comandes WHERE id = ?");
    $stmt->execute([$comanda_id]);
    $nova = $stmt->fetch(PDO::FETCH_ASSOC);

    $dates = array_filter([$nova['data 1'], $nova['data 2'], $nova['data 3']]);

    foreach ($dates as $data) {
        $millor_opcio = null;

        for ($f = 1; $f <= $num_flotes; $f++) {
            // Obtenim temps actual de la flota
            $stmt_t = $pdo->prepare("SELECT SUM(min_trajecte + temps_execucio) as total FROM comandes WHERE `data final` = ? AND flota_assignada = ?");
            $stmt_t->execute([$data, $f]);
            $temps_total_actual = $stmt_t->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

            // Filtre ràpid: Si la flota ja està gairebé plena, passem
            if ($temps_total_actual >= $max_minuts) continue;

            $stmt_f = $pdo->prepare("SELECT * FROM comandes WHERE `data final` = ? AND flota_assignada = ? ORDER BY ordre_ruta ASC");
            $stmt_f->execute([$data, $f]);
            $ruta_actual = $stmt_f->fetchAll(PDO::FETCH_ASSOC);

            $punts = [['lat' => $lat_seu, 'lng' => $lng_seu]];
            foreach ($ruta_actual as $r) { $punts[] = $r; }
            $punts[] = ['lat' => $lat_seu, 'lng' => $lng_seu];

            $timestamp_tracker = strtotime($data . " " . $hora_inici_flota);

            for ($i = 0; $i < count($punts) - 1; $i++) {
                $punt_A = $punts[$i];
                $punt_B = $punts[$i+1];

                // --- NOU FILTRE DE PRE-FILTRATGE MATEMÀTIC ---
                $t_minim_viatge = estimacioMinimaFisica($punt_A['lat'], $punt_A['lng'], $nova['lat'], $nova['lng']);
                $t_minim_tornada = estimacioMinimaFisica($nova['lat'], $nova['lng'], $punt_B['lat'], $punt_B['lng']);
                
                if (($temps_total_actual + $t_minim_viatge + $t_minim_tornada + $nova['temps_execucio']) > $max_minuts) {
                    continue; 
                }

                // Si ha passat el filtre, demanem dades reals a Google amb trànsit[cite: 9]
                $t_original = calcularTempsGoogle($punt_A['lat'], $punt_A['lng'], $punt_B['lat'], $punt_B['lng'], $api_key, $timestamp_tracker);
                $t_anada = calcularTempsGoogle($punt_A['lat'], $punt_A['lng'], $nova['lat'], $nova['lng'], $api_key, $timestamp_tracker);
                
                $temps_arribada_nova = $timestamp_tracker + ($t_anada * 60);
                $temps_sortida_nova = $temps_arribada_nova + ($nova['temps_execucio'] * 60);
                
                $t_tornada = calcularTempsGoogle($nova['lat'], $nova['lng'], $punt_B['lat'], $punt_B['lng'], $api_key, $temps_sortida_nova);
                
                $increment = ($t_anada + $t_tornada + $nova['temps_execucio']) - $t_original;

                if (($temps_total_actual + $increment) <= $max_minuts) {
                    if ($millor_opcio === null || $increment < $millor_opcio['increment']) {
                        $millor_opcio = [
                            'data' => $data,
                            'flota' => $f,
                            'posicio' => $i + 1,
                            'increment' => $increment,
                            'min_trajecte' => round($t_anada),
                            't_tornada' => round($t_tornada)
                        ];
                    }
                }

                if ($i < count($ruta_actual)) {
                    $timestamp_tracker += ($ruta_actual[$i]['min_trajecte'] * 60) + ($ruta_actual[$i]['temps_execucio'] * 60);
                }
            }
        }

        if ($millor_opcio) {
            $f_opt = $millor_opcio['flota'];
            $p_opt = $millor_opcio['posicio'];
            $d_opt = $millor_opcio['data'];

            $pdo->prepare("UPDATE comandes SET ordre_ruta = ordre_ruta + 1 WHERE `data final` = ? AND flota_assignada = ? AND ordre_ruta >= ?")
                ->execute([$d_opt, $f_opt, $p_opt]);

            $pdo->prepare("UPDATE comandes SET `data final` = ?, flota_assignada = ?, ordre_ruta = ?, min_trajecte = ? WHERE id = ?")
                ->execute([$d_opt, $f_opt, $p_opt, $millor_opcio['min_trajecte'], $comanda_id]);

            $stmt_next = $pdo->prepare("SELECT id FROM comandes WHERE `data final` = ? AND flota_assignada = ? AND ordre_ruta = ?");
            $stmt_next->execute([$d_opt, $f_opt, $p_opt + 1]);
            $next = $stmt_next->fetch(PDO::FETCH_ASSOC);
            if ($next) {
                $pdo->prepare("UPDATE comandes SET min_trajecte = ? WHERE id = ?")
                    ->execute([$millor_opcio['t_tornada'], $next['id']]);
            }
            return true;
        }
    }
    return false;
}

/**
 * Recalcula tota la base de dades des de zero.
 */
function recalcularTotaLaLogistica($conf, $pdo) {
    $pdo->query("UPDATE comandes SET `data final` = NULL, flota_assignada = 0, ordre_ruta = 0, min_trajecte = 0");
    $stmt = $pdo->query("SELECT id FROM comandes ORDER BY id ASC");
    $comandes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $assignades = 0;
    foreach ($comandes as $c) {
        if (intentarAssignarComandaOptimitzada($c['id'], $conf, $pdo)) {
            $assignades++;
        }
    }
    return ['totals' => count($comandes), 'assignades' => $assignades];
}