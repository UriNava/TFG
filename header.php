<!DOCTYPE html>
<html lang="ca">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Inter', sans-serif; background: #F5F5F5; color: #333; }
    
    /* Barra superior 100% ample */
    .topbar-wrapper {
      width: 100%;
      background: #2A9D8F;
      padding: 0.8rem 2rem;
      margin-bottom: 1.5rem;
      box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    .topbar-content {
      width: 100%; /* Ocupa tot l'espai lateral */
      display: flex;
      align-items: center;
      justify-content: space-between; /* Logo+Títol a l'esquerra, Botons a la dreta */
    }

    /* Bloc Esquerra: Logo i Títol junts */
    .brand-section {
      display: flex;
      align-items: center;
      gap: 20px;
    }

    .brand-section img { 
      width: 55px; height: 55px; 
      background: #FFF; border-radius: 50%; padding: 6px; 
    }

    .brand-section h1 { 
      font-size: 1.6rem; 
      color: #FFF;
      font-weight: 700;
      margin: 0;
    }
    
    /* Bloc Dreta: Navegació */
    .nav-links { display: flex; gap: 0.6rem; align-items: center; }
    
    .nav-link { 
      text-decoration: none; 
      color: #FFF; 
      background: #3a4a5a; /* Color fosc per contrastar */
      padding: 0.6rem 1rem; 
      border-radius: 4px; 
      font-weight: 500;
      transition: all 0.3s;
      font-size: 0.9rem;
    }



    .nav-link:hover { background: #E9C46A; color: #264653; }
    .nav-link-today:hover { background: #D65A41; color: white; }

    /* CONTENIDOR FULL WIDTH PER A TOTES LES PÀGINES */
    .app-container { 
      width: 98%; 
      margin: 0 auto; 
      padding: 0 10px; 
    }

    /* Estils transversals per a botons i cards que ja tenies */
    .btn-save { width: 100%; background: #2A9D8F; color: white; border: none; padding: 1rem; border-radius: 4px; font-weight: bold; cursor: pointer; }
  </style>
</head>
<body>
  <div class="topbar-wrapper">
    <div class="topbar-content">
      <div class="brand-section">
        <a href="index.php"><img src="logo.png" alt="Logo"></a>
        <h1><?php echo isset($pageTitle) ? $pageTitle : "Gestió Logística"; ?></h1>
      </div>

      <div class="nav-links">
        <a href="calendari.php" class="nav-link">Calendari</a>
        <a href="avui.php" class="nav-link ">Avui</a>
        <a href="llistatviatges.php" class="nav-link">Llistat</a>
        <a href="comandaenvio.php" class="nav-link">Crear Comanda</a>
        <a href="configuracio.php" class="nav-link"><i class="fas fa-cog"></i></a>
      </div>
    </div>
  </div>
  <div class="app-container">