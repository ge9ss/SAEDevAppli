<?php
session_start();
require_once __DIR__ . '/inc/db.php';

$message = '';

/* =========================
   IP utilisateur
   ========================= */
function get_client_ip(): string
{
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($ips[0]);
    }
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

/* =========================
   Écriture logs JSON
   ========================= */
function write_json_log(string $filePath, array $entry): void
{
    $dir = dirname($filePath);

    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $json = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    file_put_contents($filePath, $json . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function log_success(string $login): void
{
    write_json_log(__DIR__ . '/logs/login_success.jsonl', [
        'login' => $login,
        'date' => date('Y-m-d H:i:s'),
        'ip' => get_client_ip(),
        'status' => 'success'
    ]);
}

function log_failed(string $login): void
{
    write_json_log(__DIR__ . '/logs/login_failed.jsonl', [
        'login' => $login,
        'date' => date('Y-m-d H:i:s'),
        'ip' => get_client_ip(),
        'status' => 'failed'
    ]);
}

/* =========================
   Traitement formulaire
   ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $login = trim($_POST['login'] ?? '');
    $mot_de_passe = trim($_POST['mot_de_passe'] ?? '');

    if ($login === '' || $mot_de_passe === '') {
        $message = 'Veuillez remplir tous les champs.';
    } else {

        $sql = "SELECT id, login, mot_de_passe, role FROM utilisateur WHERE login = ? LIMIT 1";
        $stmt = mysqli_prepare($mysqli, $sql);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 's', $login);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $user = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);

            if ($user && $user['mot_de_passe'] === $mot_de_passe) {

                $_SESSION['id_user'] = $user['id'];
                $_SESSION['login'] = $user['login'];
                $_SESSION['role'] = $user['role'];

                log_success($login);

                if ($user['role'] === 'adminweb') {
                    header('Location: admin/admin.php');
                } elseif ($user['role'] === 'tech') {
                    header('Location: tech/tech.php');
                } elseif ($user['role'] === 'sysadmin') {
                    header('Location: sysadmin/sysadmin.php');
                } else {
                    header('Location: index.php');
                }
                exit;

            } else {
                log_failed($login);
                $message = 'Identifiants incorrects.';
            }
        } else {
            $message = 'Erreur SQL.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Connexion</title>
    <link rel="stylesheet" href="style/styles.css">
</head>

<body>

<!-- ✅ HEADER -->
<header class="nav">
    <div class="brand">
	<a href="index.php" class="brand-link">
        <img src="images/logo_sae.webp" alt="Logo SAE">
	</a>
        <span class="badge">Parc Info</span>
    </div>

    <ul>
        <li><a href="index.php">Accueil</a></li>
    </ul>
</header>

<!-- ✅ CONTENU -->
<main class="container">
    <section class="card" style="max-width:420px; margin:60px auto;">
        <h1>Connexion</h1>

        <?php if ($message): ?>
            <p style="color:red;"><?php echo htmlspecialchars($message); ?></p>
        <?php endif; ?>

        <form method="post" class="form">
            <label>Login
                <input class="input" type="text" name="login" required>
            </label>

            <label>Mot de passe
                <input class="input" type="password" name="mot_de_passe" required>
            </label>

            <button class="button" type="submit">Se connecter</button>
        </form>
    </section>
</main>

</body>
</html>
