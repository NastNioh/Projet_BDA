<?php
// user.php — Tableau de bord Utilisateur
require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pdo      = getConnection();
$userId   = $_SESSION['user_id'];
$username = $_SESSION['username'];

$message     = '';
$messageType = '';

// ============================================================
// TRAITEMENT DES ACTIONS
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    // ------------------------------------------------------------
    // 1) AJOUTER UN CLIENT
    // ------------------------------------------------------------
    if ($_POST['action'] === 'ajouter_client') {
        $nom = trim($_POST['nom_client'] ?? '');

        if ($nom === '') {
            $message = "Le nom du client est obligatoire.";
            $messageType = 'warning';
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO compte (nom_client, solde, user_id)
                VALUES (:nom, 0, :uid)
            ");
            $stmt->execute([
                ':nom' => $nom,
                ':uid' => $userId
            ]);

            $message = "Client <strong>" . htmlspecialchars($nom) . "</strong> ajouté avec succès.";
            $messageType = 'success';
        }
    }

    // ------------------------------------------------------------
    // 2) AJOUTER UN MONTANT A UN CLIENT EXISTANT
    // ------------------------------------------------------------
    elseif ($_POST['action'] === 'ajouter_montant') {
        $numCompte = intval($_POST['num_compte'] ?? 0);
        $montant   = floatval($_POST['montant'] ?? 0);

        if ($numCompte <= 0) {
            $message = "Veuillez choisir un client.";
            $messageType = 'warning';
        } elseif ($montant <= 0) {
            $message = "Veuillez saisir un montant valide.";
            $messageType = 'warning';
        } else {
            $stmt = $pdo->prepare("
                UPDATE compte
                SET solde = solde + :montant
                WHERE num_compte = :num AND user_id = :uid
            ");
            $stmt->execute([
                ':montant' => $montant,
                ':num'     => $numCompte,
                ':uid'     => $userId
            ]);

            if ($stmt->rowCount() > 0) {
                $message = "Montant ajouté avec succès.";
                $messageType = 'info';
            } else {
                $message = "Opération non autorisée.";
                $messageType = 'danger';
            }
        }
    }

    // ------------------------------------------------------------
    // 3) MODIFIER NOM + MONTANT
    // ------------------------------------------------------------
    elseif ($_POST['action'] === 'modifier') {
        $num   = intval($_POST['num_compte'] ?? 0);
        $nom   = trim($_POST['nom_client'] ?? '');
        $solde = floatval($_POST['solde'] ?? 0);

        if ($nom === '') {
            $message = "Le nom du client est obligatoire.";
            $messageType = 'warning';
        } elseif ($solde < 0) {
            $message = "Le montant est invalide.";
            $messageType = 'warning';
        } else {
            $stmt = $pdo->prepare("
                UPDATE compte
                SET nom_client = :nom, solde = :solde
                WHERE num_compte = :num AND user_id = :uid
            ");
            $stmt->execute([
                ':nom'   => $nom,
                ':solde' => $solde,
                ':num'   => $num,
                ':uid'   => $userId
            ]);

            if ($stmt->rowCount() > 0) {
                $message = "Compte N°<strong>$num</strong> modifié avec succès.";
                $messageType = 'info';
            } else {
                $message = "Aucune modification effectuée.";
                $messageType = 'warning';
            }
        }
    }

    // ------------------------------------------------------------
    // 4) SUPPRIMER
    // ------------------------------------------------------------
    elseif ($_POST['action'] === 'supprimer') {
        $num  = intval($_POST['num_compte'] ?? 0);

        $stmt = $pdo->prepare("
            DELETE FROM compte
            WHERE num_compte = :num AND user_id = :uid
        ");
        $stmt->execute([
            ':num' => $num,
            ':uid' => $userId
        ]);

        if ($stmt->rowCount() > 0) {
            $message = "Compte supprimé avec succès.";
            $messageType = 'danger';
        } else {
            $message = "Opération non autorisée.";
            $messageType = 'danger';
        }
    }
}

// ============================================================
// LECTURE DES COMPTES
// ============================================================
$stmt = $pdo->prepare("
    SELECT * 
    FROM compte
    WHERE user_id = :uid
    ORDER BY num_compte
");
$stmt->execute([':uid' => $userId]);
$comptes = $stmt->fetchAll();

// Solde total
$stmtTotal = $pdo->prepare("
    SELECT COALESCE(SUM(solde), 0) AS total
    FROM compte
    WHERE user_id = :uid
");
$stmtTotal->execute([':uid' => $userId]);
$soldeTotal = $stmtTotal->fetchColumn();

// Pré-remplissage modification
$editData = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("
        SELECT *
        FROM compte
        WHERE num_compte = :num AND user_id = :uid
    ");
    $stmt->execute([
        ':num' => intval($_GET['edit']),
        ':uid' => $userId
    ]);
    $editData = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes Comptes</title>
    <style>
        :root {
            --primary:   #1a3c5e;
            --secondary: #2980b9;
            --accent:    #27ae60;
            --danger:    #e74c3c;
            --warning:   #f39c12;
            --light:     #f0f4fb;
            --border:    #dce3ed;
            --text:      #2c3e50;
            --muted:     #7f8c8d;
            --shadow:    0 4px 20px rgba(26,60,94,0.10);
        }

        * { box-sizing:border-box; margin:0; padding:0; }

        body {
            font-family:'Segoe UI', Arial, sans-serif;
            background:var(--light);
            color:var(--text);
            min-height:100vh;
        }

        nav {
            background: linear-gradient(135deg, #1a5276 0%, var(--secondary) 100%);
            padding: 0 32px;
            display: flex;
            align-items:center;
            justify-content:space-between;
            height: 64px;
            box-shadow: 0 3px 14px rgba(26,60,94,.25);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .nav-brand {
            color:#fff;
            font-size:1.15rem;
            font-weight:700;
        }

        .nav-right {
            display:flex;
            align-items:center;
            gap:16px;
        }

        .nav-user {
            color:rgba(255,255,255,.9);
            font-size:.9rem;
            background:rgba(255,255,255,.15);
            padding:7px 16px;
            border-radius:20px;
        }

        .badge-user-nav {
            background:#27ae60;
            color:#fff;
            font-size:.72rem;
            font-weight:700;
            padding:2px 8px;
            border-radius:10px;
            margin-left:8px;
        }

        .btn-logout {
            background:rgba(231,76,60,.85);
            color:#fff;
            border:none;
            padding:8px 16px;
            border-radius:8px;
            font-size:.88rem;
            font-weight:600;
            cursor:pointer;
            text-decoration:none;
        }

        .btn-logout:hover { background:#c0392b; }

        .container {
            max-width:1200px;
            margin:32px auto;
            padding:0 24px;
        }

        .welcome-banner {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border-radius: 16px;
            padding: 28px 32px;
            color: #fff;
            margin-bottom: 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 20px;
            box-shadow: var(--shadow);
        }

        .welcome-banner h2 {
            font-size:1.4rem;
            font-weight:700;
            margin-bottom:4px;
        }

        .welcome-banner p {
            opacity:.85;
            font-size:.92rem;
        }

        .solde-total-block {
            background:rgba(255,255,255,.15);
            border-radius:12px;
            padding:16px 28px;
            text-align:center;
        }

        .solde-total-block .lbl {
            font-size:.78rem;
            opacity:.8;
            text-transform:uppercase;
            letter-spacing:.5px;
        }

        .solde-total-block .val {
            font-size:1.9rem;
            font-weight:800;
            margin-top:2px;
        }

        .grid-2 {
            display:grid;
            grid-template-columns:380px 1fr;
            gap:26px;
            align-items:start;
        }

        .left-column {
            display:flex;
            flex-direction:column;
            gap:20px;
        }

        .card {
            background:#fff;
            border-radius:14px;
            box-shadow:var(--shadow);
            border:1px solid var(--border);
            overflow:hidden;
        }

        .card-header {
            padding:17px 24px;
            background:linear-gradient(90deg,var(--primary) 0%, #234e72 100%);
            color:#fff;
            font-size:1rem;
            font-weight:600;
        }

        .card-body { padding:24px; }

        .alert {
            padding:13px 18px;
            border-radius:9px;
            margin-bottom:22px;
            font-weight:500;
        }

        .alert-success { background:#d4edda; border-left:4px solid var(--accent); color:#155724; }
        .alert-info    { background:#d0e8f7; border-left:4px solid var(--secondary); color:#0c5460; }
        .alert-warning { background:#fff3cd; border-left:4px solid var(--warning); color:#856404; }
        .alert-danger  { background:#f8d7da; border-left:4px solid var(--danger); color:#721c24; }

        .form-group { margin-bottom:17px; }

        label {
            display:block;
            font-size:.8rem;
            font-weight:700;
            color:var(--muted);
            text-transform:uppercase;
            letter-spacing:.5px;
            margin-bottom:6px;
        }

        input[type="text"],
        input[type="number"],
        select {
            width:100%;
            padding:10px 14px;
            border:1.5px solid var(--border);
            border-radius:8px;
            font-size:.96rem;
            color:var(--text);
            background:#fafcff;
            transition:border-color .2s, box-shadow .2s;
        }

        input:focus, select:focus {
            outline:none;
            border-color:var(--secondary);
            box-shadow:0 0 0 3px rgba(41,128,185,.12);
        }

        .btn {
            display:inline-flex;
            align-items:center;
            gap:7px;
            padding:10px 20px;
            border:none;
            border-radius:8px;
            font-size:.93rem;
            font-weight:600;
            cursor:pointer;
            transition:filter .2s, transform .1s;
            text-decoration:none;
        }

        .btn:hover  { filter:brightness(1.08); transform:translateY(-1px); }
        .btn:active { transform:translateY(0); }

        .btn-primary { background:var(--secondary); color:#fff; }
        .btn-success { background:var(--accent); color:#fff; }
        .btn-danger  { background:var(--danger); color:#fff; }
        .btn-warning { background:var(--warning); color:#fff; }
        .btn-sm      { padding:6px 12px; font-size:.82rem; }

        .btn-group {
            display:flex;
            gap:8px;
            flex-wrap:wrap;
            margin-top:20px;
        }

        .table-wrap { overflow-x:auto; }

        table {
            width:100%;
            border-collapse:collapse;
            font-size:.92rem;
        }

        thead th {
            background:var(--primary);
            color:#fff;
            padding:12px 16px;
            text-align:left;
            font-weight:600;
            white-space:nowrap;
        }

        thead th:first-child { border-radius:8px 0 0 0; }
        thead th:last-child  { border-radius:0 8px 0 0; }

        tbody tr {
            border-bottom:1px solid var(--border);
            transition:background .15s;
        }

        tbody tr:hover { background:#edf3fb; }

        tbody td {
            padding:11px 16px;
            vertical-align:middle;
        }

        tbody tr:last-child { border-bottom:none; }

        .solde-pos  { color:var(--accent); font-weight:700; }
        .solde-neg  { color:var(--danger); font-weight:700; }
        .solde-null { color:var(--muted); font-size:.85rem; }

        tfoot td {
            background:#f0f4fa;
            font-weight:700;
            padding:12px 16px;
        }

        tfoot .total-row td { border-top:2px solid var(--primary); }

        .empty-state {
            text-align:center;
            padding:36px;
            color:var(--muted);
        }

        @media(max-width:900px) {
            .grid-2 {
                grid-template-columns:1fr;
            }

            .welcome-banner {
                flex-direction:column;
                align-items:flex-start;
            }
        }
    </style>
</head>
<body>

<nav>
    <div class="nav-brand">BanqueApp</div>
    <div class="nav-right">
        <div class="nav-user">
            👤 <?= htmlspecialchars($_SESSION['nom_complet']) ?>
            <span class="badge-user-nav">CAISSIER</span>
        </div>
        <a href="logout.php" class="btn-logout">Déconnexion</a>
    </div>
</nav>

<div class="container">

    <div class="welcome-banner">
        <div>
            <h2>Bienvenue, <?= htmlspecialchars($_SESSION['nom_complet']) ?> !</h2>
            <p>Espace Caissier · <?= count($comptes) ?> client<?= count($comptes) > 1 ? 's' : '' ?> enregistré<?= count($comptes) > 1 ? 's' : '' ?></p>
        </div>
        <div class="solde-total-block">
            <div class="lbl">Solde Total Clients</div>
            <div class="val"><?= number_format($soldeTotal, 2, ',', ' ') ?> Ar</div>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $messageType ?>"><?= $message ?></div>
    <?php endif; ?>

    <div class="grid-2">

        <div class="left-column">

            <!-- AJOUT CLIENT -->
            <div class="card">
                <div class="card-header">Ajouter un client</div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="ajouter_client">

                        <div class="form-group">
                            <label>Nom du client</label>
                            <input
                                type="text"
                                name="nom_client"
                                required
                                placeholder="Ex : Rakoto"
                            >
                        </div>

                        <div class="btn-group">
                            <button type="submit" class="btn btn-success">Ajouter</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- AJOUT MONTANT -->
            <div class="card">
                <div class="card-header">Ajouter un montant</div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="ajouter_montant">

                        <div class="form-group">
                            <label>Client</label>
                            <select name="num_compte" required>
                                <option value="">-- Choisir un client --</option>
                                <?php foreach ($comptes as $c): ?>
                                    <option value="<?= $c['num_compte'] ?>">
                                        <?= htmlspecialchars($c['nom_client']) ?> (Compte #<?= $c['num_compte'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Montant</label>
                            <input
                                type="number"
                                name="montant"
                                required
                                min="0"
                                step="1"
                                placeholder="Ex : 5000"
                            >
                        </div>

                        <div class="btn-group">
                            <button type="submit" class="btn btn-primary">Ajouter le montant</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- MODIFIER -->
            <?php if ($editData): ?>
            <div class="card">
                <div class="card-header">Modifier le compte</div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="modifier">
                        <input type="hidden" name="num_compte" value="<?= $editData['num_compte'] ?>">

                        <div class="form-group">
                            <label>N° Compte</label>
                            <input type="text" value="#<?= $editData['num_compte'] ?>" disabled>
                        </div>

                        <div class="form-group">
                            <label>Nom du client</label>
                            <input
                                type="text"
                                name="nom_client"
                                required
                                value="<?= htmlspecialchars($editData['nom_client']) ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label>Montant</label>
                            <input
                                type="number"
                                name="solde"
                                required
                                min="0"
                                step="1"
                                placeholder="Ex : 5000"
                                value="<?= htmlspecialchars($editData['solde']) ?>"
                            >
                        </div>

                        <div class="btn-group">
                            <button type="submit" class="btn btn-warning">Enregistrer</button>
                            <a href="index.php" class="btn btn-primary">Annuler</a>
                        </div>
                    </form>
                </div>
            </div>
            <?php endif; ?>

        </div>

        <!-- TABLEAU -->
        <div class="card">
            <div class="card-header">Comptes des Clients</div>
            <div class="card-body" style="padding:0">
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>N° Compte</th>
                                <th>Nom du Client</th>
                                <th>Solde (Ar)</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($comptes)): ?>
                                <tr>
                                    <td colspan="4">
                                        <div class="empty-state">
                                            <p>Aucun client enregistré.<br>Ajoutez-en un avec le formulaire.</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($comptes as $c): ?>
                                    <tr>
                                        <td><strong>#<?= $c['num_compte'] ?></strong></td>
                                        <td><?= htmlspecialchars($c['nom_client']) ?></td>
                                        <td class="<?= $c['solde'] > 0 ? 'solde-pos' : ($c['solde'] < 0 ? 'solde-neg' : 'solde-null') ?>">
                                            <?= number_format($c['solde'], 2, ',', ' ') ?> Ar
                                        </td>
                                        <td>
                                            <a href="?edit=<?= $c['num_compte'] ?>" class="btn btn-warning btn-sm">Modifier</a>

                                            <form method="POST" style="display:inline" onsubmit="return confirm('Supprimer ce compte ?')">
                                                <input type="hidden" name="action" value="supprimer">
                                                <input type="hidden" name="num_compte" value="<?= $c['num_compte'] ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Supprimer</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>

                        <?php if (!empty($comptes)): ?>
                        <tfoot>
                            <tr class="total-row">
                                <td colspan="2" style="text-align:right">Solde Total des clients :</td>
                                <td colspan="2" class="solde-pos">
                                    <?= number_format($soldeTotal, 2, ',', ' ') ?> Ar
                                </td>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>

<footer style="text-align:center;padding:24px;color:var(--muted);font-size:.82rem;margin-top:24px">
    BanqueApp — Espace Caissier · <?= htmlspecialchars($_SESSION['nom_complet']) ?>
</footer>

</body>
</html>