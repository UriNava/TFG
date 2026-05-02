<?php
require_once 'config.php';
session_start();

// --- 1. SEGURETAT ---
if (!isset($_SESSION['rol']) && !isset($_SESSION['auth_transportista'])) {
    header('Location: login.php');
    exit;
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$isAdmin = (isset($_SESSION['rol']) && $_SESSION['rol'] === 'admin');

// --- 2. ACCIONS DE LA PÀGINA ---

// Eliminar Albarà Original
if ($isAdmin && isset($_POST['delete_albara'])) {
    try {
        $stmt = $pdo->prepare("UPDATE comandes SET albara = NULL WHERE id = ?");
        $stmt->execute([$id]);
        header("Location: Comanda.php?id=$id&status=albara_deleted");
        exit;
    } catch (PDOException $e) { $error = "Error: " . $e->getMessage(); }
}

// Pujar Albarà Signat
if (isset($_POST['upload_signat'])) {
    if (isset($_FILES['albara_signat']) && $_FILES['albara_signat']['error'] == 0) {
        try {
            $stmt = $pdo->prepare("UPDATE comandes SET albara_signat = :signat WHERE id = :id");
            $stmt->execute([
                ':signat' => file_get_contents($_FILES['albara_signat']['tmp_name']),
                ':id' => $id
            ]);
            header("Location: Comanda.php?id=$id&status=signat_ok");
            exit;
        } catch (PDOException $e) { $error = "Error: " . $e->getMessage(); }
    }
}

// GUARDAR CANVIS I RE-OPTIMITZAR (AJAX)
if ($isAdmin && isset($_POST['save_changes'])) {
    ignore_user_abort(true);
    set_time_limit(300);

    try {
        require_once 'funcions_logistica.php';
        $temps_exec = isset($_POST['temps_execucio']) ? (int)$_POST['temps_execucio'] : 0;

        $params = [
            ':emp'      => $_POST['empresa'],
            ':cont'     => $_POST['contacto'],
            ':tel'      => $_POST['telefono'],
            ':email'    => $_POST['email'],
            ':ubi'      => $_POST['ubicacion'], // Verificat que arriba del form
            ':d1'       => $_POST['data_1'],
            ':d2'       => $_POST['data_2'],
            ':d3'       => $_POST['data_3'],
            ':mat'      => $_POST['material'],
            ':desc'     => $_POST['descripcion'],
            ':temps'    => $temps_exec,
            ':oper'     => $_POST['carrega_descarrega'],
            ':id'       => $id
        ];

        $sql = "UPDATE comandes SET 
                empresa = :emp, contacto = :cont, telefono = :tel, email = :email, 
                ubicacion = :ubi, `data 1` = :d1, `data 2` = :d2, `data 3` = :d3, 
                material = :mat, descripcion = :desc, temps_execucio = :temps,
                carrega_descarrega = :oper,
                `data final` = NULL, flota_assignada = 0, ordre_ruta = 0, min_trajecte = 0 
                WHERE id = :id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $stmt_conf = $pdo->query("SELECT * FROM configuracio LIMIT 1");
        $conf = $stmt_conf->fetch(PDO::FETCH_ASSOC);

        $res_opt = intentarAssignarComandaOptimitzada($id, $conf, $pdo);

        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
            echo json_encode(['status' => $res_opt ? 'updated' : 'pending']);
            exit;
        }
        header("Location: Comanda.php?id=$id&status=" . ($res_opt ? "updated" : "pending"));
        exit;
    } catch (PDOException $e) { 
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) { echo json_encode(['status' => 'error']); exit; }
        $error = "Error: " . $e->getMessage(); 
    }
}

// Obtenir dades actuals
$stmt = $pdo->prepare("SELECT * FROM comandes WHERE id = ?");
$stmt->execute([$id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$order) die('Comanda no trobada.');

$pageTitle = "Detalls de la Comanda #" . $id;
include 'header.php';
?>

<style>
    .container-detall { max-width: 1000px; margin: 0 auto 3rem auto; background: #FFF; padding: 2.5rem; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 2.5rem; }
    h2 { color: #2A9D8F; border-bottom: 2px solid #2A9D8F; padding-bottom: 8px; margin-bottom: 1.5rem; font-size: 1.3rem; font-weight: bold; }
    .form-group { margin-bottom: 1.2rem; }
    label { display: block; font-weight: 600; font-size: 0.9rem; color: #555; margin-bottom: 5px; }
    input, textarea, select { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 5px; background: #fdfdfd; font-size: 1rem; }
    .system-only { background: #eee !important; color: #666 !important; cursor: not-allowed; }
    .actions { margin-top: 2rem; display: flex; gap: 1rem; justify-content: flex-end; border-top: 1px solid #eee; padding-top: 2rem; }
    .btn { padding: 12px 24px; border-radius: 5px; border: none; cursor: pointer; font-weight: bold; text-decoration: none; font-size: 0.95rem; display: inline-flex; align-items: center; justify-content: center; transition: 0.3s; }
    .btn-edit { background: #E9C46A; color: #FFF; }
    .btn-save { background: #E76F51; color: white; display: none; }
    .btn-back { background: #2A9D8F; color: white; }
    .btn-download { background: #2A9D8F; color: white; gap: 8px; margin-bottom: 10px; }
    .btn-delete { background: #E76F51; color: white; display: none; padding: 8px 15px; font-size: 0.85rem; margin-left: 10px; }
    .status-msg { background: #d4edda; color: #155724; padding: 1rem; border-radius: 5px; margin-bottom: 1.5rem; text-align: center; border: 1px solid #c3e6cb; }
    .section-signat { margin-top: 30px; padding: 20px; border: 2px dashed #2A9D8F; border-radius: 8px; background: #f9fdfc; }

    /* SISTEMA DE LA CANTONADA */
    #status-corner { position: fixed; bottom: 30px; right: 30px; z-index: 10000; }
    .badge-status { 
        background: #264653; color: white; padding: 15px 25px; border-radius: 50px; 
        box-shadow: 0 4px 15px rgba(0,0,0,0.3); display: none; align-items: center; gap: 12px; 
    }
    .badge-status.active { display: flex; animation: slideIn 0.4s ease-out; }
    .badge-status.success { background: #2A9D8F; }
    .fa-spin { animation: spin 1s linear infinite; }
    @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
    @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
</style>

<div class="container-detall">
    <?php if(isset($_GET['status'])): ?>
        <div class="status-msg">
            <?php 
                if($_GET['status'] == 'updated') echo "✅ Canvis guardats i ruta optimitzada.";
                elseif($_GET['status'] == 'signat_ok') echo "✅ Albarà signat pujat correctament.";
                elseif($_GET['status'] == 'albara_deleted') echo "🗑️ Albarà original eliminat.";
                else echo "⚠️ Guardat. No hi ha lloc lliure (Pendent).";
            ?>
        </div>
    <?php endif; ?>

    <form id="editForm" method="POST" enctype="multipart/form-data">
        <div class="grid">
            <div>
                <h2>Informació del Client</h2>
                <div class="form-group"><label>Empresa</label><input type="text" name="empresa" value="<?= htmlspecialchars($order['empresa']) ?>" readonly></div>
                <div class="form-group"><label>Persona de Contacte</label><input type="text" name="contacto" value="<?= htmlspecialchars($order['contacto']) ?>" readonly></div>
                <div class="form-group"><label>Email</label><input type="email" name="email" value="<?= htmlspecialchars($order['email']) ?>" readonly></div>
                <div class="form-group"><label>Telèfon</label><input type="text" name="telefono" value="<?= htmlspecialchars($order['telefono']) ?>" readonly></div>
                <div class="form-group"><label>Ubicació</label><input type="text" name="ubicacion" id="ubicacion_input" value="<?= htmlspecialchars($order['ubicacion']) ?>" readonly></div>
                <div class="form-group"><label>Data Final Assignada (Sistema)</label><input type="text" class="system-only" value="<?= $order['data final'] ?? 'Pendent' ?>" readonly></div>
            </div>

            <div>
                <h2>Dates i Logística</h2>
                <div class="form-group"><label>Data 1</label><input type="date" name="data_1" value="<?= $order['data 1'] ?>" readonly></div>
                <div class="form-group"><label>Data 2</label><input type="date" name="data_2" value="<?= $order['data 2'] ?>" readonly></div>
                <div class="form-group"><label>Data 3</label><input type="date" name="data_3" value="<?= $order['data 3'] ?>" readonly></div>
                <div class="form-group"><label>Temps d'Execució (minuts)</label><input type="number" name="temps_execucio" value="<?= $order['temps_execucio'] ?>" readonly></div>
                <div class="form-group">
                    <label>Tipus d'Operació</label>
                    <select name="carrega_descarrega" disabled>
                        <option value="Enviament" <?= $order['carrega_descarrega'] == 'Enviament' ? 'selected' : '' ?>>Enviament</option>
                        <option value="Recollida" <?= $order['carrega_descarrega'] == 'Recollida' ? 'selected' : '' ?>>Recollida</option>
                    </select>
                </div>
            </div>

            <div style="grid-column: span 2;">
                <h2>Detalls del Servei</h2>
                <div class="form-group"><label>Material</label><textarea name="material" rows="2" readonly><?= htmlspecialchars($order['material']) ?></textarea></div>
                <div class="form-group"><label>Descripció</label><textarea name="descripcion" rows="3" readonly><?= htmlspecialchars($order['descripcion']) ?></textarea></div>
                
                <div class="form-group">
                    <label>Document Albarà (Oficina)</label>
                    <div id="albaraDisplay">
                        <?php if (!empty($order['albara'])): ?>
                            <a href="descarregar_albara.php?id=<?= $id ?>" class="btn btn-download">📥 Descarregar Albarà</a>
                            <?php if ($isAdmin): ?>
                                <button type="submit" name="delete_albara" id="deleteAlbaraBtn" class="btn btn-delete" onclick="return confirm('Vols esborrar l\'arxiu?')">🗑️ Esborrar fitxer</button>
                            <?php endif; ?>
                        <?php else: ?>
                            <p style="color: #888; font-style: italic;">No hi ha cap document adjunt per l'oficina.</p>
                        <?php endif; ?>
                    </div>
                    <?php if ($isAdmin): ?>
                        <input type="file" id="albaraInput" name="albara" style="display: none; margin-top: 15px;" accept=".pdf,.jpg,.jpeg,.png">
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="actions">
            <a href="<?= $isAdmin ? 'llistatviatges.php' : 'avui.php' ?>" class="btn btn-back">Tornar</a>
            <?php if ($isAdmin): ?>
                <button type="button" id="editBtn" class="btn btn-edit" onclick="enableEdit()">Editar Comanda</button>
                <button type="submit" name="save_changes" id="saveBtn" class="btn btn-save">Guardar Canvis</button>
            <?php endif; ?>
        </div>
    </form>

    <div class="section-signat">
        <h2><i class="fas fa-file-signature"></i> Retorn d'Albarà Signat</h2>
        <form method="POST" enctype="multipart/form-data">
            <div class="form-group">
                <label>Selecciona el document firmat (PDF o Imatge):</label>
                <input type="file" name="albara_signat" accept="image/*,application/pdf" required>
            </div>
            <button type="submit" name="upload_signat" class="btn" style="background: #2A9D8F; color: white; width: 100%; margin-top: 10px;">
                Penjar Albarà Signat
            </button>
        </form>

        <?php if (!empty($order['albara_signat'])): ?>
            <div style="margin-top: 15px; padding: 15px; background: #d4edda; color: #155724; border-radius: 5px; border: 1px solid #c3e6cb;">
                <strong>✅ Albarà firmat disponible:</strong> 
                <a href="veure_signat.php?id=<?= $id ?>" target="_blank" style="margin-left: 10px; font-weight: bold; color: #155724; text-decoration: underline;">
                    Veure document signat
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<div id="status-corner">
    <div id="badge-ui" class="badge-status">
        <i id="badge-icon" class="fas fa-circle-notch fa-spin"></i>
        <span id="badge-text">Optimitzant ruta...</span>
    </div>
</div>

<script>
function enableEdit() {
    document.querySelectorAll('#editForm input, #editForm textarea').forEach(el => {
        if (!el.classList.contains('system-only')) {
            el.removeAttribute('readonly');
            el.style.background = "#fff";
            el.style.border = "1px solid #2A9D8F";
        }
    });
    const select = document.querySelector('select[name="carrega_descarrega"]');
    if(select) select.removeAttribute('disabled');
    
    const albaraInput = document.getElementById('albaraInput');
    if(albaraInput) albaraInput.style.display = 'block';
    const deleteBtn = document.getElementById('deleteAlbaraBtn');
    if(deleteBtn) deleteBtn.style.display = 'inline-flex';

    document.getElementById('editBtn').style.display = 'none';
    document.getElementById('saveBtn').style.display = 'inline-block';
}

document.getElementById('editForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const btn = document.getElementById('saveBtn');
    const badge = document.getElementById('badge-ui');
    const icon = document.getElementById('badge-icon');
    const text = document.getElementById('badge-text');

    btn.disabled = true;
    btn.innerHTML = 'Processant...';
    
    // Activar boleta a la cantonada
    badge.classList.add('active');

    const formData = new FormData(this);
    formData.append('save_changes', '1');

    fetch(window.location.href, {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => response.json())
    .then(data => {
        // Èxit: pop-up verd a la cantonada
        badge.classList.add('success');
        icon.className = 'fas fa-check-circle';
        text.innerText = 'Ruta optimitzada correctament!';

        setTimeout(() => {
            window.location.href = 'Comanda.php?id=<?= $id ?>&status=' + data.status;
        }, 1500);
    })
    .catch(err => {
        console.error(err);
        badge.classList.remove('active');
        btn.disabled = false;
        btn.innerHTML = 'Guardar Canvis';
    });
});
</script>
</body>
</html>