<?php
session_start();
require_once 'config.php';

// --- 0. SEGURETAT D'ACCÉS ---
if (!isset($_SESSION['rol']) && !isset($_SESSION['auth_transportista'])) { 
    header('Location: login.php'); 
    exit; 
}

$isAdmin = (isset($_SESSION['rol']) && $_SESSION['rol'] === 'admin');

// --- 1. PROCESSAMENT AJAX PER ACTUALITZAR ESTAT ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $id_c = intval($_POST['id']);
    $estat = intval($_POST['estat']);
    $stmt = $pdo->prepare("UPDATE comandes SET finalitzada = ? WHERE id = ?");
    $stmt->execute([$estat, $id_c]);
    exit; 
}

// --- 2. GESTIÓ DE DATA, MES I ANY ---
$dia_actual = isset($_GET['data']) ? $_GET['data'] : date('Y-m-d'); 
$timestamp = strtotime($dia_actual);
$mes_sel = date('m', $timestamp);
$any_sel = date('Y', $timestamp);

// --- 3. CONFIGURACIÓ (Adreça de la Seu i Hora Inici) ---
$stmt_conf = $pdo->query("SELECT * FROM configuracio LIMIT 1");
$conf = $stmt_conf->fetch(PDO::FETCH_ASSOC);
$num_flotes = $conf['numero_flotes'];
$adreca_seu = $conf['Sortida']; 
$hora_inici_base = isset($conf['hora_inici']) ? $conf['hora_inici'] : "08:00";

// --- 4. OBTENIR COMANDES ---
$sql = "SELECT id, empresa, contacto, ubicacion, material, albara, carrega_descarrega, flota_assignada, ordre_ruta, finalitzada, min_trajecte, temps_execucio 
        FROM comandes 
        WHERE `data final` = :dia AND ordre_ruta > 0 
        ORDER BY flota_assignada ASC, ordre_ruta ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute(['dia' => $dia_actual]);
$totes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$comandes_per_flota = [];
foreach ($totes as $c) {
    $comandes_per_flota[$c['flota_assignada']][] = $c;
}

$pageTitle = "Full de Ruta - " . $dia_actual;
include 'header.php'; 
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />

<style>
    .main-content { width: 98%; margin: 0 auto; padding-bottom: 50px; }
    .month-selector { display: flex; justify-content: center; gap: 5px; background: #264653; padding: 10px; border-radius: 8px 8px 0 0; overflow-x: auto; }
    .month-link { color: rgba(255,255,255,0.7); text-decoration: none; padding: 5px 15px; font-size: 0.9rem; text-transform: uppercase; border-radius: 4px; transition: 0.3s; }
    .month-link.active { color: white; background: #2A9D8F; font-weight: bold; }
    .day-selector { display: flex; gap: 8px; overflow-x: auto; padding: 15px; background: white; border: 1px solid #ddd; border-top: none; border-radius: 0 0 8px 8px; margin-bottom: 25px; }
    .day-card { min-width: 60px; padding: 8px; background: #f8f9fa; border-radius: 6px; text-align: center; text-decoration: none; color: #333; border: 1px solid #eee; transition: 0.2s; }
    .day-card.active { background: #2A9D8F; color: white; border-color: #2A9D8F; transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.1); }
    .day-card small { display: block; font-size: 0.65rem; text-transform: uppercase; opacity: 0.8; }
    .flotas-wrapper { display: flex; gap: 30px; width: 100%; align-items: flex-start; overflow-x: auto; padding-bottom: 20px; }
    .flota-column { flex: 1; min-width: 550px; }
    .flota-header { background: #264653; color: white; padding: 1rem; border-radius: 8px 8px 0 0; display: flex; justify-content: space-between; align-items: center; }
    .btn-maps { background: #E9C46A; color: #264653; border: none; padding: 7px 15px; border-radius: 4px; text-decoration: none; font-size: 0.85rem; font-weight: bold; transition: 0.3s; display: inline-flex; align-items: center; gap: 8px; }
    .order-list { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    .order-list th { background: #2A9D8F; color: #FFF; padding: 1.2rem 0.6rem; text-align: left; font-size: 0.85rem; }
    .order-list td { padding: 1.2rem 0.6rem; border-bottom: 1px solid #eee; font-size: 0.9rem; }
    .time-badge { background: #f0f4f3; color: #264653; padding: 4px 8px; border-radius: 4px; font-weight: bold; font-family: monospace; font-size: 0.82rem; line-height: 1.5; display: inline-block; }
    .recollida { color: #2A9D8F; font-weight: bold; }
    .enviament { color: #E76F51; font-weight: bold; }
    .order-row { cursor: pointer; transition: background 0.2s; }
    .order-row:hover { background: #f1f1f1; }
    .order-row.is-done { background-color: #f8fcfb !important; opacity: 0.6; }
    .order-row.is-done td:not(.check-cell) { text-decoration: line-through; color: #888; }
    .check-cell { text-align: center; width: 50px; }
    .check-done { transform: scale(1.5); cursor: pointer; }
    .seu-row { background: #fdfae9; font-size: 0.85rem; font-weight: bold; }
</style>

<div class="main-content mt-3">
    <div class="month-selector">
        <?php
        $mesos_noms = [1=>'Gen', 2=>'Feb', 3=>'Mar', 4=>'Abr', 5=>'Mai', 6=>'Jun', 7=>'Jul', 8=>'Ago', 9=>'Set', 10=>'Oct', 11=>'Nov', 12=>'Des'];
        foreach ($mesos_noms as $num => $nom) {
            $data_mes = "$any_sel-" . str_pad($num, 2, "0", STR_PAD_LEFT) . "-01";
            $active = ($num == $mes_sel) ? 'active' : '';
            echo "<a href='avui.php?data=$data_mes' class='month-link $active'>$nom</a>";
        }
        ?>
    </div>

    <div class="day-selector">
        <?php
        for ($d = 1; $d <= cal_days_in_month(CAL_GREGORIAN, $mes_sel, $any_sel); $d++) {
            $data_loop = "$any_sel-$mes_sel-" . str_pad($d, 2, "0", STR_PAD_LEFT);
            $timestamp_loop = strtotime($data_loop);
            $active = ($data_loop == $dia_actual) ? 'active' : '';
            $dies_setmana = ['dg','dl','dt','dc','dj','dv','ds'];
            echo "<a href='avui.php?data=$data_loop' class='day-card $active'><small>{$dies_setmana[date('w', $timestamp_loop)]}</small><strong>$d</strong></a>";
        }
        ?>
    </div>

    <div class="flotas-wrapper">
        <?php for ($f = 1; $f <= $num_flotes; $f++): 
            $has_orders = isset($comandes_per_flota[$f]) && is_array($comandes_per_flota[$f]);
            
            $link_google_maps = "#";
            if ($has_orders) {
                $waypoints = [];
                foreach ($comandes_per_flota[$f] as $c) { $waypoints[] = urlencode($c['ubicacion']); }
                $link_google_maps = "https://www.google.com/maps/dir/" . urlencode($adreca_seu) . "/" . implode("/", $waypoints) . "/" . urlencode($adreca_seu);
            }
        ?>
            <div class="flota-column">
                <div class="flota-header">
                    <p class="text-uppercase">FLOTA <?php echo $f; ?></p>
                    <?php if ($has_orders): ?>
                        <a href="<?php echo $link_google_maps; ?>" target="_blank" class="btn-maps"><i class="fas fa-map-marked-alt"></i> GOOGLE MAPS</a>
                    <?php endif; ?>
                </div>
                
                <table class="order-list">
                    <thead>
                        <tr>
                            <th style="width: 50px; text-align: center;">Fet</th>
                            <th style="width: 40px; text-align: center;">#</th>
                            <th>Empresa</th>
                            <th style="width: 130px;">Tram Horari</th>
                            <th>Ubicació</th>
                            <th>Operació</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        // L'hora en què surt de la seu o de la parada anterior
                        $hora_sortida_anterior = strtotime($hora_inici_base); 
                        ?>
                        
                        <tr class="seu-row">
                            <td></td>
                            <td style="text-align: center;"><i class="fas fa-warehouse"></i></td>
                            <td>SORTIDA MAGATZEM</td>
                            <td><span class="time-badge">Inici: <?php echo date('H:i', $hora_sortida_anterior); ?></span></td>
                            <td colspan="2"><?php echo htmlspecialchars($adreca_seu); ?></td>
                        </tr>

                        <?php if ($has_orders): ?>
                            <?php foreach ($comandes_per_flota[$f] as $c): 
                                $is_done = ($c['finalitzada'] == 1);
                                
                                // Guardem l'hora de sortida del punt anterior (Seu o Client anterior)
                                $h_sortida_punt_anterior = date('H:i', $hora_sortida_anterior);
                                
                                // Calculem quan marxarà d'aquest punt:
                                // Temps anterior + trajecte fins aquí + execució aquí
                                $hora_sortida_anterior += ($c['min_trajecte'] * 60) + ($c['temps_execucio'] * 60);
                                $h_marxa_daqui = date('H:i', $hora_sortida_anterior);
                            ?>
                                <tr class="order-row <?php echo $is_done ? 'is-done' : ''; ?>" id="row-<?php echo $c['id']; ?>">
                                    <td class="check-cell" onclick="event.stopPropagation();">
                                        <input type="checkbox" class="check-done" onchange="marcarComanda(<?php echo $c['id']; ?>, this.checked)" <?php echo $is_done ? 'checked' : ''; ?>>
                                    </td>
                                    <td onclick="window.location.href='Comanda.php?id=<?php echo $c['id']; ?>'" style="text-align: center; font-weight: bold;"><?php echo $c['ordre_ruta']; ?></td>
                                    <td onclick="window.location.href='Comanda.php?id=<?php echo $c['id']; ?>'"><strong><?php echo htmlspecialchars($c['empresa']); ?></strong></td>
                                    <td>
                                        <span class="time-badge">
                                            <i class="fas fa-play" style="font-size:0.7rem"></i> <?php echo $h_sortida_punt_anterior; ?><br>
                                            <i class="fas fa-stop" style="font-size:0.7rem"></i> <?php echo $h_marxa_daqui; ?>
                                        </span>
                                    </td>
                                    <td onclick="window.location.href='Comanda.php?id=<?php echo $c['id']; ?>'"><i class="fas fa-map-marker-alt text-danger"></i> <?php echo htmlspecialchars($c['ubicacion']); ?></td>
                                    <td class="<?php echo (stripos($c['carrega_descarrega'], 'recollida') !== false) ? 'recollida' : 'enviament'; ?>"><?php echo $c['carrega_descarrega']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <tr class="seu-row">
                            <td></td>
                            <td style="text-align: center;"><i class="fas fa-flag-checkered"></i></td>
                            <td>TORNADA MAGATZEM</td>
                            <td><span class="time-badge">Fi: <?php echo date('H:i', $hora_sortida_anterior); ?></span></td>
                            <td colspan="2"><?php echo htmlspecialchars($adreca_seu); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        <?php endfor; ?>
    </div>
</div>

<script>
function marcarComanda(id, checked) {
    const formData = new FormData();
    formData.append('update_status', '1');
    formData.append('id', id);
    formData.append('estat', checked ? 1 : 0);
    fetch('avui.php' + window.location.search, { method: 'POST', body: formData })
    .then(res => { if(res.ok) { document.getElementById('row-'+id).classList.toggle('is-done', checked); } });
}
</script>

<?php if (file_exists('footer.php')) include 'footer.php'; ?>