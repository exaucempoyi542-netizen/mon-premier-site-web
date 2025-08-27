<?php
session_start();
// Inclusion du fichier de connexion à la base de données
require_once 'bd.php';

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
// Utilisation d'un opérateur de fusion null pour gérer les cas où les paramètres ne sont pas définis
$recipient_id = $_GET['recipient_id'] ?? null;
$event_id = $_GET['event_id'] ?? null;

// Vérifier si un destinataire est spécifié
if (!$recipient_id) {
    // Redirection vers une page appropriée si le destinataire n'est pas fourni
    header("Location: index.php"); 
    exit();
}

// Initialisation des variables pour les messages et erreurs
$message = '';
$error = '';

// Traitement de l'envoi du message si le formulaire est soumis
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Récupérer et nettoyer le message de l'utilisateur
    $message_text = trim($_POST['message_text']);
    
    if (empty($message_text)) {
        $error = "Le message ne peut pas être vide.";
    } else {
        // Préparer la requête d'insertion
        $stmt = $pdo->prepare("INSERT INTO messages (event_id, sender_id, receiver_id, message, sent_at, is_read) VALUES (?, ?, ?, ?, NOW(), 0)");
        
        // Exécuter la requête
        if ($stmt->execute([$event_id, $user_id, $recipient_id, $message_text])) {
            $message = "Votre message a été envoyé avec succès !";
            // Redirection pour éviter la resoumission du formulaire
            header("Location: message.php?recipient_id=" . $recipient_id . "&event_id=" . $event_id . "&success=1");
            exit();
        } else {
            $error = "Une erreur s'est produite lors de l'envoi du message.";
        }
    }
}

// Vérifier si un message de succès a été passé dans l'URL (après la redirection)
if (isset($_GET['success']) && $_GET['success'] == 1) {
    $message = "Votre message a été envoyé avec succès !";
}

// Récupérer les informations du destinataire pour l'affichage
$stmt = $pdo->prepare("SELECT username FROM users WHERE id = ?");
$stmt->execute([$recipient_id]);
$recipient = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$recipient) {
    header("Location: index.php");
    exit();
}

// Récupérer les informations de l'événement si event_id est fourni
$event = null;
if ($event_id) {
    $stmt = $pdo->prepare("SELECT title FROM events WHERE id = ?");
    $stmt->execute([$event_id]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Envoyer un message - Événements Locaux</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Styles inchangés */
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
            padding: 0;
        }
        
        .container {
            max-width: 800px;
            margin: 40px auto;
            padding: 20px;
        }
        
        .message-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: var(--card-shadow);
        }
        
        .message-header {
            text-align: center;
            margin-bottom: 25px;
        }
        
        .message-header h1 {
            color: var(--secondary);
            margin-bottom: 10px;
        }
        
        .recipient-info {
            color: var(--gray);
            font-size: 1.1rem;
        }
        
        .event-info {
            background-color: var(--light);
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
        }
        
        .form-textarea {
            width: 100%;
            min-height: 200px;
            padding: 15px;
            border: 1px solid var(--light-gray);
            border-radius: 10px;
            font-size: 1rem;
            resize: vertical;
            transition: var(--transition);
        }
        
        .form-textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.2);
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
        
        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .alert-success {
            background-color: #e8f5e9;
            color: #2e7d32;
            border: 1px solid #c8e6c9;
        }
        
        .alert-error {
            background-color: #ffebee;
            color: #c62828;
            border: 1px solid #ffcdd2;
        }
        
        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
        }
        
        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="message-card">
            <div class="message-header">
                <h1>Envoyer un message</h1>
                <p class="recipient-info">À: <?= htmlspecialchars($recipient['username']) ?></p>
                
                <?php if ($event): ?>
                <div class="event-info">
                    <strong>À propos de l'événement:</strong> <?= htmlspecialchars($event['title']) ?>
                </div>
                <?php endif; ?>
            </div>
            
            <?php if (!empty($message)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?= $message ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?= $error ?>
                </div>
            <?php endif; ?>
            
            <form action="message.php?recipient_id=<?= $recipient_id ?>&event_id=<?= $event_id ?>" method="post">
                <div class="form-group">
                    <label for="message_text" class="form-label">Votre message</label>
                    <textarea id="message_text" name="message_text" class="form-textarea" placeholder="Écrivez votre message ici..." required></textarea>
                </div>
                
                <button type="submit" class="btn"><i class="fas fa-paper-plane"></i> Envoyer le message</button>
            </form>
            
            <a href="javascript:history.back()" class="back-link"><i class="fas fa-arrow-left"></i> Retour</a>
        </div>
    </div>
</body>
</html>
