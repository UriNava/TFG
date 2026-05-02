<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['rol'])) {
    header('Location: index.php');
    exit;
}
$isAdmin = isset($_SESSION['rol']) && $_SESSION['rol'] === 'admin';

// Bloc eliminar AJAX
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    header('Content-Type: application/json');
    $id = intval($_POST['delete_id']);
    $stmt = $pdo->prepare("DELETE FROM comandes WHERE id = ?");
    echo json_encode(['success' => $stmt->execute([$id])]);
    exit;
}

// CONFIGURACIÓ DEL HEADER
$pageTitle = "Llistat de Comandes";
include 'header.php';
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
<style>
    .controls { display: flex; justify-content: space-between; margin-bottom: 1.5rem; gap: 10px; }
    .search-bar { flex: 1; }
    .search-bar input { width: 100%; padding: 0.8rem; border: 1px solid #ccc; border-radius: 4px; font-size: 1rem; }
    .filter-button { background: #2A9D8F; color: #FFF; border: none; padding: 0.8rem 1.5rem; border-radius: 4px; cursor: pointer; font-weight: bold; }
    
    .filter-popup { display: none; position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); background: #FFF; padding: 2rem; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.3); z-index: 1000; width: 350px; }
    
    .order-list { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.1); table-layout: fixed; }
    .order-list th { background: #2A9D8F; color: #FFF; padding: 1.2rem; text-align: left; font-size: 0.95rem; }
    .order-list td { padding: 1.2rem; border-bottom: 1px solid #eee; font-size: 0.95rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .order-row:hover { background: #F1F8F7; cursor: pointer; }
    .delete-button { background: none; border: none; cursor: pointer; color: #E76F51; font-size: 1.2rem; transition: color 0.2s; }
    .delete-button:hover { color: #C04B34; }
</style>

<div class="controls">
    <div class="search-bar">
        <input type="text" id="search" placeholder="Cerca ràpida per empresa, ubicació, contacte o material..." onkeyup="filterTable()">
    </div>
    <button class="filter-button" onclick="toggleFilterPopup()">Filtre Avançat</button>
</div>

<div class="filter-popup" id="filterPopup">
    <h2 style="color:#2A9D8F; margin-bottom:1rem; text-align:center;">Filtres Avançats</h2>
    <div class="form-group">
        <label>Data Execució</label>
        <input type="date" id="f_data" onchange="filterTable()">
    </div>
    <div class="form-group">
        <label>Operació</label>
        <select id="f_operacio" onchange="filterTable()">
            <option value="">Totes</option>
            <option value="Enviament">Enviament</option>
            <option value="Recollida">Recollida</option>
        </select>
    </div>
    <div class="form-group">
        <label>Material</label>
        <input type="text" id="f_material" placeholder="Cerca material..." onkeyup="filterTable()">
    </div>
    <div style="display:flex; gap:10px; margin-top:10px;">
        <button onclick="clearFilters()" style="flex:1; background:#E9C46A; color:white; border:none; padding:10px; border-radius:4px; cursor:pointer; font-weight:bold;">Neteja</button>
        <button onclick="toggleFilterPopup()" style="flex:1; background:#2A9D8F; color:white; border:none; padding:10px; border-radius:4px; cursor:pointer; font-weight:bold;">Tanca</button>
    </div>
</div>

<table class="order-list">
    <thead>
        <tr>
            <th>Empresa</th>
            <th>Contacte</th>
            <th>Ubicació</th>
            <th>Material</th> <th>Data Execució</th>
            <th>Temps execució</th>
            <th>Operació</th>
            <?php if ($isAdmin): ?><th>Accions</th><?php endif; ?>
        </tr>
    </thead>
    <tbody id="orderList">
        <?php
        $stmt = $pdo->query("SELECT id, empresa, contacto, ubicacion, material, `data final`, temps_execucio, carrega_descarrega FROM comandes ORDER BY `data final` DESC");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            echo "<tr class='order-row' data-id='".$row['id']."' data-data='".($row['data final'] ?? '')."' data-operacio='".($row['carrega_descarrega'] ?? '')."' data-material='".htmlspecialchars(strtolower($row['material'] ?? ''))."'>";
            echo "<td>" . htmlspecialchars($row['empresa'] ?? '') . "</td>";
            echo "<td>" . htmlspecialchars($row['contacto'] ?? '') . "</td>";
            echo "<td>" . htmlspecialchars($row['ubicacion'] ?? '') . "</td>";
            echo "<td>" . htmlspecialchars($row['material'] ?? '') . "</td>"; // Nova Cel·la
            echo "<td>" . htmlspecialchars($row['data final'] ?? 'Pendent') . "</td>";
            echo "<td>" . htmlspecialchars($row['temps_execucio'] ?? '0') . "</td>";
            echo "<td>" . htmlspecialchars($row['carrega_descarrega'] ?? '') . "</td>";
            if ($isAdmin) {
                echo "<td><button class='delete-button' data-id='".$row['id']."' title='Eliminar'><i class='fas fa-trash'></i></button></td>";
            }
            echo "</tr>";
        }
        ?>
    </tbody>
</table>

<script>
    function toggleFilterPopup() {
        const p = document.getElementById('filterPopup');
        p.style.display = (p.style.display === 'block') ? 'none' : 'block';
    }

    function filterTable() {
        const search = document.getElementById('search').value.toLowerCase();
        const fData = document.getElementById('f_data').value;
        const fOperacio = document.getElementById('f_operacio').value;
        const fMaterial = document.getElementById('f_material').value.toLowerCase();

        document.querySelectorAll('.order-row').forEach(row => {
            const text = row.innerText.toLowerCase();
            const rowData = row.getAttribute('data-data');
            const rowOperacio = row.getAttribute('data-operacio');
            const rowMaterial = row.getAttribute('data-material');
            
            let visible = text.includes(search);
            
            if (fData && rowData !== fData) visible = false;
            if (fOperacio && rowOperacio !== fOperacio) visible = false;
            if (fMaterial && !rowMaterial.includes(fMaterial)) visible = false;

            row.style.display = visible ? "" : "none";
        });
    }

    function clearFilters() {
        document.getElementById('f_data').value = '';
        document.getElementById('f_operacio').value = '';
        document.getElementById('f_material').value = '';
        document.getElementById('search').value = '';
        filterTable();
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.order-row').forEach(row => {
            row.ondblclick = function(e) {
                if (!e.target.closest('.delete-button')) {
                    window.location.href = 'Comanda.php?id=' + this.getAttribute('data-id');
                }
            }
        });
        
        document.querySelectorAll('.delete-button').forEach(btn => {
            btn.onclick = function(e) {
                e.stopPropagation();
                const id = this.getAttribute('data-id');
                if (confirm('Estàs segur que vols eliminar aquesta comanda?')) {
                    fetch('llistatviatges.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'delete_id=' + id
                    }).then(res => {
                        if(res.ok) this.closest('tr').remove();
                    });
                }
            }
        });
    });
</script>
</body>
</html>