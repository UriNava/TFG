<?php

session_start();
$rols_valids = ['admin', 'transportista'];
if (isset($_GET['rol']) && in_array($_GET['rol'], $rols_valids)) {
    $_SESSION['rol'] = $_GET['rol'];
    header('Location: calendari.php');
    exit;
} else {
    header('Location: index.php');
    exit;
}