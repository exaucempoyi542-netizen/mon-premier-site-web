<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'bd.php';

// Fonction pour obtenir l'URL correcte de l'image de profil
function getProfileImageUrl($imageName) {
    if (empty($imageName)) {
        return './uploads/profiles/default.png';
    }
    
    // Vérifier si l'image existe
    $imagePath = './uploads/profiles/' . $imageName;
    if (file_exists($imagePath)) {
        return $imagePath . '?t=' . time();
    }
    
    return './uploads/profiles/default.png';
}

// Fonction pour obtenir l'URL correcte de l'image d'événement
function getEventImageUrl($imageName) {
    if (empty($imageName)) {
        return 'https://images.unsplash.com/photo-1540575467063-178a50c2df87?ixlib=rb-4.0.3&ixid=MnwxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8&auto=format&fit=crop&w=1350&q=80';
    }
    
    // Vérifier si l'image existe
    $imagePath = './uploads/events/' . $imageName;
    if (file_exists($imagePath)) {
        return $imagePath . '?t=' . time();
    }
    
    return 'https://images.unsplash.com/photo-1540575467063-178a50c2df87?ixlib=rb-4.0.3&ixid=MnwxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8&auto=format&fit=crop&w=1350&q=80';
}

$user_id = $_SESSION['user_id'];

// Vérifier si l'ID de l'événement est passé en paramètre
if (!isset($_GET['id'])) {
    header("Location: profile.php");
    exit();
}

$event_id = $_GET['id'];

// Récupérer les informations de l'événement
$stmt = $pdo->prepare("SELECT * FROM events WHERE id = ? AND user_id = ?");
$stmt->execute([$event_id, $user_id]);
$event = $stmt->fetch(PDO::FETCH_ASSOC);

// Vérifier si l'événement existe et appartient à l'utilisateur
if (!$event) {
    header("Location: profile.php");
    exit();
}

// Récupérer toutes les catégories disponibles
$stmtCategories = $pdo->query("SELECT * FROM categories ORDER BY name");
$allCategories = $stmtCategories->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les catégories de l'événement
$stmtEventCategories = $pdo->prepare("SELECT category_id FROM event_categories WHERE event_id = ?");
$stmtEventCategories->execute([$event_id]);
$eventCategories = $stmtEventCategories->fetchAll(PDO::FETCH_COLUMN);

$message = '';
$error = '';

// Gérer la modification de l'événement
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update'])) {
        // Mise à jour de l'événement
        $title = $_POST['title'] ?? $event['title'];
        $description = $_POST['description'] ?? $event['description'];
        $location = $_POST['location'] ?? $event['location'];
        $event_date = $_POST['event_date'] ?? $event['event_date'];
        $categories = $_POST['categories'] ?? [];
        
        // Valider les données
        if (empty($title) || empty($event_date)) {
            $error = "Le titre et la date sont obligatoires.";
        } else {
            // Gérer l'upload de l'image
            $image = $event['image'];
            
            if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $fileTmpPath = $_FILES['image']['tmp_name'];
                $fileName = $_FILES['image']['name'];
                $fileSize = $_FILES['image']['size'];
                $fileType = $_FILES['image']['type'];
                $fileNameCmps = explode(".", $fileName);
                $fileExtension = strtolower(end($fileNameCmps));
                
                // Vérifications
                $allowedExtensions = array('jpg', 'jpeg', 'png', 'gif');
                if (in_array($fileExtension, $allowedExtensions)) {
                    if ($fileSize <= 5000000) {
                        $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
                        $uploadFileDir = './uploads/events/';
                        $dest_path = $uploadFileDir . $newFileName;
                        
                        // Créer le dossier s'il n'existe pas
                        if (!is_dir($uploadFileDir)) {
                            mkdir($uploadFileDir, 0777, true);
                        }
                        
                        if (move_uploaded_file($fileTmpPath, $dest_path)) {
                            // Supprimer l'ancienne image si elle existe
                            if ($image && file_exists($uploadFileDir . $image)) {
                                unlink($uploadFileDir . $image);
                            }
                            $image = $newFileName;
                        } else {
                            $error = "Erreur lors de l'upload de l'image.";
                        }
                    } else {
                        $error = "La taille de l'image ne doit pas dépasser 5MB.";
                    }
                } else {
                    $error = "Type de fichier non autorisé. Formats acceptés: JPG, JPEG, PNG, GIF.";
                }
            }
            
            if (empty($error)) {
                try {
                    // Commencer une transaction
                    $pdo->beginTransaction();
                    
                    // Mettre à jour l'événement
                    $stmtUpdate = $pdo->prepare("UPDATE events SET title = ?, description = ?, location = ?, event_date = ?, image = ? WHERE id = ?");
                    $stmtUpdate->execute([$title, $description, $location, $event_date, $image, $event_id]);
                    
                    // Mettre à jour les catégories
                    $stmtDeleteCategories = $pdo->prepare("DELETE FROM event_categories WHERE event_id = ?");
                    $stmtDeleteCategories->execute([$event_id]);
                    
                    // Puis ajouter les nouvelles
                    if (!empty($categories)) {
                        $stmtInsertCategory = $pdo->prepare("INSERT INTO event_categories (event_id, category_id) VALUES (?, ?)");
                        foreach ($categories as $categoryId) {
                            $stmtInsertCategory->execute([$event_id, $categoryId]);
                        }
                    }
                    
                    // Valider la transaction
                    $pdo->commit();
                    
                    $message = "Événement mis à jour avec succès!";
                    // Rafraîchir les données de l'événement
                    $stmt->execute([$event_id, $user_id]);
                    $event = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    // Rafraîchir les catégories de l'événement
                    $stmtEventCategories->execute([$event_id]);
                    $eventCategories = $stmtEventCategories->fetchAll(PDO::FETCH_COLUMN);
                    
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = "Erreur lors de la mise à jour de l'événement: " . $e->getMessage();
                }
            }
        }
    } 
    // Vérifier si c'est une demande de suppression
    elseif (isset($_POST['delete_event'])) {
        // Suppression de l'événement
        try {
            $pdo->beginTransaction();
            
            // Supprimer les participants
            $stmtDeleteParticipants = $pdo->prepare("DELETE FROM participants WHERE event_id = ?");
            $stmtDeleteParticipants->execute([$event_id]);
            
            // Supprimer les catégories
            $stmtDeleteCategories = $pdo->prepare("DELETE FROM event_categories WHERE event_id = ?");
            $stmtDeleteCategories->execute([$event_id]);
            
            // Supprimer l'image si elle existe
            if ($event['image']) {
                $imagePath = './uploads/events/' . $event['image'];
                if (file_exists($imagePath)) {
                    unlink($imagePath);
                }
            }
            
            // Supprimer l'événement
            $stmtDeleteEvent = $pdo->prepare("DELETE FROM events WHERE id = ?");
            $stmtDeleteEvent->execute([$event_id]);
            
            $pdo->commit();
            
            $_SESSION['success_message'] = "Événement supprimé avec succès!";
            header("Location: profile.php");
            exit();
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Erreur lors de la suppression de l'événement: " . $e->getMessage();
        }
    }
}

// Récupérer les informations de l'utilisateur pour l'en-tête
$stmtUser = $pdo->prepare("SELECT username, profile_image FROM users WHERE id = ?");
$stmtUser->execute([$user_id]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier l'événement - Événements Locaux</title>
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
            padding: 0;
        }
        
        .container {
            max-width: 900px;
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
            gap: 15px;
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
        
        /* Form Styles */
        .form-card {
            background: white;
            border-radius: 20px;
            padding: 35px;
            box-shadow: var(--card-shadow);
            transition: var(--transition);
        }
        
        .form-title {
            font-size: 2rem;
            margin-bottom: 25px;
            color: var(--secondary);
            display: flex;
            align-items: center;
            gap: 12px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--light-gray);
        }
        
        .form-group {
            margin-bottom: 25px;
        }
        
        .form-label {
            display: block;
            margin-bottom: 10px;
            font-weight: 600;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.1rem;
        }
        
        .form-label i {
            color: var(--primary);
            width: 20px;
        }
        
        .form-input, .form-textarea, .form-select {
            width: 100%;
            padding: 15px 20px;
            border: 2px solid var(--light-gray);
            border-radius: 12px;
            font-size: 1rem;
            transition: var(--transition);
            font-family: inherit;
        }
        
        .form-textarea {
            min-height: 140px;
            resize: vertical;
            line-height: 1.5;
        }
        
        .form-input:focus, .form-textarea:focus, .form-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(67, 97, 238, 0.1);
            transform: translateY(-2px);
        }
        
        .btn {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            border: none;
            border-radius: 12px;
            padding: 15px 30px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 4px 12px rgba(67, 97, 238, 0.25);
        }
        
        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(67, 97, 238, 0.35);
        }
        
        .btn-delete {
            background: linear-gradient(135deg, #dc3545, #c82333);
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.25);
        }
        
        .btn-delete:hover {
            background: linear-gradient(135deg, #c82333, #a71e2a);
            box-shadow: 0 8px 20px rgba(220, 53, 69, 0.35);
        }
        
        .btn-cancel {
            background: var(--gray);
            box-shadow: 0 4px 12px rgba(108, 117, 125, 0.25);
        }
        
        .btn-cancel:hover {
            background: #5a6268;
            box-shadow: 0 8px 20px rgba(108, 117, 125, 0.35);
        }
        
        .form-actions {
            display: flex;
            gap: 20px;
            margin-top: 35px;
            flex-wrap: wrap;
        }
        
        /* File Upload */
        .file-upload {
            position: relative;
            margin-bottom: 25px;
        }
        
        .file-upload-label {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            border: 3px dashed var(--light-gray);
            border-radius: 15px;
            padding: 40px 30px;
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
            background: #fafbff;
        }
        
        .file-upload-label:hover {
            border-color: var(--primary);
            background: #f0f4ff;
            transform: translateY(-2px);
        }
        
        .file-upload-icon {
            font-size: 2.5rem;
            color: var(--primary);
            margin-bottom: 15px;
        }
        
        .file-upload-text {
            color: var(--dark);
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 1.1rem;
        }
        
        .file-upload-hint {
            font-size: 0.9rem;
            color: var(--gray);
        }
        
        .file-upload-input {
            position: absolute;
            width: 0;
            height: 0;
            opacity: 0;
        }
        
        .image-previews {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-top: 20px;
        }
        
        .image-preview {
            text-align: center;
            padding: 15px;
            background: var(--light);
            border-radius: 12px;
        }
        
        .image-preview p {
            margin-bottom: 10px;
            font-weight: 600;
            color: var(--dark);
        }
        
        .image-preview img {
            max-width: 100%;
            max-height: 180px;
            border-radius: 10px;
            box-shadow: var(--card-shadow);
            transition: var(--transition);
        }
        
        .image-preview img:hover {
            transform: scale(1.02);
        }
        
        /* Categories */
        .categories-container {
            margin-top: 15px;
        }
        
        .categories-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            gap: 12px;
            margin-top: 10px;
        }
        
        .category-checkbox {
            display: none;
        }
        
        .category-label {
            display: block;
            padding: 12px 18px;
            background-color: var(--light);
            border: 2px solid var(--light-gray);
            border-radius: 30px;
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
            font-weight: 500;
        }
        
        .category-checkbox:checked + .category-label {
            background-color: var(--primary);
            color: white;
            border-color: var(--primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(67, 97, 238, 0.25);
        }
        
        .category-label:hover {
            border-color: var(--primary);
            transform: translateY(-2px);
        }
        
        /* Messages */
        .alert {
            padding: 18px 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 15px;
            animation: slideIn 0.5s ease-out;
        }
        
        .alert-success {
            background-color: #e8f5e9;
            color: #2e7d32;
            border: 2px solid #c8e6c9;
        }
        
        .alert-error {
            background-color: #ffebee;
            color: #c62828;
            border: 2px solid #ffcdd2;
        }
        
        .alert i {
            font-size: 1.3rem;
        }
        
        /* Modal Overlay */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            z-index: 2000;
            animation: fadeIn 0.3s ease-out;
        }
        
        /* Delete Confirmation */
        .delete-confirmation {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            border-radius: 18px;
            padding: 35px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
            z-index: 2001;
            width: 90%;
            max-width: 500px;
            animation: slideUp 0.4s ease-out;
        }
        
        .delete-confirmation h3 {
            color: #dc3545;
            margin-bottom: 20px;
            font-size: 1.6rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            text-align: center;
        }
        
        .delete-confirmation p {
            color: var(--gray);
            margin-bottom: 30px;
            font-size: 1.1rem;
            line-height: 1.6;
            text-align: center;
        }
        
        .delete-actions {
            display: flex;
            gap: 18px;
            justify-content: center;
            flex-wrap: wrap;
        }
        
        /* Danger zone section */
        .danger-zone {
            margin-top: 40px;
            padding: 25px;
            background: #fff5f5;
            border: 2px solid #ffebee;
            border-radius: 15px;
        }
        
        .danger-zone h3 {
            color: #dc3545;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .danger-zone p {
            color: #721c24;
            margin-bottom: 20px;
            line-height: 1.5;
        }
        
        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-20px); }
            to { opacity: 1; transform: translateX(0); }
        }
        
        @keyframes slideUp {
            from { opacity: 0; transform: translate(-50%, -40%); }
            to { opacity: 1; transform: translate(-50%, -50%); }
        }
        
        /* Responsive Design */
        @media (max-width: 968px) {
            .container {
                padding: 15px;
            }
            
            .form-card {
                padding: 25px;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
            
            .categories-grid {
                grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
            }
            
            .image-previews {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            
            .user-info {
                flex-direction: column;
            }
            
            nav {
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .form-title {
                font-size: 1.7rem;
            }
            
            .categories-grid {
                grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
            }
            
            .delete-actions {
                flex-direction: column;
            }
            
            .delete-confirmation {
                padding: 25px;
                width: 95%;
            }
        }
        
        @media (max-width: 480px) {
            .form-card {
                padding: 20px;
            }
            
            .form-title {
                font-size: 1.5rem;
            }
            
            .form-input, .form-textarea, .form-select {
                padding: 12px 16px;
            }
            
            .file-upload-label {
                padding: 30px 20px;
            }
            
            .categories-grid {
                grid-template-columns: 1fr 1fr;
            }
            
            .danger-zone {
                padding: 20px;
            }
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
                <img src="<?= getProfileImageUrl($user['profile_image']) ?>" alt="Image de profil" class="profile-pic">
                <p>Bienvenue, <?= htmlspecialchars($user['username']); ?>!</p>
            </div>
            
            <nav>
                <a href="create.php"><i class="fas fa-plus"></i> Créer</a>
                <a href="profile.php"><i class="fas fa-user"></i> Profil</a>
                <a href="index.php"><i class="fas fa-home"></i> Accueil</a>
            </nav>
        </div>
    </header>

    <main class="container">
        <div class="form-card">
            <h1 class="form-title"><i class="fas fa-edit"></i> Modifier l'événement</h1>
            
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
            
            <form action="edit_event.php?id=<?= $event_id ?>" method="post" enctype="multipart/form-data">
                <div class="form-group">
                    <label for="title" class="form-label">
                        <i class="fas fa-heading"></i>
                        Titre de l'événement *
                    </label>
                    <input type="text" id="title" name="title" class="form-input" value="<?= htmlspecialchars($event['title']) ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="description" class="form-label">
                        <i class="fas fa-align-left"></i>
                        Description
                    </label>
                    <textarea id="description" name="description" class="form-textarea" placeholder="Décrivez votre événement..."><?= htmlspecialchars($event['description']) ?></textarea>
                </div>
                
                <div class="form-group">
                    <label for="location" class="form-label">
                        <i class="fas fa-map-marker-alt"></i>
                        Lieu
                    </label>
                    <input type="text" id="location" name="location" class="form-input" value="<?= htmlspecialchars($event['location']) ?>" placeholder="Adresse ou lieu de l'événement">
                </div>
                
                <div class="form-group">
                    <label for="event_date" class="form-label">
                        <i class="fas fa-calendar-day"></i>
                        Date et heure *
                    </label>
                    <input type="datetime-local" id="event_date" name="event_date" class="form-input" value="<?= date('Y-m-d\TH:i', strtotime($event['event_date'])) ?>" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-image"></i>
                        Image de l'événement
                    </label>
                    <div class="file-upload">
                        <label for="image" class="file-upload-label">
                            <i class="fas fa-cloud-upload-alt file-upload-icon"></i>
                            <span class="file-upload-text">Glisser-déposer ou cliquer pour uploader</span>
                            <span class="file-upload-hint">JPG, PNG ou GIF (max 5MB)</span>
                        </label>
                        <input type="file" id="image" name="image" accept="image/*" class="file-upload-input">
                    </div>
                    
                    <div class="image-previews">
                        <?php if ($event['image']): ?>
                            <div class="image-preview">
                                <p>Image actuelle</p>
                                <img src="<?= getEventImageUrl($event['image']) ?>" alt="Image de l'événement" id="currentImage">
                            </div>
                        <?php endif; ?>
                        
                        <div class="image-preview" id="newImagePreview" style="display: none;">
                            <p>Nouvelle image</p>
                            <img src="" alt="Aperçu de la nouvelle image" id="imagePreview">
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-tags"></i>
                        Catégories
                    </label>
                    <div class="categories-container">
                        <div class="categories-grid">
                            <?php foreach ($allCategories as $category): ?>
                                <input type="checkbox" name="categories[]" value="<?= $category['id'] ?>" id="category-<?= $category['id'] ?>" class="category-checkbox" 
                                    <?= in_array($category['id'], $eventCategories) ? 'checked' : '' ?>>
                                <label for="category-<?= $category['id'] ?>" class="category-label">
                                    <?= htmlspecialchars($category['name']) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="update" class="btn"><i class="fas fa-save"></i> Enregistrer les modifications</button>
                    <a href="profile.php" class="btn btn-cancel"><i class="fas fa-times"></i> Annuler</a>
                </div>
            </form>
            
            <!-- Zone de danger pour la suppression -->
            <div class="danger-zone">
                <h3><i class="fas fa-exclamation-triangle"></i> Zone de danger</h3>
                <p>La suppression de cet événement est irréversible. Toutes les données associées (participations, catégories) seront également supprimées.</p>
                <button type="button" onclick="showDeleteConfirmation()" class="btn btn-delete">
                    <i class="fas fa-trash"></i> Supprimer définitivement cet événement
                </button>
            </div>
        </div>
        
        <!-- Modal de confirmation de suppression -->
        <div class="modal-overlay" id="modalOverlay" onclick="hideDeleteConfirmation()"></div>
        
        <div id="deleteConfirmation" class="delete-confirmation">
            <h3><i class="fas fa-exclamation-triangle"></i> Confirmer la suppression</h3>
            <p>Êtes-vous absolument sûr de vouloir supprimer "<strong><?= htmlspecialchars($event['title']) ?></strong>" ? Cette action ne peut pas être annulée.</p>
            <form action="edit_event.php?id=<?= $event_id ?>" method="post" class="delete-actions">
                <input type="hidden" name="delete_event" value="1">
                <button type="submit" class="btn btn-delete"><i class="fas fa-trash"></i> Oui, supprimer</button>
                <button type="button" onclick="hideDeleteConfirmation()" class="btn btn-cancel"><i class="fas fa-times"></i> Annuler</button>
            </form>
        </div>
    </main>

    <script>
        // Aperçu de l'image sélectionnée
        document.getElementById('image').addEventListener('change', function(e) {
            const file = e.target.files[0];
            const previewContainer = document.getElementById('newImagePreview');
            const previewImg = document.getElementById('imagePreview');
            
            if (file) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    previewImg.src = e.target.result;
                    previewContainer.style.display = 'block';
                }
                
                reader.readAsDataURL(file);
            } else {
                previewContainer.style.display = 'none';
            }
        });
        
        // Confirmation de suppression
        function showDeleteConfirmation() {
            document.getElementById('modalOverlay').style.display = 'block';
            document.getElementById('deleteConfirmation').style.display = 'block';
            document.body.style.overflow = 'hidden';
        }
        
        function hideDeleteConfirmation() {
            document.getElementById('modalOverlay').style.display = 'none';
            document.getElementById('deleteConfirmation').style.display = 'none';
            document.body.style.overflow = 'auto';
        }
        
        // Fermer la modal avec la touche Échap
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                hideDeleteConfirmation();
            }
        });
        
        // Glisser-déposer pour l'image
        const dropArea = document.querySelector('.file-upload-label');
        
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            dropArea.addEventListener(eventName, preventDefaults, false);
        });
        
        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }
        
        ['dragenter', 'dragover'].forEach(eventName => {
            dropArea.addEventListener(eventName, highlight, false);
        });
        
        ['dragleave', 'drop'].forEach(eventName => {
            dropArea.addEventListener(eventName, unhighlight, false);
        });
        
        function highlight() {
            dropArea.style.borderColor = '#4361ee';
            dropArea.style.backgroundColor = '#f0f4ff';
            dropArea.style.transform = 'translateY(-2px)';
        }
        
        function unhighlight() {
            dropArea.style.borderColor = '';
            dropArea.style.backgroundColor = '';
            dropArea.style.transform = '';
        }
        
        dropArea.addEventListener('drop', handleDrop, false);
        
        function handleDrop(e) {
            const dt = e.dataTransfer;
            const files = dt.files;
            document.getElementById('image').files = files;
            
            // Déclencher l'événement change pour afficher l'aperçu
            const event = new Event('change');
            document.getElementById('image').dispatchEvent(event);
        }
        
        // Animation d'entrée
        document.addEventListener('DOMContentLoaded', function() {
            const formElements = document.querySelectorAll('.form-group, .form-actions, .danger-zone');
            formElements.forEach((el, index) => {
                el.style.opacity = 0;
                el.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    el.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
                    el.style.opacity = 1;
                    el.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });
    </script>
</body>
</html>