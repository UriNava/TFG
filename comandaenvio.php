<?php
session_start();

// --- 1. BLOQUEIG DE SEGURETAT ESTRICTE ---
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
    if (isset($_SESSION['auth_transportista'])) {
        header('Location: avui.php');
    } else {
        header('Location: login.php');
    }
    exit;
}

require_once 'config.php'; 
require_once 'funcions_logistica.php'; 

$success = false; 
$missatge_error = "";

// FUNCIÓ DE GEOCODIFICACIÓ
function obtenirCoordenades($adreça) {
    // Canvi realitzat: Ahora usa la constante definida en env.php
    $api_key = GOOGLE_MAPS_API_KEY; 
    $adreça_neta = urlencode($adreça . ", Catalunya, Espanya");
    $url = "https://maps.googleapis.com/maps/api/geocode/json?address=$adreça_neta&key=$api_key";
    $resposta = @file_get_contents($url);
    if ($resposta) {
        $dades = json_decode($resposta, true);
        if (isset($dades['status']) && $dades['status'] == 'OK') {
            return [
                'lat' => $dades['results'][0]['geometry']['location']['lat'], 
                'lng' => $dades['results'][0]['geometry']['location']['lng']
            ];
        }
    }
    return ['lat' => null, 'lng' => null];
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    ignore_user_abort(true);
    set_time_limit(300);

    $coords = obtenirCoordenades($_POST['ubicacion']);
    if ($coords['lat'] !== null) {
        try {
            $contingut_arxiu = (isset($_FILES['albara']) && $_FILES['albara']['error'] == 0) ? file_get_contents($_FILES['albara']['tmp_name']) : null;
            
            $sql = "INSERT INTO comandes (ubicacion, descripcion, contacto, empresa, telefono, email, `data 1`, `data 2`, `data 3`, material, albara, carrega_descarrega, temps_execucio, lat, lng, flota_assignada, ordre_ruta, finalitzada) 
                    VALUES (:ubi, :desc, :cont, :emp, :tel, :email, :d1, :d2, :d3, :mat, :alb, :cd, :temps, :lat, :lng, 0, 0, 0)";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':ubi' => $_POST['ubicacion'], ':desc' => $_POST['descripcion'], ':cont' => $_POST['contacto'], ':emp' => $_POST['empresa'],
                ':tel' => $_POST['telefono'], ':email' => $_POST['email'], ':d1' => $_POST['data_1'], ':d2' => $_POST['data_2'],
                ':d3' => $_POST['data_3'], ':mat' => $_POST['material'], ':alb' => $contingut_arxiu, ':cd' => $_POST['carrega_descarrega'],
                ':temps' => $_POST['temps_execucio'], ':lat' => $coords['lat'], ':lng' => $coords['lng']
            ]);

            $comanda_id = $pdo->lastInsertId();
            $stmt_conf = $pdo->query("SELECT * FROM configuracio LIMIT 1");
            $conf = $stmt_conf->fetch(PDO::FETCH_ASSOC);

            $res_opt = intentarAssignarComandaOptimitzada($comanda_id, $conf, $pdo);

            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                echo json_encode(['status' => 'ok', 'id' => $comanda_id]);
                exit;
            }

        } catch (PDOException $e) { $missatge_error = "Error: " . $e->getMessage(); }
    } else { $missatge_error = "No s'ha pogut geolocalitzar l'adreça."; }
}

$pageTitle = "Crear Comanda";
include 'header.php';
?>

<style>
    .form-container { max-width: 900px; margin: 0 auto 3rem auto; background: #FFF; padding: 2.5rem; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
    .section-header { color: #2A9D8F; font-size: 1.3rem; font-weight: bold; margin-top: 2rem; margin-bottom: 0.5rem; border-bottom: 2px solid #2A9D8F; padding-bottom: 8px; }
    .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-bottom: 1rem; }
    .form-group.full { grid-column: span 2; }
    label { display: block; margin-bottom: 8px; color: #444; font-weight: 500; font-size: 0.95rem; }
    input, textarea, select { width: 100%; padding: 0.75rem; border: 1px solid #ccc; border-radius: 5px; font-size: 1rem; }
    .btn-submit { width: 100%; background: #2A9D8F; color: white; border: none; padding: 1.2rem; border-radius: 5px; font-weight: bold; font-size: 1.1rem; cursor: pointer; margin-top: 2.5rem; transition: 0.3s; }
    
    /* ESTILS ESTAT FIXA CANTONADA */
    #status-corner { position: fixed; bottom: 30px; right: 30px; z-index: 10000; pointer-events: none; }
    .badge-ui { 
        background: #264653; color: white; padding: 15px 25px; border-radius: 50px; 
        box-shadow: 0 5px 20px rgba(0,0,0,0.3); display: none; align-items: center; gap: 12px; 
        transition: 0.4s;
    }
    .badge-ui.active { display: flex; animation: slideIn 0.4s ease-out; }
    .badge-ui.success { background: #2A9D8F; }
    .fa-spin { animation: spin 1s linear infinite; }
    @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
    @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
</style>

<div class="form-container">
    <form id="crearForm" method="POST" enctype="multipart/form-data">
      <div class="section-header">Informació del Client</div>
      <div class="form-grid">
          <div class="form-group"><label>Empresa / Nom Fiscal</label><input type="text" name="empresa" required></div>
          <div class="form-group"><label>Persona de Contacte</label><input type="text" name="contacto"></div>
          <div class="form-group"><label>Email del Client</label><input type="email" name="email"></div>
          <div class="form-group"><label>Telèfon</label><input type="text" name="telefono"></div>
          <div class="form-group full"><label>Direcció d'Entrega</label><input type="text" name="ubicacion" required placeholder="Ex: Carrer de Balmes 120, Barcelona"></div>
      </div>
      
      <div class="section-header">Detalls i Logística</div>
      <div class="form-grid">
          <div class="form-group"><label>Tipus de Material</label><input type="text" name="material"></div>
          <div class="form-group"><label>Albarà Original</label><input type="file" name="albara" accept=".pdf,.jpg,.jpeg,.png"></div>
          <div class="form-group"><label>Execució (min)</label><input type="number" name="temps_execucio" value="30"></div>
          <div class="form-group">
            <label>Operació</label>
            <select name="carrega_descarrega">
              <option value="Enviament" selected>Enviament</option>
              <option value="Recollida">Recollida</option>
            </select>
          </div>
          <div class="form-group full"><label>Descripció</label><textarea name="descripcion" rows="2"></textarea></div>
      </div>
      
      <div class="section-header">Dates Acceptades</div>
      <div class="form-grid">
          <div class="form-group"><label>Data 1</label><input type="date" name="data_1"></div>
          <div class="form-group"><label>Data 2</label><input type="date" name="data_2"></div>
          <div class="form-group"><label>Data 3</label><input type="date" name="data_3"></div>
      </div>
      
      <button type="submit" id="btnSubmit" class="btn-submit">Registrar Comanda</button>
    </form>
</div>

<div id="status-corner">
    <div id="badge-ui" class="badge-ui">
        <i id="badge-icon" class="fas fa-circle-notch fa-spin"></i>
        <span id="badge-text">Optimitzant ruta...</span>
    </div>
</div>

<script>
document.getElementById('crearForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const btn = document.getElementById('btnSubmit');
    const badge = document.getElementById('badge-ui');
    const icon = document.getElementById('badge-icon');
    const text = document.getElementById('badge-text');

    btn.disabled = true;
    btn.style.opacity = '0.5';
    
    // Activar boleta de càrrega
    badge.classList.add('active');

    const formData = new FormData(this);

    fetch('comandaenvio.php', {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => response.json())
    .then(data => {
        // Canvi a Pop-up d'èxit verd
        badge.classList.add('success');
        icon.className = 'fas fa-check-circle';
        text.innerText = 'Comanda i ruta creades!';

        setTimeout(() => {
            window.location.href = 'llistatviatges.php';
        }, 1500);
    })
    .catch(error => {
        console.error('Error:', error);
        badge.classList.remove('active');
        btn.disabled = false;
        btn.style.opacity = '1';
        alert("Error en el registre.");
    });
});
</script>
</body>
</html>s