<?php
session_start();
// Reinicia la sessió cada cop que s'entra a la pàgina
session_unset();
session_destroy();
session_start(); 
?>
<!DOCTYPE html>
<html lang="ca">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Accés al Sistema - Optimitzador de Rutes</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
  <div class="app-container">
    <div class="topbar">
      <img src="logo.png" alt="Logo">
      <h1 class="topbar-title">Selecciona Tipus d'Usuari</h1>
    </div>

    <div class="sel-grid">
      
      <div class="sel-card">
        <h2>Administrador</h2>
        <p>Gestió total de comandes, vehicles, transportistes i optimització de rutes.</p>
        <button onclick="window.location.href='login.php'">Accedeix</button>
      </div>

      <div class="sel-card">
        <h2>Transportista</h2>
        <p>Consulta el teu itinerari diari, tasques assignades i rutes a Google Maps.</p>
        <button onclick="window.location.href='rol.php?rol=transportista'">Accedeix</button>
      </div>

    </div>
  </div>
</body>
</html>