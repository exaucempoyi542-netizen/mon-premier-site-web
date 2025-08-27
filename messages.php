<?php
session_start();
require_once 'bd.php';

// Vérifier si l'utilisateur est connecté, sinon rediriger vers la page de connexion
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Définir la fonction pour obtenir l'URL de l'image de profil
if (!function_exists('getProfileImageUrl')) {
    function getProfileImageUrl($profile_image) {
        // Vérifier si une image de profil existe et si le fichier est accessible
        if ($profile_image && file_exists('uploads/profiles/' . $profile_image)) {
            return 'uploads/profiles/' . $profile_image;
        }
        // Image par défaut si aucune image n'est trouvée
        return 'https://via.placeholder.com/150/cccccc/ffffff?text=U'; 
    }
}

// Récupérer les messages reçus par l'utilisateur connecté
try {
    $stmt = $pdo->prepare("
        SELECT m.id, m.event_id, m.sender_id, m.receiver_id, m.message, m.sent_at, m.is_read, 
               u.username as sender_name, u.profile_image, e.title as event_title 
        FROM messages m 
        JOIN users u ON m.sender_id = u.id 
        LEFT JOIN events e ON m.event_id = e.id 
        WHERE m.receiver_id = ? 
        ORDER BY m.sent_at DESC
    ");
    $stmt->execute([$user_id]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Gérer les erreurs de base de données en mode production
    error_log("Erreur lors de la récupération des messages: " . $e->getMessage());
    $messages = [];
}

// Marquer les messages non lus comme lus pour l'utilisateur
try {
    $pdo->prepare("UPDATE messages SET is_read = TRUE WHERE receiver_id = ? AND is_read = FALSE")
        ->execute([$user_id]);
} catch (PDOException $e) {
    error_log("Erreur lors de la mise à jour des messages: " . $e->getMessage());
}

// Fonction pour compter les messages non lus (si non déjà définie dans bd.php)
if (!function_exists('getUnreadMessagesCount')) {
    function getUnreadMessagesCount($user_id) {
        global $pdo;
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = FALSE");
            $stmt->execute([$user_id]);
            return $stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("Erreur dans getUnreadMessagesCount: " . $e->getMessage());
            return 0;
        }
    }
}

// Mettre à jour le compteur de messages non lus en session
$unread_count = getUnreadMessagesCount($user_id);
$_SESSION['unread_count'] = $unread_count;
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes messages - Événements Locaux</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Variables CSS */
        :root {
            --primary: #4361ee;
            --primary-dark: #3a0ca3;
            --primary-light: #4895ef;
            --accent: #f72585;
            --success: #4cc9f0;
            --warning: #f9a826;
            --error: #e63946;
            
            --text-primary: #1a1a1a;
            --text-secondary: #666666;
            --text-muted: #999999;
            
            --bg-light: #f8fafc;
            --bg-white: #ffffff;
            --border-light: #e2e8f0;
            --border-medium: #cbd5e0;
            
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            
            --radius-sm: 0.375rem;
            --radius-md: 0.5rem;
            --radius-lg: 0.75rem;
            --radius-xl: 1rem;
            
            --transition: all 0.2s ease-in-out;
        }
        
        /* Styles de base */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            color: var(--text-primary);
            line-height: 1.6;
            min-height: 100vh;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }
        
        /* Header et Navigation */
        .header {
            background: var(--bg-white);
            border-bottom: 1px solid var(--border-light);
            padding: 1rem 0;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: var(--shadow-sm);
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
            gap: 12px;
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
            text-decoration: none;
        }
        
        .logo i {
            color: var(--accent);
        }
        
        .nav {
            display: flex;
            gap: 16px;
            align-items: center;
        }
        
        .nav-link {
            color: var(--text-secondary);
            text-decoration: none;
            font-weight: 500;
            padding: 8px 16px;
            border-radius: var(--radius-md);
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
            position: relative;
        }
        
        .nav-link:hover, .nav-link.active {
            color: var(--primary);
            background: var(--bg-light);
        }
        
        .nav-badge {
            position: absolute;
            top: -6px;
            right: -6px;
            background: var(--accent);
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        /* Contenu principal */
        .main-content {
            padding: 2rem 0;
        }
        
        .page-header {
            text-align: center;
            margin-bottom: 3rem;
        }
        
        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .page-subtitle {
            font-size: 1.1rem;
            color: var(--text-secondary);
            font-weight: 400;
        }
        
        /* Grille des messages */
        .messages-grid {
            display: grid;
            gap: 1.5rem;
            max-width: 800px;
            margin: 0 auto;
        }
        
        .message-card {
            background: var(--bg-white);
            border-radius: var(--radius-lg);
            padding: 1.5rem;
            box-shadow: var(--shadow-md);
            transition: var(--transition);
            border: 1px solid var(--border-light);
            position: relative;
            overflow: hidden;
            animation: fadeIn 0.3s ease-out;
        }
        
        .message-card.unread {
            border-left: 4px solid var(--accent);
            background: linear-gradient(to right, #fdf2ff, var(--bg-white));
            animation: pulse 2s ease-in-out infinite;
        }
        
        .message-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }
        
        .message-header {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .sender-avatar {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--border-light);
            flex-shrink: 0;
        }
        
        .message-info {
            flex: 1;
        }
        
        .sender-name {
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 0.25rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .message-time {
            color: var(--text-muted);
            font-size: 0.875rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .message-status {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.25rem 0.75rem;
            border-radius: var(--radius-md);
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .status-unread {
            background: var(--accent);
            color: white;
        }
        
        .status-read {
            background: var(--border-light);
            color: var(--text-muted);
        }
        
        .event-context {
            background: var(--bg-light);
            padding: 0.75rem 1rem;
            border-radius: var(--radius-md);
            margin: 1rem 0;
            border-left: 3px solid var(--primary);
        }
        
        .event-title {
            font-weight: 600;
            color: var(--primary);
            margin-bottom: 0.25rem;
        }
        
        .event-label {
            font-size: 0.875rem;
            color: var(--text-muted);
        }
        
        .message-content {
            color: var(--text-secondary);
            line-height: 1.6;
            margin: 1rem 0;
            padding: 1rem;
            background: var(--bg-light);
            border-radius: var(--radius-md);
            border-left: 3px solid var(--primary-light);
        }
        
        .message-actions {
            display: flex;
            gap: 0.75rem;
            margin-top: 1.5rem;
            padding-top: 1rem;
            border-top: 1px solid var(--border-light);
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border-radius: var(--radius-md);
            text-decoration: none;
            font-weight: 500;
            transition: var(--transition);
            border: none;
            cursor: pointer;
            font-size: 0.875rem;
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-1px);
            box-shadow: var(--shadow-md);
        }
        
        .btn-secondary {
            background: var(--bg-light);
            color: var(--text-secondary);
            border: 1px solid var(--border-medium);
        }
        
        .btn-secondary:hover {
            background: var(--border-light);
            transform: translateY(-1px);
        }
        
        /* État vide */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            background: var(--bg-white);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-md);
            margin: 2rem auto;
            max-width: 600px;
        }
        
        .empty-icon {
            font-size: 4rem;
            color: var(--border-medium);
            margin-bottom: 1.5rem;
            opacity: 0.5;
        }
        
        .empty-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 1rem;
        }
        
        .empty-description {
            color: var(--text-muted);
            margin-bottom: 2rem;
            line-height: 1.6;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .container {
                padding: 0 16px;
            }
            
            .header-content {
                padding: 0 16px;
                flex-direction: column;
                gap: 1rem;
            }
            
            .nav {
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .page-title {
                font-size: 2rem;
            }
            
            .message-header {
                flex-direction: column;
                text-align: center;
            }
            
            .message-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
        }
        
        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.02); }
            100% { transform: scale(1); }
        }
    </style>
</head>
<body>
    <!-- Header Navigation -->
    <header class="header">
        <div class="header-content">
            <a href="index.php" class="logo">
                <i class="fas fa-calendar-alt"></i>
                <span>Événements Locaux</span>
            </a>
            
            <nav class="nav">
                <a href="index.php" class="nav-link">
                    <i class="fas fa-home"></i> Accueil
                </a>
                <a href="create.php" class="nav-link">
                    <i class="fas fa-plus"></i> Créer
                </a>
                <a href="profile.php" class="nav-link">
                    <i class="fas fa-user"></i> Profil
                </a>
                <a href="messages.php" class="nav-link active">
                    <i class="fas fa-envelope"></i> Messages
                    <?php if ($unread_count > 0): ?>
                        <span class="nav-badge"><?= $unread_count ?></span>
                    <?php endif; ?>
                </a>
                <a href="logout.php" class="nav-link">
                    <i class="fas fa-sign-out-alt"></i> Déconnexion
                </a>
            </nav>
        </div>
    </header>

    <!-- Main Content -->
    <main class="main-content">
        <div class="container">
            <div class="page-header">
                <h1 class="page-title">
                    <i class="fas fa-envelope"></i> Mes Messages
                </h1>
                <p class="page-subtitle">Messages reçus concernant vos événements</p>
            </div>

            <?php if (!empty($messages)): ?>
                <div class="messages-grid">
                    <?php foreach ($messages as $message): ?>
                        <div class="message-card <?= $message['is_read'] ? '' : 'unread' ?>">
                            <div class="message-header">
                                <img src="<?= getProfileImageUrl($message['profile_image']) ?>" 
                                     alt="<?= htmlspecialchars($message['sender_name']) ?>" 
                                     class="sender-avatar">
                                <div class="message-info">
                                    <div class="sender-name">
                                        <?= htmlspecialchars($message['sender_name']) ?>
                                        <span class="message-status <?= $message['is_read'] ? 'status-read' : 'status-unread' ?>">
                                            <i class="fas fa-<?= $message['is_read'] ? 'check' : 'envelope' ?>"></i>
                                            <?= $message['is_read'] ? 'Lu' : 'Nouveau' ?>
                                        </span>
                                    </div>
                                    <div class="message-time">
                                        <i class="far fa-clock"></i>
                                        <?= date('d/m/Y à H:i', strtotime($message['sent_at'])) ?>
                                    </div>
                                </div>
                            </div>

                            <?php if (!empty($message['event_title'])): ?>
                                <div class="event-context">
                                    <div class="event-label">À propos de l'événement :</div>
                                    <div class="event-title"><?= htmlspecialchars($message['event_title']) ?></div>
                                </div>
                            <?php endif; ?>

                            <div class="message-content">
                                <?= nl2br(htmlspecialchars($message['message'] ?? 'Message non disponible')) ?>
                            </div>

                            <div class="message-actions">
                                <a href="message.php?recipient_id=<?= $message['sender_id'] ?>&event_id=<?= $message['event_id'] ?? '' ?>" 
                                   class="btn btn-primary">
                                    <i class="fas fa-reply"></i> Répondre
                                </a>
                                <?php if (!empty($message['event_id'])): ?>
                                    <a href="event.php?id=<?= $message['event_id'] ?>" 
                                       class="btn btn-secondary">
                                        <i class="fas fa-eye"></i> Voir l'événement
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-icon">
                        <i class="fas fa-envelope-open"></i>
                    </div>
                    <h2 class="empty-title">Aucun message pour le moment</h2>
                    <p class="empty-description">
                        Vous n'avez reçu aucun message. Les participants à vos événements 
                        pourront vous contacter via le système de messagerie.
                    </p>
                    <a href="index.php" class="btn btn-primary">
                        <i class="fas fa-search"></i> Découvrir des événements
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
