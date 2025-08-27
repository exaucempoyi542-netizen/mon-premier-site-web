<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'bd.php';

// Récupérer toutes les catégories
$stmtCategories = $pdo->query("SELECT * FROM categories");
$categories = $stmtCategories->fetchAll();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = $_POST['title'];
    $description = $_POST['description'];
    $location = $_POST['location'];
    $event_date = $_POST['event_date'];
    $userId = $_SESSION['user_id'];
    $image = null;

    // Vérification des champs obligatoires
    if (empty($title) || empty($event_date)) {
        $error = "Le titre et la date sont obligatoires.";
    } else {
        // Gestion de l'upload d'image
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $fileTmpPath = $_FILES['image']['tmp_name'];
            $fileName = $_FILES['image']['name'];
            $fileSize = $_FILES['image']['size'];
            $fileType = $_FILES['image']['type'];
            $fileNameCmps = explode(".", $fileName);
            $fileExtension = strtolower(end($fileNameCmps));

            // Vérification de l'extension du fichier
            $allowedExtensions = array('jpg', 'jpeg', 'png', 'gif');
            if (in_array($fileExtension, $allowedExtensions)) {
                // Vérification de la taille du fichier (max 5MB)
                if ($fileSize <= 5000000) {
                    // Génération d'un nom de fichier unique
                    $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
                    $uploadFileDir = './uploads/events/';
                    $dest_path = $uploadFileDir . $newFileName;

                    // Création du dossier s'il n'existe pas
                    if (!is_dir($uploadFileDir)) {
                        mkdir($uploadFileDir, 0777, true);
                    }

                    // Déplacement du fichier uploadé
                    if (move_uploaded_file($fileTmpPath, $dest_path)) {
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
                // Insérer l'événement dans la table events
                $stmt = $pdo->prepare("INSERT INTO events (title, description, location, event_date, user_id, image) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$title, $description, $location, $event_date, $userId, $image]);

                // Récupérer l'ID de l'événement créé
                $eventId = $pdo->lastInsertId();

                // Gérer les catégories sélectionnées
                if (!empty($_POST['categories'])) {
                    $stmtEventCat = $pdo->prepare("INSERT INTO event_categories (event_id, category_id) VALUES (?, ?)");
                    foreach ($_POST['categories'] as $categoryId) {
                        $stmtEventCat->execute([$eventId, $categoryId]);
                    }
                }

                $success = "Événement créé avec succès!";
                // Réinitialiser les champs du formulaire
                $_POST = array();
            } catch (PDOException $e) {
                $error = "Erreur lors de la création de l'événement: " . $e->getMessage();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Créer un événement</title>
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
            padding: 20px;
        }
        
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: var(--card-shadow);
            padding: 30px;
        }
        
        h1 {
            text-align: center;
            color: var(--secondary);
            margin-bottom: 30px;
            font-size: 2.2rem;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
        }
        
        input, textarea, select {
            width: 100%;
            padding: 14px;
            border: 1px solid var(--light-gray);
            border-radius: 10px;
            font-size: 1rem;
            transition: var(--transition);
        }
        
        input:focus, textarea:focus, select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.2);
        }
        
        textarea {
            min-height: 120px;
            resize: vertical;
        }
        
        .file-upload {
            position: relative;
            display: inline-block;
            width: 100%;
            cursor: pointer;
        }
        
        .file-upload-input {
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        
        .file-upload-label {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 30px;
            border: 2px dashed var(--light-gray);
            border-radius: 10px;
            background-color: var(--light);
            text-align: center;
            transition: var(--transition);
            cursor: pointer;
        }
        
        .file-upload-label:hover {
            border-color: var(--primary);
            background-color: #f0f4ff;
        }
        
        .file-upload-label i {
            font-size: 2.5rem;
            color: var(--primary);
            margin-bottom: 15px;
        }
        
        .file-upload-label span {
            color: var(--gray);
        }
        
        .file-upload-preview {
            margin-top: 15px;
            display: none;
            text-align: center;
        }
        
        .file-upload-preview img {
            max-width: 100%;
            max-height: 200px;
            border-radius: 10px;
            box-shadow: var(--card-shadow);
        }
        
        .categories-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 10px;
            margin-top: 10px;
        }
        
        .category-checkbox {
            display: none;
        }
        
        .category-label {
            display: block;
            padding: 10px 15px;
            background-color: var(--light);
            border: 1px solid var(--light-gray);
            border-radius: 25px;
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .category-checkbox:checked + .category-label {
            background-color: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        .btn {
            background: linear-gradient(to right, var(--primary), var(--secondary));
            color: white;
            border: none;
            border-radius: 10px;
            padding: 15px 25px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: block;
            width: 100%;
            text-align: center;
        }
        
        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 7px 14px rgba(67, 97, 238, 0.3);
        }
        
        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
            transition: var(--transition);
        }
        
        .back-link:hover {
            color: var(--secondary);
            text-decoration: underline;
        }
        
        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .alert-error {
            background-color: #ffebee;
            color: #c62828;
            border: 1px solid #ffcdd2;
        }
        
        .alert-success {
            background-color: #e8f5e9;
            color: #2e7d32;
            border: 1px solid #c8e6c9;
        }
        
        @media (max-width: 768px) {
            .container {
                padding: 20px;
            }
            
            .categories-container {
                grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1><i class="fas fa-calendar-plus"></i> Créer un événement</h1>
        
        <?php if (!empty($error)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($success)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $success; ?>
            </div>
        <?php endif; ?>
        
        <form action="create.php" method="post" enctype="multipart/form-data">
            <div class="form-group">
                <label for="title">Titre de l'événement *</label>
                <input type="text" id="title" name="title" value="<?php echo isset($_POST['title']) ? htmlspecialchars($_POST['title']) : ''; ?>" required>
            </div>
            
            <div class="form-group">
                <label for="description">Description</label>
                <textarea id="description" name="description"><?php echo isset($_POST['description']) ? htmlspecialchars($_POST['description']) : ''; ?></textarea>
            </div>
            
            <div class="form-group">
                <label for="location">Lieu</label>
                <input type="text" id="location" name="location" value="<?php echo isset($_POST['location']) ? htmlspecialchars($_POST['location']) : ''; ?>">
            </div>
            
            <div class="form-group">
                <label for="event_date">Date et heure de l'événement *</label>
                <input type="datetime-local" id="event_date" name="event_date" value="<?php echo isset($_POST['event_date']) ? htmlspecialchars($_POST['event_date']) : ''; ?>" required>
            </div>
            
            <div class="form-group">
                <label for="image">Image de l'événement</label>
                <div class="file-upload">
                    <input type="file" id="image" name="image" accept="image/*" class="file-upload-input">
                    <label for="image" class="file-upload-label">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <span>Cliquez pour choisir une image ou glissez-déposez ici</span>
                    </label>
                    <div class="file-upload-preview" id="imagePreview"></div>
                </div>
            </div>
            
            <div class="form-group">
                <label>Catégories</label>
                <div class="categories-container">
                    <?php foreach ($categories as $category): ?>
                        <input type="checkbox" name="categories[]" value="<?php echo $category['id']; ?>" id="category-<?php echo $category['id']; ?>" class="category-checkbox"
                            <?php if (isset($_POST['categories']) && in_array($category['id'], $_POST['categories'])) echo 'checked'; ?>>
                        <label for="category-<?php echo $category['id']; ?>" class="category-label">
                            <?php echo htmlspecialchars($category['name']); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <button type="submit" class="btn"><i class="fas fa-plus-circle"></i> Créer l'événement</button>
        </form>
        
        <a href="index.php" class="back-link"><i class="fas fa-arrow-left"></i> Retour à la liste des événements</a>
    </div>

    <script>
        // Aperçu de l'image sélectionnée
        document.getElementById('image').addEventListener('change', function(e) {
            const file = e.target.files[0];
            const preview = document.getElementById('imagePreview');
            
            if (file) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    preview.innerHTML = `<img src="${e.target.result}" alt="Aperçu de l'image">`;
                    preview.style.display = 'block';
                }
                
                reader.readAsDataURL(file);
            } else {
                preview.style.display = 'none';
                preview.innerHTML = '';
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
        }
        
        function unhighlight() {
            dropArea.style.borderColor = '';
            dropArea.style.backgroundColor = '';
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
    </script>
</body>
</html>