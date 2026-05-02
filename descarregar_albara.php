<?php
require_once 'config.php';
session_start();

// 1. Verificació de seguretat
if (!isset($_SESSION['rol']) || !isset($_GET['id'])) {
    die("Accés denegat.");
}

$id = intval($_GET['id']);

// 2. Consulta de l'albarà binari
$stmt = $pdo->prepare("SELECT albara FROM comandes WHERE id = ?");
$stmt->execute([$id]);
$res = $stmt->fetch(PDO::FETCH_ASSOC);

// 3. Verificació de contingut
if ($res && !empty($res['albara'])) {
    // NETEJA EL BUFFER (Molt important per evitar la pantalla en blanc)
    if (ob_get_length()) ob_end_clean();

    // 4. CAPSAlERES DE DESCÀRREGA
    // Definim que és un PDF (pots canviar-ho a application/octet-stream per a qualsevol fitxer)
    header("Content-Type: application/pdf"); 
    header("Content-Disposition: attachment; filename=\"Albara_Comanda_$id.pdf\"");
    header("Content-Length: " . strlen($res['albara']));
    header("Cache-Control: no-cache, must-revalidate");
    header("Pragma: no-cache");

    // 5. Enviar el contingut binari
    echo $res['albara'];
    exit;
} else {
    die("L'albarà per a la comanda #$id no existeix o està buit.");
}
?>