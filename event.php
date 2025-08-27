<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'bd.php';

// Vérifier si l'ID de l'événement est passé en paramètre
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: index.php");
    exit();
}

$event_id = $_GET['id'];
$user_id = $_SESSION['user_id'];

// Récupérer les détails de l'événement
$stmt = $pdo->prepare("
    SELECT events.*, users.username as organizer_name, users.profile_image as organizer_image 
    FROM events 
    JOIN users ON events.user_id = users.id 
    WHERE events.id = ?
");
$stmt->execute([$event_id]);
$event = $stmt->fetch(PDO::FETCH_ASSOC);

// Vérifier si l'événement existe
if (!$event) {
    header("Location: index.php");
    exit();
}

// Vérifier si l'utilisateur participe à cet événement
$stmtParticipation = $pdo->prepare("SELECT * FROM participants WHERE event_id = ? AND user_id = ?");
$stmtParticipation->execute([$event_id, $user_id]);
$isParticipating = $stmtParticipation->fetch();

// Récupérer le nombre de participants
$stmtCount = $pdo->prepare("SELECT COUNT(*) as participant_count FROM participants WHERE event_id = ?");
$stmtCount->execute([$event_id]);
$participantCount = $stmtCount->fetch(PDO::FETCH_ASSOC)['participant_count'];

// Gérer la participation/départ
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['participate'])) {
        // Rejoindre l'événement
        $stmtInsert = $pdo->prepare("INSERT INTO participants (event_id, user_id) VALUES (?, ?)");
        if ($stmtInsert->execute([$event_id, $user_id])) {
            header("Location: event.php?id=" . $event_id);
            exit();
        }
    } elseif (isset($_POST['leave'])) {
        // Quitter l'événement
        $stmtDelete = $pdo->prepare("DELETE FROM participants WHERE event_id = ? AND user_id = ?");
        if ($stmtDelete->execute([$event_id, $user_id])) {
            header("Location: event.php?id=" . $event_id);
            exit();
        }
    }
}

// Fonction pour obtenir l'URL correcte de l'image de profil
function getProfileImageUrl($imageName) {
    if (empty($imageName)) {
        return './uploads/profiles/default.png';
    }
    
    // Vérifier si l'image existe
    $imagePath = './uploads/profiles/' . $imageName;
    if (file_exists($imagePath)) {
        return $imagePath . '?t=' . time(); // Ajouter un timestamp pour éviter le cache
    }
    
    return './uploads/profiles/default.png';
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($event['title']) ?> - Événements Locaux</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #3a0ca3;
            --accent: #f72585;
            --success: #4cc9f0;
            --light: #f8f9fa;
            --dark: #212529;
            --gray: #6c757d;
            --light-gray: #e9ecef;
            --card-shadow: 0 10px 20px rgba(0,0,0,0.08);
            --hover-shadow: 0 15px 30px rgba(0,0,0,0.15);
            --transition: all 0.3s ease;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            color: var(--dark);
            line-height: 1.6;
            min-height: 100vh;
        }
        
        .container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 20px;
        }
        
        /* Header Styles */
        header {
            background: linear-gradient(to right, var(--primary), var(--secondary));
            color: white;
            padding: 15px 0;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        
        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.5rem;
            font-weight: 700;
        }
        
        .logo i {
            color: var(--accent);
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .profile-pic {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid rgba(255,255,255,0.3);
            transition: var(--transition);
        }
        
        nav {
            display: flex;
            gap: 20px;
        }
        
        nav a {
            color: white;
            text-decoration: none;
            font-weight: 500;
            padding: 8px 15px;
            border-radius: 20px;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        nav a:hover {
            background: rgba(255,255,255,0.15);
            transform: translateY(-2px);
        }
        
        nav a.create-event {
            background: var(--accent);
        }
        
        /* Event Details */
        .event-details {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: var(--card-shadow);
            margin: 30px 0;
        }
        
        .event-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 20px;
        }
        
        .event-title {
            font-size: 2.2rem;
            color: var(--dark);
            margin-bottom: 10px;
        }
        
        .event-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .meta-item {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--gray);
        }
        
        .meta-item i {
            color: var(--primary);
        }
        
        .organizer-info {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .organizer-image {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            object-fit: cover;
        }
        
        .event-description {
            margin-bottom: 30px;
            line-height: 1.8;
        }
        
        .participants-section {
            margin-top: 30px;
        }
        
        .participants-count {
            font-size: 1.2rem;
            margin-bottom: 15px;
            color: var(--dark);
        }
        
        .action-buttons {
            margin-top: 25px;
            display: flex;
            gap: 15px;
        }
        
        .btn {
            background: linear-gradient(to right, var(--primary), var(--secondary));
            color: white;
            border: none;
            border-radius: 10px;
            padding: 12px 25px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 7px 14px rgba(67, 97, 238, 0.3);
        }
        
        .btn-success {
            background: var(--success);
        }
        
        .btn-accent {
            background: var(--accent);
        }
        
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
            margin-bottom: 20px;
        }
        
        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <header>
        <div class="header-content">
            <div class="logo">
                <i class="fas fa-calendar-alt"></i>
                <span>Événements Locaux</span>
            </div>
            
            <div class="user-info">
                <img src="<?= getProfileImageUrl($_SESSION['profile_image']) ?>" alt="Image de profil" class="profile-pic">
                <p>Bienvenue, <?= htmlspecialchars($_SESSION['username']); ?>!</p>
            </div>
            
            <nav>
                <a href="create.php" class="create-event"><i class="fas fa-plus"></i> Créer un événement</a>
                <a href="index.php"><i class="fas fa-home"></i> Accueil</a>
                <a href="profile.php"><i class="fas fa-user"></i> Mon profil</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
            </nav>
        </div>
    </header>

    <main class="container">
        <a href="javascript:history.back()" class="back-link">
            <i class="fas fa-arrow-left"></i> Retour
        </a>
        
        <div class="event-details">
            <div class="event-header">
                <div>
                    <h1 class="event-title"><?= htmlspecialchars($event['title']) ?></h1>
                    
                    <div class="event-meta">
                        <div class="meta-item">
                            <i class="far fa-calendar-alt"></i>
                            <span><?= date('d/m/Y à H:i', strtotime($event['event_date'])) ?></span>
                        </div>
                        
                        <div class="meta-item">
                            <i class="fas fa-map-marker-alt"></i>
                            <span><?= htmlspecialchars($event['location']) ?></span>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="organizer-info">
                <img src="<?= getProfileImageUrl($event['organizer_image']) ?>" alt="Organisateur" class="organizer-image">
                <div>
                    <p>Organisé par <strong><?= htmlspecialchars($event['organizer_name']) ?></strong></p>
                </div>
            </div>
            
            <div class="event-description">
                <?= nl2br(htmlspecialchars($event['description'])) ?>
            </div>
            
            <div class="participants-section">
                <h3 class="participants-count">
                    <i class="fas fa-users"></i> 
                    <?= $participantCount ?> participant<?= $participantCount > 1 ? 's' : '' ?>
                </h3>
            </div>
            
            <div class="action-buttons">
                <?php if ($isParticipating): ?>
                    <form method="POST">
                        <button type="submit" name="leave" class="btn btn-accent">
                            <i class="fas fa-times"></i> Quitter l'événement
                        </button>
                    </form>
                <?php else: ?>
                    <form method="POST">
                        <button type="submit" name="participate" class="btn btn-success">
                            <i class="fas fa-check"></i> Participer à cet événement
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script>
        // Fonctionnalités interactives supplémentaires pourraient être ajoutées ici
    </script>
</body>
</html>