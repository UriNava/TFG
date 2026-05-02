<?php

session_start();

// Credencials fixes (pots canviar a BD si vols)
$ADMIN_USER = 'admin';
$ADMIN_PASS = 'admin123';
$error = '';

// Si ja estàs loguejat, et portem directament al calendari
if (isset($_SESSION['rol']) && $_SESSION['rol'] === 'admin') {
    header('Location: calendari.php');
    exit;
}

// Processar el POST del formulari
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = $_POST['username'] ?? '';
    $pass = $_POST['password'] ?? '';
    if ($user === $ADMIN_USER && $pass === $ADMIN_PASS) {
        // Autenticació correcta
        $_SESSION['rol'] = 'admin';
        header('Location: calendari.php');
        exit;
    } else {
        $error = 'Usuari o contrasenya incorrectes';
    }
}
?>

<!DOCTYPE html>
<html lang="ca">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Accés Administrador</title>
  <style>
    /* Reset & base identical to index.html */
    * { margin:0; padding:0; box-sizing:border-box; }
    body { font-family:'Inter', sans-serif; background:#F5F5F5; color:#333; }
    .app-container { max-width:900px; margin:0 auto; padding:2rem; }
    .topbar {
      display:flex; align-items:center; justify-content:center;
      background:#2A9D8F; color:#FFF; padding:2rem; border-radius:8px;
      box-shadow:0 2px 4px rgba(0,0,0,0.1); position:relative;
    }
    .topbar img {
      position:absolute; left:2rem; width:65px; height:65px; cursor:pointer;
      background:#FFF; border-radius:50%; padding:6px;
      box-shadow:0 2px 4px rgba(0,0,0,0.1);
      top:57.5%; transform:translateY(-60%); transition:transform .3s ease;
    }
    .topbar img:hover { transform:translateY(-60%) scale(1.1); }
    .topbar h1 { font-size:1.8rem; text-align:center; }

    .card {
      background:#FFF; border-radius:8px; box-shadow:0 2px 4px rgba(0,0,0,0.1);
      padding:2rem; margin-top:1.5rem;
    }
    .card h3 { margin-bottom:1rem; color:#2A9D8F; }
    .form-group { margin-bottom:1rem; }
    .form-group label { display:block; margin-bottom:.5rem; font-size:.9rem; }
    .form-group input { width:100%; padding:.5rem; border:1px solid #CCC; border-radius:4px; }
    .error { color:#E76F51; margin-bottom:1rem; }
    .btn { padding:.75rem 1.5rem; border:none; border-radius:4px; cursor:pointer; }
    .btn-primary { background:#2A9D8F; color:#FFF; }
  </style>
</head>
<body>
  <div class="app-container">
    <div class="topbar">
       <a href="index.php">
    <img src="logo.png" alt="Logo">
  </a>
      <h1>Accés Administrador</h1>
    </div>
    <div class="card">
      <h3>Inicia sessió</h3>
      <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>
      <form method="POST" action="login.php">
        <div class="form-group">
          <label for="username">Usuari</label>
          <input type="text" id="username" name="username" required>
        </div>
        <div class="form-group">
          <label for="password">Contrasenya</label>
          <input type="password" id="password" name="password" required>
        </div>
        <button type="submit" class="btn btn-primary">Accedeix</button>
      </form>
    </div>
  </div>
</body>
</html>