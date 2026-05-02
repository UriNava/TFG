<?php
session_start();
require_once 'config.php';
// Incloem el fitxer on hem afegit la funció recalcularTotaLaLogistica
require_once 'funcions_logistica.php';

if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    header('Location: index.php'); exit;
}

// Canvi realitzat: Ahora usa la constante definida en env.php[cite: 6]
$api_key = GOOGLE_MAPS_API_KEY; 
$missatge = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $sortida = $_POST['sortida'];
    
    // 1. Geocodificació de l'adreça de la seu per obtenir lat/lng reals[cite: 6]
    $url = "https://maps.googleapis.com/maps/api/geocode/json?address=" . urlencode($sortida) . "&key=" . $api_key;
    $resp = json_decode(@file_get_contents($url), true);
    
    $lat_seu = $resp['results'][0]['geometry']['location']['lat'] ?? 0;
    $lng_seu = $resp['results'][0]['geometry']['location']['lng'] ?? 0;

    // 2. Actualitzem la taula de configuració amb els nous valors[cite: 6]
    $sql = "UPDATE configuracio SET
            hora_inici = :h_inici,
            hora_final = :h_final,
            hores_totals = :h_totals,
            numero_flotes = :n_flotes,
            Sortida = :sortida,
            lat = :lat,
            lng = :lng
            WHERE id = 1";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':h_inici'  => $_POST['hora_inici'],
        ':h_final'  => $_POST['hora_final'],
        ':h_totals' => $_POST['hores_totals'],
        ':n_flotes' => $_POST['numero_flotes'],
        ':sortida'  => $sortida,
        ':lat'      => $lat_seu,
        ':lng'      => $lng_seu
    ]);

    // 3. RECUPEREM LA NOVA CONFIGURACIÓ ACABADA DE GUARDAR[cite: 6]
    $stmt_c = $pdo->query("SELECT * FROM configuracio LIMIT 1");
    $nova_conf = $stmt_c->fetch(PDO::FETCH_ASSOC);

    // 4. EXECUTEM EL RECÀLCUL MASSIU (Botó de Pànic)[cite: 6]
    // Això buida la logística actual i torna a passar totes les comandes
    // pel motor d'optimització amb els nous paràmetres (més flotes, més hores, etc.)[cite: 6]
    $res = recalcularTotaLaLogistica($nova_conf, $pdo);
    
    $missatge = "Configuració guardada correctament. S'han re-optimitzat les rutes: " . $res['assignades'] . " comandes col·locades de " . $res['totals'] . " totals.";
}

// Llegim la configuració per omplir el formulari[cite: 6]
$stmt = $pdo->query("SELECT * FROM configuracio LIMIT 1");
$conf = $stmt->fetch(PDO::FETCH_ASSOC);

$pageTitle = "Configuració del Sistema"; 
include 'header.php'; 
?>

<style>
    .form-container { 
        max-width: 900px; 
        margin: 0 auto 3rem auto; 
        background: #FFF; 
        padding: 2.5rem; 
        border-radius: 8px; 
        box-shadow: 0 2px 10px rgba(0,0,0,0.05); 
    }
    
    .section-header {
        color: #2A9D8F;
        font-size: 1.3rem;
        font-weight: bold;
        margin-top: 2rem;
        margin-bottom: 1.5rem;
        border-bottom: 2px solid #2A9D8F;
        padding-bottom: 8px;
    }
    .section-header:first-of-type { margin-top: 0; }

    .form-grid { 
        display: grid; 
        grid-template-columns: 1fr 1fr; 
        gap: 1.5rem; 
        margin-bottom: 1rem;
    }
    
    .form-group.full { grid-column: span 2; }
    
    label { 
        display: block; 
        margin-bottom: 8px; 
        color: #444; 
        font-weight: 500; 
        font-size: 0.95rem; 
    }
    
    input { 
        width: 100%; 
        padding: 0.75rem; 
        border: 1px solid #ccc; 
        border-radius: 5px; 
        font-size: 1rem; 
        background-color: #fdfdfd;
    }

    .btn-submit { 
        width: 100%; 
        background: #2A9D8F; 
        color: white; 
        border: none; 
        padding: 1.2rem; 
        border-radius: 5px; 
        font-weight: bold; 
        font-size: 1.1rem; 
        cursor: pointer; 
        margin-top: 2.5rem;
        transition: background 0.3s;
    }
    .btn-submit:hover { background: #21867a; }

    .alert-success {
        background: #d4edda;
        color: #155724;
        padding: 1rem;
        border-radius: 5px;
        margin-bottom: 1.5rem;
        text-align: center;
        border: 1px solid #c3e6cb;
        font-weight: bold;
    }

    .info-box {
        background: #e9edef;
        padding: 1rem;
        border-radius: 5px;
        margin-top: 1rem;
        font-size: 0.9rem;
        color: #666;
        line-height: 1.4;
    }
</style>

<div class="form-container">
    <?php if($missatge) echo "<div class='alert-success'>$missatge</div>"; ?>

    <form method="POST">
        
        <div class="section-header">Localització de la Seu</div>
        <div class="form-grid">
            <div class="form-group full">
                <label>Adreça de Sortida i Retorn de la Flota</label>
                <input type="text" name="sortida" value="<?php echo htmlspecialchars($conf['Sortida']); ?>" required placeholder="Ex: Carrer de la Marina 10, Barcelona">
            </div>
        </div>

        <div class="section-header">Horaris de la Jornada</div>
        <div class="form-grid">
            <div class="form-group">
                <label>Hora Inici Jornada</label>
                <input type="time" name="hora_inici" value="<?php echo $conf['hora_inici']; ?>" required>
            </div>
            <div class="form-group">
                <label>Hora Final Jornada</label>
                <input type="time" name="hora_final" value="<?php echo $conf['hora_final']; ?>" required>
            </div>
        </div>

        <div class="section-header">Capacitat i Restriccions de la Flota</div>
        <div class="form-grid">
            <div class="form-group">
                <label>Límit d'Hores de Treball (Total per vehicle)</label>
                <input type="number" name="hores_totals" value="<?php echo $conf['hores_totals']; ?>" required>
            </div>
            <div class="form-group">
                <label>Número de Camions / Flotes Actives</label>
                <input type="number" name="numero_flotes" value="<?php echo $conf['numero_flotes']; ?>" required>
            </div>
        </div>

        <div class="info-box">
            <strong>Nota sobre el recàlcul:</strong> En guardar aquests paràmetres, el sistema buidarà les rutes actuals i tornarà a processar totes les comandes per optimitzar-les segons la nova configuració. Aquest procés pot trigar uns segons depenent del volum de comandes.[cite: 6]
        </div>

        <button type="submit" class="btn-submit">Guardar i Recalcular Totes les Rutes</button>

    </form>
</div>

</body>
</html>