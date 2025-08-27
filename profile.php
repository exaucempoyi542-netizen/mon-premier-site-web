<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'bd.php';

$user_id = $_SESSION['user_id'];

// Récupérer les informations de l'utilisateur
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Récupérer les événements créés par l'utilisateur
$stmtEvents = $pdo->prepare("SELECT * FROM events WHERE user_id = ? ORDER BY event_date DESC");
$stmtEvents->execute([$user_id]);
$userEvents = $stmtEvents->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les événements auxquels l'utilisateur participe
$stmtParticipations = $pdo->prepare("
    SELECT events.* 
    FROM events 
    JOIN participants ON events.id = participants.event_id 
    WHERE participants.user_id = ? 
    ORDER BY events.event_date DESC
");
$stmtParticipations->execute([$user_id]);
$participations = $stmtParticipations->fetchAll(PDO::FETCH_ASSOC);

$message = '';
$error = '';

// Gérer la mise à jour du profil
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? $user['username'];
    $email = $_POST['email'] ?? $user['email'];
    
    // Vérifier si le nom d'utilisateur ou l'email existe déjà (sauf pour l'utilisateur actuel)
    $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
    $stmtCheck->execute([$username, $email, $user_id]);
    $existingUser = $stmtCheck->fetch();
    
    if ($existingUser) {
        $error = "Le nom d'utilisateur ou l'email est déjà utilisé.";
    } else {
        // Gérer l'upload de l'image de profil
        $profileImage = $user['profile_image'];
        
        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
            $fileTmpPath = $_FILES['profile_image']['tmp_name'];
            $fileName = $_FILES['profile_image']['name'];
            $fileSize = $_FILES['profile_image']['size'];
            $fileType = $_FILES['profile_image']['type'];
            $fileNameCmps = explode(".", $fileName);
            $fileExtension = strtolower(end($fileNameCmps));
            
            // Vérifications
            $allowedExtensions = array('jpg', 'jpeg', 'png', 'gif');
            if (in_array($fileExtension, $allowedExtensions)) {
                if ($fileSize <= 5000000) { // 5MB max
                    $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
                    $uploadFileDir = './uploads/profiles/';
                    $dest_path = $uploadFileDir . $newFileName;
                    
                    // Créer le dossier s'il n'existe pas
                    if (!is_dir($uploadFileDir)) {
                        mkdir($uploadFileDir, 0777, true);
                    }
                    
                    if (move_uploaded_file($fileTmpPath, $dest_path)) {
                        // Supprimer l'ancienne image si ce n'est pas l'image par défaut
                        if ($profileImage && $profileImage !== 'default.png' && file_exists($uploadFileDir . $profileImage)) {
                            unlink($uploadFileDir . $profileImage);
                        }
                        $profileImage = $newFileName;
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
            // Mettre à jour le profil
            $stmtUpdate = $pdo->prepare("UPDATE users SET username = ?, email = ?, profile_image = ? WHERE id = ?");
            if ($stmtUpdate->execute([$username, $email, $profileImage, $user_id])) {
                $message = "Profil mis à jour avec succès!";
                // Rafraîchir les données utilisateur
                $stmt->execute([$user_id]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Mettre à jour l'image de profil dans la session
                $_SESSION['profile_image'] = $user['profile_image'];
                $_SESSION['username'] = $user['username'];
                
                // Redirection pour éviter la resoumission du formulaire
                header("Location: profile.php?success=1");
                exit();
            } else {
                $error = "Erreur lors de la mise à jour du profil.";
            }
        }
    }
}

// Vérifier si un message de succès est passé par URL
if (isset($_GET['success']) && $_GET['success'] == 1) {
    $message = "Profil mis à jour avec succès!";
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
    <title>Mon Profil - Événements Locaux</title>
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
            max-width: 1200px;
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
        
        /* Profile Section */
        .profile-section {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 30px;
            margin: 30px 0;
        }
        
        @media (max-width: 768px) {
            .profile-section {
                grid-template-columns: 1fr;
            }
        }
        
        .profile-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: var(--card-shadow);
            text-align: center;
        }
        
        .profile-image-container {
            position: relative;
            display: inline-block;
            margin-bottom: 20px;
        }
        
        .profile-image {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid var(--primary);
        }
        
        .profile-change-btn {
            position: absolute;
            bottom: 10px;
            right: 10px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .profile-change-btn:hover {
            background: var(--secondary);
            transform: scale(1.1);
        }
        
        .profile-name {
            font-size: 1.8rem;
            margin-bottom: 5px;
            color: var(--dark);
        }
        
        .profile-email {
            color: var(--gray);
            margin-bottom: 20px;
        }
        
        .profile-stats {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-top: 20px;
        }
        
        .stat-card {
            background: var(--light);
            padding: 15px;
            border-radius: 10px;
            text-align: center;
        }
        
        .stat-number {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--primary);
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: var(--gray);
        }
        
        /* Form Styles */
        .form-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: var(--card-shadow);
        }
        
        .form-title {
            font-size: 1.5rem;
            margin-bottom: 25px;
            color: var(--secondary);
            border-bottom: 2px solid var(--light-gray);
            padding-bottom: 10px;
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
        
        .form-input {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--light-gray);
            border-radius: 10px;
            font-size: 1rem;
            transition: var(--transition);
        }
        
        .form-input:focus {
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
        
        /* Events List */
        .events-section {
            margin: 40px 0;
        }
        
        .section-title {
            font-size: 1.8rem;
            margin-bottom: 25px;
            color: var(--secondary);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .events-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }
        
        .event-item {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: var(--card-shadow);
            transition: var(--transition);
        }
        
        .event-item:hover {
            transform: translateY(-5px);
            box-shadow: var(--hover-shadow);
        }
        
        .event-title {
            font-size: 1.2rem;
            margin-bottom: 10px;
            color: var(--dark);
        }
        
        .event-date {
            color: var(--primary);
            font-weight: 500;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .event-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        
        .btn-small {
            padding: 8px 15px;
            font-size: 0.9rem;
        }
        
        .btn-edit {
            background: var(--success);
        }
        
        .btn-delete {
            background: var(--accent);
        }
        
        .btn-view {
            background: var(--primary);
        }
        
        /* Messages */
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
        
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            background: white;
            border-radius: 15px;
            box-shadow: var(--card-shadow);
        }
        
        .empty-state i {
            font-size: 3rem;
            color: var(--light-gray);
            margin-bottom: 15px;
        }
        
        .empty-state p {
            color: var(--gray);
            margin-bottom: 20px;
        }

        /* Loading spinner */
        .spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .btn-loading {
            position: relative;
        }
        
        .btn-loading .spinner {
            margin-right: 5px;
        }

        /* Image preview styling */
        .image-preview-container {
            margin-top: 10px;
            text-align: center;
        }
        
        .image-preview {
            max-width: 200px;
            max-height: 200px;
            border-radius: 10px;
            margin-top: 10px;
            display: none;
        }
        
        /* Delete form styling */
        .delete-form {
            display: inline;
            margin: 0;
        }
        
        .event-actions form {
            margin: 0;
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
                <img src="<?= getProfileImageUrl($user['profile_image']) ?>" alt="Image de profil" class="profile-pic" id="headerProfileImage">
                <p>Bienvenue, <span id="headerUsername"><?= htmlspecialchars($user['username']); ?></span>!</p>
            </div>
            
            <nav>
                <a href="create.php" class="create-event"><i class="fas fa-plus"></i> Créer un événement</a>
                <a href="index.php"><i class="fas fa-home"></i> Accueil</a>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
            </nav>
        </div>
    </header>

    <main class="container">
        <h1 class="section-title"><i class="fas fa-user"></i> Mon Profil</h1>
        
        <?php if (!empty($message)): ?>
            <div class="alert alert-success" id="successMessage">
                <i class="fas fa-check-circle"></i> <?= $message ?>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="alert alert-error" id="errorMessage">
                <i class="fas fa-exclamation-circle"></i> <?= $error ?>
            </div>
        <?php endif; ?>
        
        <div class="profile-section">
            <div class="profile-card">
                <div class="profile-image-container">
                    <img src="<?= getProfileImageUrl($user['profile_image']) ?>" alt="Photo de profil" class="profile-image" id="profileImagePreview">
                    <label for="profile_image" class="profile-change-btn" title="Changer la photo">
                        <i class="fas fa-camera"></i>
                    </label>
                </div>
                
                <h2 class="profile-name" id="profileName"><?= htmlspecialchars($user['username']) ?></h2>
                <p class="profile-email" id="profileEmail"><?= htmlspecialchars($user['email']) ?></p>
                
                <div class="profile-stats">
                    <div class="stat-card">
                        <div class="stat-number"><?= count($userEvents) ?></div>
                        <div class="stat-label">Événements créés</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?= count($participations) ?></div>
                        <div class="stat-label">Participations</div>
                    </div>
                </div>
            </div>
            
            <div class="form-card">
                <h2 class="form-title">Modifier mon profil</h2>
                <form action="profile.php" method="post" enctype="multipart/form-data" id="profileForm">
                    <div class="form-group">
                        <label for="username" class="form-label">Nom d'utilisateur</label>
                        <input type="text" id="username" name="username" class="form-input" value="<?= htmlspecialchars($user['username']) ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" id="email" name="email" class="form-input" value="<?= htmlspecialchars($user['email']) ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="profile_image" class="form-label">Photo de profil</label>
                        <input type="file" id="profile_image" name="profile_image" accept="image/*" class="form-input">
                        <small>Formats acceptés: JPG, PNG, GIF. Taille max: 5MB</small>
                        
                        <div class="image-preview-container">
                            <img id="imagePreview" class="image-preview" alt="Aperçu de l'image">
                        </div>
                    </div>
                    
                    <button type="submit" class="btn" id="submitBtn"><i class="fas fa-save"></i> Enregistrer les modifications</button>
                </form>
            </div>
        </div>
        
        <div class="events-section">
            <h2 class="section-title"><i class="fas fa-calendar"></i> Mes Événements</h2>
            
            <?php if (!empty($userEvents)): ?>
                <div class="events-grid">
                    <?php foreach ($userEvents as $event): ?>
                        <div class="event-item" id="event-<?= $event['id'] ?>">
                            <h3 class="event-title"><?= htmlspecialchars($event['title']) ?></h3>
                            <div class="event-date">
                                <i class="far fa-calendar-alt"></i>
                                <?= htmlspecialchars($event['event_date']) ?>
                            </div>
                            <p><?= nl2br(htmlspecialchars(substr($event['description'], 0, 100))) ?>...</p>
                            <div class="event-actions">
                                <a href="edit_event.php?id=<?= $event['id'] ?>" class="btn btn-small btn-edit"><i class="fas fa-edit"></i> Modifier</a>
                                <a href="event.php?id=<?= $event['id'] ?>" class="btn btn-small btn-view"><i class="fas fa-eye"></i> Voir</a>
                                 
                                <form action="delete_event.php" method="POST" class="delete-form" data-event-id="<?= $event['id'] ?>">
                                    <input type="hidden" name="event_id" value="<?= $event['id'] ?>">
                                    <button type="submit" class="btn btn-small btn-delete">
                                        <i class="fas fa-trash"></i> Supprimer
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="far fa-calendar-plus"></i>
                    <p>Vous n'avez créé aucun événement pour le moment.</p>
                    <a href="create.php" class="btn"><i class="fas fa-plus"></i> Créer un événement</a>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="events-section">
            <h2 class="section-title"><i class="fas fa-users"></i> Mes Participations</h2>
            
            <?php if (!empty($participations)): ?>
                <div class="events-grid">
                    <?php foreach ($participations as $event): ?>
                        <div class="event-item">
                            <h3 class="event-title"><?= htmlspecialchars($event['title']) ?></h3>
                            <div class="event-date">
                                <i class="far fa-calendar-alt"></i>
                                <?= htmlspecialchars($event['event_date']) ?>
                            </div>
                            <p><?= nl2br(htmlspecialchars(substr($event['description'], 0, 100))) ?>...</p>
                            <div class="event-actions">
                                <a href="event.php?id=<?= $event['id'] ?>" class="btn btn-small btn-view"><i class="fas fa-eye"></i> Voir l'événement</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="far fa-calendar-check"></i>
                    <p>Vous ne participez à aucun événement pour le moment.</p>
                    <a href="index.php" class="btn"><i class="fas fa-search"></i> Découvrir des événements</a>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
        // Aperçu de l'image de profil avant upload
        document.getElementById('profile_image').addEventListener('change', function(e) {
            const file = e.target.files[0];
            const preview = document.getElementById('imagePreview');
            const profilePreview = document.getElementById('profileImagePreview');
            
            if (file) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                    profilePreview.src = e.target.result; // Mettre à jour l'aperçu principal aussi
                }
                
                reader.readAsDataURL(file);
            } else {
                preview.style.display = 'none';
            }
        });

        // Soumission du formulaire avec AJAX pour une meilleure expérience utilisateur
        document.getElementById('profileForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const submitBtn = document.getElementById('submitBtn');
            const originalText = submitBtn.innerHTML;
            
            // Afficher l'indicateur de chargement
            submitBtn.innerHTML = '<span class="spinner"></span> Enregistrement...';
            submitBtn.disabled = true;
            
            fetch('profile.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.text())
            .then(data => {
                // Recharger la page pour afficher les nouvelles données
                window.location.reload();
            })
            .catch(error => {
                console.error('Erreur:', error);
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
                alert('Une erreur s\'est produite lors de la mise à jour du profil.');
            });
        });

        // Gestion de la suppression AJAX
        document.addEventListener('DOMContentLoaded', function() {
            const deleteForms = document.querySelectorAll('.delete-form');
            
            deleteForms.forEach(form => {
                form.addEventListener('submit', function(e) {
                    e.preventDefault();
                    
                    if (confirm('Êtes-vous sûr de vouloir supprimer cet événement?')) {
                        const formData = new FormData(this);
                        const eventItem = this.closest('.event-item');
                        const eventId = this.getAttribute('data-event-id');
                        
                        fetch('delete_event.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                // Afficher message de succès
                                showMessage(data.message, 'success');
                                // Supprimer l'élément visuellement
                                eventItem.remove();
                                
                                // Mettre à jour le compteur d'événements
                                updateEventsCount();
                                
                                // Si aucun événement ne reste, afficher l'état vide
                                if (document.querySelectorAll('.events-section:first-child .event-item').length === 0) {
                                    showEmptyState();
                                }
                            } else {
                                showMessage(data.error, 'error');
                            }
                        })
                        .catch(error => {
                            console.error('Erreur:', error);
                            showMessage('Une erreur s\'est produite lors de la suppression', 'error');
                        });
                    }
                });
            });
            
            function showMessage(text, type) {
                // Créer et afficher un message temporaire
                const messageDiv = document.createElement('div');
                messageDiv.className = `alert alert-${type}`;
                messageDiv.innerHTML = `<i class="fas fa-${type === 'success' ? 'check' : 'exclamation'}-circle"></i> ${text}`;
                
                document.querySelector('main').prepend(messageDiv);
                
                // Supprimer le message après 5 secondes
                setTimeout(() => {
                    messageDiv.remove();
                }, 5000);
            }
            
            function updateEventsCount() {
                const eventItems = document.querySelectorAll('.events-section:first-child .event-item');
                document.querySelector('.stat-card:first-child .stat-number').textContent = eventItems.length;
            }
            
            function showEmptyState() {
                const eventsSection = document.querySelector('.events-section:first-child');
                const emptyStateHTML = `
                    <div class="empty-state">
                        <i class="far fa-calendar-plus"></i>
                        <p>Vous n'avez créé aucun événement pour le moment.</p>
                        <a href="create.php" class="btn"><i class="fas fa-plus"></i> Créer un événement</a>
                    </div>
                `;
                
                eventsSection.querySelector('.events-grid').innerHTML = emptyStateHTML;
            }
        });
    </script>
</body>
</html>