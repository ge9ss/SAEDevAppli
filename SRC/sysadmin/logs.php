<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'sysadmin') {
    header('Location: ../login.php');
    exit;
}

$type = $_GET['type'] ?? 'success';

/* =========================
   Lecture des logs JSON
   ========================= */
function read_json_logs(string $file): array
{
    if (!file_exists($file) || !is_readable($file)) {
        return [];
    }

    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }

    $logs = [];

    foreach ($lines as $line) {
        $data = json_decode($line, true);
        if (is_array($data)) {
            $logs[] = $data;
        }
    }

    return array_reverse($logs);
}

/* =========================
   Lecture des logs SSH via journalctl
   ========================= */
function read_ssh_logs(): array
{
    $output = shell_exec("sudo /usr/bin/journalctl -u ssh --no-pager 2>/dev/null | tail -n 50");

    if (!$output || trim($output) === '') {
        return [];
    }

    $lines = explode("\n", trim($output));
    $logs = [];

    foreach ($lines as $line) {
        $entry = [
            'date' => '',
            'user' => '',
            'ip' => '',
            'status' => '',
            'details' => ''
        ];

        $entry['date'] = substr($line, 0, 15);
        $entry['details'] = $line;

        if (preg_match('/Accepted password for (\S+) from ([0-9\.]+)/', $line, $m)) {
            $entry['user'] = $m[1];
            $entry['ip'] = $m[2];
            $entry['status'] = 'SUCCESS';
            $logs[] = $entry;
        } elseif (preg_match('/Accepted publickey for (\S+) from ([0-9\.]+)/', $line, $m)) {
            $entry['user'] = $m[1];
            $entry['ip'] = $m[2];
            $entry['status'] = 'SUCCESS (KEY)';
            $logs[] = $entry;
        } elseif (preg_match('/Failed password for (invalid user )?(\S+) from ([0-9\.]+)/', $line, $m)) {
            $entry['user'] = $m[2];
            $entry['ip'] = $m[3];
            $entry['status'] = 'FAILED';
            $logs[] = $entry;
        } elseif (preg_match('/session opened for user (\S+)/', $line, $m)) {
            $entry['user'] = $m[1];
            $entry['status'] = 'SESSION OPENED';
            $logs[] = $entry;
        } elseif (preg_match('/session closed for user (\S+)/', $line, $m)) {
            $entry['user'] = $m[1];
            $entry['status'] = 'SESSION CLOSED';
            $logs[] = $entry;
        }
    }

    return array_reverse($logs);
}

/* =========================
   Chargement selon le type
   ========================= */
$title = '';
$logs = [];

if ($type === 'success') {
    $title = "Journal d'activité 1 - Connexions réussies";
    $logs = read_json_logs(__DIR__ . '/../logs/login_success.jsonl');
} elseif ($type === 'failed') {
    $title = "Journal d'activité 2 - Connexions échouées";
    $logs = read_json_logs(__DIR__ . '/../logs/login_failed.jsonl');
} elseif ($type === 'ssh') {
    $title = "Journal d'activité 3 - Connexions SSH";
    $logs = read_ssh_logs();
} else {
    $title = "Journal d'activité";
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($title); ?></title>
    <link rel="stylesheet" href="../style/styles.css">
    <style>
        .table-logs {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        .table-logs th,
        .table-logs td {
            border: 1px solid #ddd;
            padding: 10px;
            text-align: left;
            vertical-align: top;
        }

        .table-logs th {
            background: #f3f3f3;
        }

        .status-success {
            font-weight: bold;
            color: #1f7a1f;
        }

        .status-failed {
            font-weight: bold;
            color: #b22222;
        }

        .status-opened,
        .status-closed,
        .status-key {
            font-weight: bold;
            color: #004fa3;
        }

        .note-log {
            margin-top: 1rem;
            font-style: italic;
        }

        .card h1 {
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>
    <header class="nav">
        <div class="brand">
            <a href="sysadmin.php" class="brand-link">
                <img src="../images/logo_sae.webp" alt="Logo de la SAE">
            </a>
            <span class="badge">Journaux d'activité</span>
        </div>
        <ul>
            <li><a href="sysadmin.php" style="color: rgb(0,79,163);">Retour au tableau de bord</a></li>
            <li><a href="../logout.php" class="btn secondary">Déconnexion</a></li>
        </ul>
    </header>

    <main class="container">
        <section class="card">
            <h1><?php echo htmlspecialchars($title); ?></h1>

            <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:16px;">
                <a href="logs.php?type=success" class="btn">Journal 1</a>
                <a href="logs.php?type=failed" class="btn">Journal 2</a>
                <a href="logs.php?type=ssh" class="btn">Journal 3</a>
            </div>

            <?php if (empty($logs)): ?>
                <p class="note-log">Aucune donnée disponible pour ce journal.</p>
            <?php else: ?>
                <table class="table-logs">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Utilisateur</th>
                            <th>Adresse IP</th>
                            <th>Statut</th>
                            <th>Détails</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <?php
                                $date = $log['date'] ?? '';
                                $user = $log['login'] ?? ($log['user'] ?? '');
                                $ip = $log['ip'] ?? '';
                                $status = $log['status'] ?? '';
                                $details = $log['details'] ?? '';

                                $statusClass = '';
                                if (strpos($status, 'SUCCESS') !== false) {
                                    $statusClass = 'status-success';
                                } elseif (strpos($status, 'FAILED') !== false) {
                                    $statusClass = 'status-failed';
                                } elseif (strpos($status, 'OPENED') !== false) {
                                    $statusClass = 'status-opened';
                                } elseif (strpos($status, 'CLOSED') !== false) {
                                    $statusClass = 'status-closed';
                                } elseif (strpos($status, 'KEY') !== false) {
                                    $statusClass = 'status-key';
                                }
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($date); ?></td>
                                <td><?php echo htmlspecialchars($user); ?></td>
                                <td><?php echo htmlspecialchars($ip); ?></td>
                                <td class="<?php echo $statusClass; ?>">
                                    <?php echo htmlspecialchars($status); ?>
                                </td>
                                <td><?php echo htmlspecialchars($details); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
