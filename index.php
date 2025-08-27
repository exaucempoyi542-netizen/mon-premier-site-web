<?php
session_start();
require_once 'bd.php';

// Fonction pour obtenir l'URL correcte de l'image de profil
function getProfileImageUrl($imageName) {
    if (empty($imageName)) {
        return './uploads/profiles/default.png';
    }
    
    // Vérifier si l'image existe
    $imagePath = './uploads/profiles/' . $imageName;
    // Utiliser la validation du chemin pour des raisons de sécurité
    if (file_exists($imagePath) && strpos(realpath($imagePath), realpath('./uploads/profiles')) === 0) {
        return $imagePath . '?t=' . time(); // Ajouter un timestamp pour éviter le cache
    }
    
    return './uploads/profiles/default.png';
}

// --- Paramètres de l'URL ---
$searchTerm = $_GET['search'] ?? '';
$sortBy = $_GET['sort'] ?? 'date_desc';
$filterByCategory = $_GET['category'] ?? '';

// --- Pagination ---
$eventsPerPage = 10;
$currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($currentPage - 1) * $eventsPerPage;

// --- Comptage total événements ---
$countSql = "SELECT COUNT(DISTINCT events.id) FROM events";
$countParams = [];
$countWhereClauses = [];

if (!empty($searchTerm)) {
    $countWhereClauses[] = "(events.title LIKE :searchTerm OR events.location LIKE :searchTerm)";
    $countParams[':searchTerm'] = '%' . $searchTerm . '%';
}

if (!empty($filterByCategory)) {
    $countSql .= " JOIN event_categories ec ON events.id = ec.event_id";
    $countSql .= " JOIN categories c ON ec.category_id = c.id";
    $countWhereClauses[] = "c.name = :categoryName";
    $countParams[':categoryName'] = $filterByCategory;
}

if (!empty($countWhereClauses)) {
    $countSql .= " WHERE " . implode(' AND ', $countWhereClauses);
}

try {
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($countParams);
    $totalEvents = (int)$stmtCount->fetchColumn();
    $totalPages = ceil($totalEvents / $eventsPerPage);
} catch (PDOException $e) {
    // En production, ne pas afficher l'erreur
    die("Erreur lors du comptage des événements: " . $e->getMessage());
}

// --- Récupération des événements ---
$sql = "SELECT events.*, users.username AS creator_name, users.profile_image AS creator_image, users.id AS creator_id
        FROM events 
        JOIN users ON events.user_id = users.id";
$params = [];
$whereClauses = [];

if (!empty($searchTerm)) {
    $whereClauses[] = "(events.title LIKE :searchTerm OR events.location LIKE :searchTerm)";
    $params[':searchTerm'] = '%' . $searchTerm . '%';
}

if (!empty($filterByCategory)) {
    $sql .= " JOIN event_categories ec ON events.id = ec.event_id";
    $sql .= " JOIN categories c ON ec.category_id = c.id";
    $whereClauses[] = "c.name = :categoryName";
    $params[':categoryName'] = $filterByCategory;
}

if (!empty($whereClauses)) {
    $sql .= " WHERE " . implode(' AND ', $whereClauses);
}

$sql .= " GROUP BY events.id";

// Tri
switch ($sortBy) {
    case 'date_asc':
        $sql .= " ORDER BY event_date ASC";
        break;
    case 'title_asc':
        $sql .= " ORDER BY events.title ASC";
        break;
    case 'location_asc':
        $sql .= " ORDER BY events.location ASC";
        break;
    case 'date_desc':
    default:
        $sql .= " ORDER BY event_date DESC";
        break;
}

// Pagination
$sql .= " LIMIT :limit OFFSET :offset";

try {
    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', (int)$eventsPerPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);

    $stmt->execute();
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Erreur lors de la récupération des événements: " . $e->getMessage());
}

// --- Toutes les catégories ---
try {
    $stmtAllCategories = $pdo->query("SELECT name FROM categories ORDER BY name ASC");
    $allCategories = $stmtAllCategories->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    die("Erreur lors de la récupération des catégories: " . $e->getMessage());
}

// --- Catégories par événement ---
foreach ($events as &$event) {
    try {
        $stmtCategories = $pdo->prepare("SELECT c.name FROM event_categories ec JOIN categories c ON ec.category_id = c.id WHERE ec.event_id = ?");
        $stmtCategories->execute([$event['id']]);
        $event['categories'] = $stmtCategories->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        $event['categories'] = [];
    }
}
unset($event);

// --- Utilisateur connecté ---
$user = null;
if (!empty($_SESSION['user_id'])) {
    try {
        $stmtUser = $pdo->prepare("SELECT id, username, profile_image FROM users WHERE id = ?");
        $stmtUser->execute([$_SESSION['user_id']]);
        $user = $stmtUser->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Ne pas bloquer l'affichage si erreur de récupération utilisateur
    }
}
// Vérifier si l'utilisateur peut envoyer un message
function canSendMessage($userId, $eventCreatorId) {
    return $userId && $userId != $eventCreatorId;
}

// Récupérer les messages existants (si la conversation est ouverte)
$conversation = [];
if (isset($_GET['conversation']) && !empty($_SESSION['user_id'])) {
    $eventId = (int)$_GET['conversation'];
    
    try {
        $stmtMessages = $pdo->prepare("
            SELECT m.*, u.username as sender_name 
            FROM messages m 
            JOIN users u ON m.sender_id = u.id 
            WHERE m.event_id = :eventId AND (m.sender_id = :userId OR m.receiver_id = :userId) 
            ORDER BY m.sent_at ASC
        ");
        $stmtMessages->execute([':eventId' => $eventId, ':userId' => $_SESSION['user_id']]);
        $conversation = $stmtMessages->fetchAll(PDO::FETCH_ASSOC);
        
        // Marquer les messages comme lus
        $pdo->prepare("UPDATE messages SET is_read = TRUE WHERE event_id = ? AND receiver_id = ?")
            ->execute([$eventId, $_SESSION['user_id']]);
    } catch (PDOException $e) {
        // Ne pas bloquer l'affichage en cas d'erreur
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Événements Locaux - Découvrez des activités près de chez vous</title>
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
            padding: 0 20px;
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
        
        .profile-pic:hover {
            border-color: white;
            transform: scale(1.05);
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
        
        nav a.create-event:hover {
            background: #e51278;
            box-shadow: 0 4px 10px rgba(247, 37, 133, 0.4);
        }
        
        /* Search and Filter Section */
        .search-section {
            background: white;
            border-radius: 12px;
            padding: 25px;
            margin: 30px 0;
            box-shadow: var(--card-shadow);
        }
        
        .search-header {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .search-header h1 {
            color: var(--secondary);
            font-size: 2.2rem;
            margin-bottom: 8px;
        }
        
        .search-header p {
            color: var(--gray);
            font-size: 1.1rem;
        }
        
        .search-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }
        
        .search-form input, .search-form select {
            padding: 14px 18px;
            border: 1px solid var(--light-gray);
            border-radius: 10px;
            font-size: 1rem;
            transition: var(--transition);
        }
        
        .search-form input:focus, .search-form select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.2);
        }
        
        .search-form button {
            background: linear-gradient(to right, var(--primary), var(--secondary));
            color: white;
            border: none;
            border-radius: 10px;
            padding: 14px 20px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        
        .search-form button:hover {
            transform: translateY(-3px);
            box-shadow: 0 7px 14px rgba(67, 97, 238, 0.3);
        }
        
        /* Events Grid */
        .events-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
            margin: 40px 0;
        }
        
        .event-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: var(--card-shadow);
            transition: var(--transition);
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        
        .event-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--hover-shadow);
        }
        
        .event-image {
            height: 200px;
            width: 100%;
            object-fit: cover;
            border-bottom: 3px solid var(--primary);
        }
        
        .event-content {
            padding: 20px;
            flex-grow: 1;
            display: flex;
            flex-direction: column;
        }
        
        .event-date {
            background: var(--primary);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
            display: inline-block;
            margin-bottom: 15px;
        }
        
        .event-title {
            font-size: 1.4rem;
            color: var(--dark);
            margin-bottom: 10px;
            line-height: 1.3;
        }
        
        .event-location {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--gray);
            margin-bottom: 15px;
            font-size: 0.95rem;
        }
        
        .event-description {
            color: var(--gray);
            margin-bottom: 20px;
            flex-grow: 1;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        
        .event-creator {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
            padding: 10px;
            background-color: var(--light);
            border-radius: 10px;
            transition: var(--transition);
        }
        
        .event-creator:hover {
            background-color: #e9ecef;
        }
        
        .creator-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--primary);
        }
        
        .creator-info {
            display: flex;
            flex-direction: column;
        }
        
        .creator-name {
            font-weight: 600;
            color: var(--dark);
            text-decoration: none;
        }
        
        .creator-name:hover {
            color: var(--primary);
        }
        
        .creator-role {
            font-size: 0.8rem;
            color: var(--gray);
        }
        
        .categories {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 15px;
        }
        
        .category-tag {
            background: var(--light);
            color: var(--primary);
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
            text-decoration: none;
            transition: var(--transition);
        }
        
        .category-tag:hover {
            background: var(--primary);
            color: white;
            transform: translateY(-2px);
        }
        
        .event-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: auto;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .participants-count {
            display: flex;
            align-items: center;
            gap: 5px;
            background: var(--light);
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        .participate-btn, .message-btn {
            background: linear-gradient(to right, var(--success), #2a9fd8);
            color: white;
            border: none;
            border-radius: 25px;
            padding: 10px 20px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 4px 8px rgba(76, 201, 240, 0.3);
            text-decoration: none; /* Pour le bouton de message */
        }
        
        .message-btn {
            background: linear-gradient(to right, #6a0dad, #8a2be2);
            box-shadow: 0 4px 8px rgba(106, 13, 173, 0.3);
        }
        
        .participate-btn:hover, .message-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 12px rgba(76, 201, 240, 0.4);
        }
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin: 40px 0;
        }
        
        .pagination a {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            color: var(--dark);
            background: white;
            box-shadow: var(--card-shadow);
            transition: var(--transition);
        }
        
        .pagination a.active, .pagination a:hover {
            background: var(--primary);
            color: white;
            transform: translateY(-3px);
        }
        
        /* No events message */
        .no-events {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 15px;
            box-shadow: var(--card-shadow);
            margin: 40px 0;
        }
        
        .no-events i {
            font-size: 4rem;
            color: var(--light-gray);
            margin-bottom: 20px;
        }
        
        .no-events h2 {
            color: var(--gray);
            margin-bottom: 15px;
        }
        
        .no-events p {
            color: var(--gray);
            margin-bottom: 25px;
            max-width: 500px;
            margin-left: auto;
            margin-right: auto;
        }
        
        .no-events a {
            display: inline-block;
            background: var(--primary);
            color: white;
            text-decoration: none;
            padding: 12px 25px;
            border-radius: 25px;
            font-weight: 600;
            transition: var(--transition);
        }
        
        .no-events a:hover {
            background: var(--secondary);
            transform: translateY(-3px);
            box-shadow: 0 6px 12px rgba(58, 12, 163, 0.2);
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1001;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0,0,0,0.6);
            padding-top: 60px;
        }

        .modal-content {
            background-color: #fefefe;
            margin: 5% auto;
            padding: 25px;
            border-radius: 15px;
            max-width: 500px;
            box-shadow: var(--hover-shadow);
            position: relative;
            animation: slideUp 0.4s ease-out;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        @keyframes slideUp {
            from { transform: translateY(50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .modal-content h2 {
            text-align: center;
            color: var(--secondary);
        }
        
        .close-modal {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            position: absolute;
            top: 10px;
            right: 20px;
            transition: var(--transition);
        }

        .close-modal:hover,
        .close-modal:focus {
            color: var(--accent);
            text-decoration: none;
            cursor: pointer;
        }

        #messageContainer {
            border: 1px solid var(--light-gray);
            border-radius: 10px;
            padding: 15px;
            max-height: 300px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 10px;
            background: var(--light);
        }

        .message {
            max-width: 80%;
            padding: 10px 15px;
            border-radius: 15px;
            word-wrap: break-word;
            font-size: 0.95rem;
        }

        .other-message {
            background: var(--primary);
            color: white;
            align-self: flex-start;
        }

        .my-message {
            background: var(--accent);
            color: white;
            align-self: flex-end;
        }
        
        .message p {
            margin: 0;
        }
        
        .message span {
            display: block;
            font-size: 0.75rem;
            color: rgba(255, 255, 255, 0.7);
            margin-top: 5px;
        }

        #messageForm {
            display: flex;
            gap: 10px;
            margin-top: 10px;
        }

        #messageText {
            flex-grow: 1;
            padding: 12px;
            border: 1px solid var(--light-gray);
            border-radius: 10px;
            font-size: 1rem;
            resize: none;
        }

        #messageForm button {
            background: var(--secondary);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 12px 20px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
        }

        #messageForm button:hover {
            transform: translateY(-2px);
            background: #2a087a;
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                gap: 15px;
            }
            
            .user-info {
                flex-direction: column;
                text-align: center;
            }
            
            nav {
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .search-form {
                grid-template-columns: 1fr;
            }
            
            .events-grid {
                grid-template-columns: 1fr;
            }
            
            .event-footer {
                flex-direction: column;
                gap: 10px;
                align-items: flex-start;
            }
            
            .participate-btn, .message-btn {
                width: 100%;
                justify-content: center;
            }
        }
        /* --------------------------------------------------------------------------- */
/* Lien de message                              */
/* --------------------------------------------------------------------------- */
.nav-link {
    /* Utilise Flexbox pour un alignement facile de l'icône, du texte et du badge */
    display: flex;
    align-items: center;
    /* Espace entre les éléments */
    gap: 0.5rem;
    
    color: #4361ee; /* Couleur du texte principale (variable --primary) */
    text-decoration: none;
    font-weight: 600;
    
    /* Marge et padding pour un bon espacement */
    padding: 0.5rem 1rem;
    margin-right: 1rem;
    
    /* Coins arrondis */
    border-radius: 0.5rem;
    
    /* Animation de transition douce au survol */
    transition: background-color 0.3s ease, transform 0.2s ease;
    
    /* Position relative pour positionner le badge en absolu */
    position: relative;
}

.nav-link:hover {
    background-color: #f0f4f8; /* Légère couleur de fond au survol */
    transform: translateY(-2px); /* Effet 3D subtil au survol */
}

/* --------------------------------------------------------------------------- */
/* Badge de notification                      */
/* --------------------------------------------------------------------------- */
.nav-badge {
    /* Positionnement en haut à droite du lien */
    position: absolute;
    top: -0.25rem;
    right: -0.25rem;
    
    /* Style du badge */
    background-color: #f72585; /* Couleur vive pour attirer l'attention (variable --accent) */
    color: white;
    font-size: 0.75rem; /* Taille de police du chiffre */
    font-weight: 700;
    
    /* Forme ronde */
    border-radius: 50%;
    
    /* Dimensions et alignement du contenu */
    width: 1.25rem;
    height: 1.25rem;
    display: flex;
    justify-content: center;
    align-items: center;
    
    /* Animation pour attirer l'attention */
    animation: pulse 2s infinite;
}

/* --------------------------------------------------------------------------- */
/* Animations CSS                             */
/* --------------------------------------------------------------------------- */
@keyframes pulse {
    0% {
        transform: scale(1);
    }
    50% {
        transform: scale(1.1);
        box-shadow: 0 0 0 5px rgba(247, 37, 133, 0.4);
    }
    100% {
        transform: scale(1);
    }
}
/* --------------------------------------------------------------------------- */
/* Lien de message                              */
/* --------------------------------------------------------------------------- */
.nav-link {
    /* Utilise Flexbox pour un alignement facile de l'icône, du texte et du badge */
    display: flex;
    align-items: center;
    /* Espace entre les éléments */
    gap: 0.5rem;
    
    color: #4361ee; /* Couleur du texte principale (variable --primary) */
    text-decoration: none;
    font-weight: 600;
    
    /* Marge et padding pour un bon espacement */
    padding: 0.5rem 1rem;
    margin-right: 1rem;
    
    /* Coins arrondis */
    border-radius: 0.5rem;
    
    /* Animation de transition douce au survol */
    transition: background-color 0.3s ease, transform 0.2s ease;
    
    /* Position relative pour positionner le badge en absolu */
    position: relative;
}

.nav-link:hover {
    background-color: #f0f4f8; /* Légère couleur de fond au survol */
    transform: translateY(-2px); /* Effet 3D subtil au survol */
}

/* --------------------------------------------------------------------------- */
/* Lien de bouton "Contacter"                  */
/* --------------------------------------------------------------------------- */
.btn-small {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    
    /* Couleurs du bouton */
    background-color: #48bfe3; /* Un bleu plus clair pour se différencier */
    color: white;
    
    text-decoration: none;
    font-weight: 600;
    font-size: 0.875rem; /* Une taille de police plus petite */
    
    padding: 0.5rem 1rem;
    border-radius: 0.5rem;
    border: none;
    cursor: pointer;
    
    transition: background-color 0.3s ease, transform 0.2s ease, box-shadow 0.3s ease;
}

.btn-small:hover {
    background-color: #56cfe1; /* Assombrit la couleur au survol */
    transform: translateY(-1px);
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); /* Ajoute une ombre au survol */
}

.btn-small i {
    font-size: 1rem; /* Assure que l'icône est de bonne taille */
}


/* --------------------------------------------------------------------------- */
/* Badge de notification                      */
/* --------------------------------------------------------------------------- */
.nav-badge {
    /* Positionnement en haut à droite du lien */
    position: absolute;
    top: -0.25rem;
    right: -0.25rem;
    
    /* Style du badge */
    background-color: #f72585; /* Couleur vive pour attirer l'attention (variable --accent) */
    color: white;
    font-size: 0.75rem; /* Taille de police du chiffre */
    font-weight: 700;
    
    /* Forme ronde */
    border-radius: 50%;
    
    /* Dimensions et alignement du contenu */
    width: 1.25rem;
    height: 1.25rem;
    display: flex;
    justify-content: center;
    align-items: center;
    
    /* Animation pour attirer l'attention */
    animation: pulse 2s infinite;
}

/* --------------------------------------------------------------------------- */
/* Animations CSS                             */
/* --------------------------------------------------------------------------- */
@keyframes pulse {
    0% {
        transform: scale(1);
    }
    50% {
        transform: scale(1.1);
        box-shadow: 0 0 0 5px rgba(247, 37, 133, 0.4);
    }
    100% {
        transform: scale(1);
    }
}


        
    </style>
</head>
<body>
    <header>
        <div class="container header-content">
            <div class="logo">
                <i class="fas fa-calendar-alt"></i>
                <span>Événements Locaux</span>
            </div>
            
            <div class="user-info">
                <?php if (isset($user) && $user): ?>
                    <img src="<?= getProfileImageUrl($user['profile_image']) ?>" alt="Image de profil" class="profile-pic" id="headerProfileImage">
                    <p>Bienvenue, <?= htmlspecialchars($user['username']); ?>!</p>
                <?php endif; ?>
            </div>
            
            <nav>
                <a href="create.php" class="create-event"><i class="fas fa-plus"></i> Créer un événement</a>
                <?php if (isset($user) && $user): ?>
                    <a href="profile.php"><i class="fas fa-user"></i> Mon profil</a>
                    <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
                <?php else: ?>
                    <a href="login.php"><i class="fas fa-sign-in-alt"></i> Se connecter</a>
                    <a href="register.php"><i class="fas fa-user-plus"></i> S'inscrire</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container">
        <section class="search-section">
            <div class="search-header">
                <h1>Découvrez des événements près de chez vous</h1>
                <p>Trouvez des activités passionnantes et rencontrez de nouvelles personnes</p>
            </div>
            
            <form action="index.php" method="get" class="search-form">
                <input type="text" name="search" placeholder="Rechercher par titre, lieu..." value="<?= htmlspecialchars($searchTerm ?? '') ?>">
                
                <select name="sort">
                    <option value="date_desc" <?= ($sortBy ?? '') === 'date_desc' ? 'selected' : '' ?>>Date (récente)</option>
                    <option value="date_asc" <?= ($sortBy ?? '') === 'date_asc' ? 'selected' : '' ?>>Date (ancienne)</option>
                    <option value="title_asc" <?= ($sortBy ?? '') === 'title_asc' ? 'selected' : '' ?>>Titre (A-Z)</option>
                    <option value="location_asc" <?= ($sortBy ?? '') === 'location_asc' ? 'selected' : '' ?>>Lieu (A-Z)</option>
                </select>
                
                <select name="category">
                    <option value="">Toutes les catégories</option>
                    <?php if (isset($allCategories)): ?>
                        <?php foreach ($allCategories as $categoryName): ?>
                            <option value="<?= htmlspecialchars($categoryName) ?>" <?= ($filterByCategory ?? '') === $categoryName ? 'selected' : '' ?>>
                                <?= htmlspecialchars($categoryName) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
                
                <button type="submit"><i class="fas fa-search"></i> Rechercher</button>
            </form>
        </section>

        <?php if (!empty($events)): ?>
            <div class="events-grid">
                <?php foreach ($events as $event): ?>
                    <div class="event-card">
                        <?php if (!empty($event['image'])): ?>
                            <img src="uploads/events/<?= htmlspecialchars($event['image']); ?>" alt="<?= htmlspecialchars($event['title']); ?>" class="event-image">
                        <?php else: ?>
                            <img src="https://images.unsplash.com/photo-1540575467063-178a50c2df87?ixlib=rb-4.0.3&ixid=MnwxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8&auto=format&fit=crop&w=1350&q=80" alt="Événement par défaut" class="event-image">
                        <?php endif; ?>
                        
                        <div class="event-content">
                            <span class="event-date"><i class="far fa-calendar-alt"></i> <?= htmlspecialchars($event['event_date']); ?></span>
                            <h2 class="event-title"><?= htmlspecialchars($event['title']); ?></h2>
                            
                            <div class="event-location">
                                <i class="fas fa-map-marker-alt"></i>
                                <span><?= htmlspecialchars($event['location']); ?></span>
                            </div>
                            
                            <p class="event-description"><?= nl2br(htmlspecialchars($event['description'])); ?></p>
                            
                            <div class="event-creator">
                                <img src="<?= getProfileImageUrl($event['creator_image']) ?>" alt="Créateur" class="creator-avatar">
                                <div class="creator-info">
                                    <span class="creator-name"><?= htmlspecialchars($event['creator_name']); ?></span>
                                    <span class="creator-role">Organisateur</span>
                                </div>
                            </div>
                            <?php if (isset($user) && $user && $user['id'] != $event['creator_id']): ?>
    <a href="message.php?recipient_id=<?= $event['creator_id'] ?>&event_id=<?= $event['id'] ?>" class="btn btn-small">
        <i class="fas fa-envelope"></i> Contacter
    </a>
<?php endif; ?>
                            
                            <div class="categories">
                                <?php if (isset($event['categories'])): ?>
                                    <?php foreach ($event['categories'] as $categoryName): ?>
                                        <a href="?category=<?= urlencode($categoryName); ?>" class="category-tag"><?= htmlspecialchars($categoryName); ?></a>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            
                            <div class="event-footer">
                                <?php
                                if (isset($pdo)) {
                                    $stmtCountPart = $pdo->prepare("SELECT COUNT(*) FROM participants WHERE event_id = ?");
                                    $stmtCountPart->execute([$event['id']]);
                                    $nbParticipants = $stmtCountPart->fetchColumn();
                                } else {
                                    $nbParticipants = 0;
                                }
                                ?>
                                <span class="participants-count"><i class="fas fa-users"></i> <?= $nbParticipants ?> participant<?= $nbParticipants > 1 ? 's' : ''; ?></span>
                                
                                <?php if (isset($user) && $user): ?>
                                    <form action="participate.php" method="post">
                                        <input type="hidden" name="event_id" value="<?= $event['id']; ?>">
                                        <button type="submit" class="participate-btn"><i class="fas fa-check-circle"></i> Participer</button>
                                    </form>
                                    <?php if (canSendMessage($user['id'], $event['creator_id'])): ?>
                                      
                                        
                                        </button>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="no-events">
                <i class="far fa-calendar-times"></i>
                <h2>Aucun événement trouvé</h2>
                <p>Il n'y a aucun événement correspondant à vos critères de recherche. Essayez d'ajuster vos filtres ou créez votre propre événement !</p>
                <a href="create.php"><i class="fas fa-plus"></i> Créer un événement</a>
            </div>
        <?php endif; ?>

        <?php if (isset($totalPages) && $totalPages > 1): ?>
            <div class="pagination">
                <?php 
                $queryParams = [
                    'search' => $searchTerm ?? '',
                    'sort' => $sortBy ?? 'date_desc',
                    'category' => $filterByCategory ?? ''
                ];
                $queryString = http_build_query($queryParams);
                for($i = 1; $i <= $totalPages; $i++):
                    $pageLink = "?page={$i}&" . $queryString;
                ?>
                    <a href="<?= htmlspecialchars($pageLink) ?>" class="<?= ($i == ($currentPage ?? 1)) ? 'active' : ''; ?>"><?= $i; ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
        <?php if (isset($user) && $user): ?>
    <?php
    $unreadCount = getUnreadMessagesCount($user['id']);
    ?>
    <a href="messages.php" class="nav-link">
        <i class="fas fa-envelope"></i> Messages
        <?php if ($unreadCount > 0): ?>
            <span class="badge"><?= $unreadCount ?></span>
        <?php endif; ?>
    </a>
<?php endif; ?>
    </main>
    
  
    </div>
</div>
    
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Définition des éléments du DOM
        const modal = document.getElementById('messageModal');
        const closeBtn = document.querySelector('.close-modal');
        const messageBtns = document.querySelectorAll('.message-btn');
        const messageContainer = document.getElementById('messageContainer');
        const messageForm = document.getElementById('messageForm');
        const eventIdInput = document.getElementById('eventId');
        const receiverIdInput = document.getElementById('receiverId');
        const messageTextarea = document.getElementById('messageText');
        const submitButton = messageForm.querySelector('.send-message-btn');

        // Récupération de l'ID utilisateur via PHP pour le comparer en JS
        const currentUserId = <?= json_encode($_SESSION['user_id'] ?? null); ?>;

        // Fonction pour charger et afficher les messages
        const loadMessages = (eventId, receiverId) => {
            messageContainer.innerHTML = '<p style="text-align: center; color: #999;">Chargement des messages...</p>';
            
            const formData = new FormData();
            formData.append('event_id', eventId);
            formData.append('receiver_id', receiverId);
            
            fetch('get_messages.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    messageContainer.innerHTML = ''; // Vider avant d'ajouter
                    if (data.messages.length > 0) {
                        data.messages.forEach(msg => {
                            const messageDiv = document.createElement('div');
                            messageDiv.className = `message ${msg.sender_id == currentUserId ? 'my-message' : 'other-message'}`;
                            messageDiv.innerHTML = `
                                <p><strong>${msg.sender_id == currentUserId ? 'Vous' : msg.sender_name}</strong>: ${msg.message_text}</p>
                                <span>${msg.sent_at}</span>
                            `;
                            messageContainer.appendChild(messageDiv);
                        });
                    } else {
                        messageContainer.innerHTML = '<p style="text-align: center; color: #999;">Pas encore de messages. Soyez le premier à interagir !</p>';
                    }
                    messageContainer.scrollTop = messageContainer.scrollHeight;
                } else {
                    messageContainer.innerHTML = `<p style="text-align: center; color: red;">${data.message}</p>`;
                }
            })
            .catch(error => {
                console.error('Erreur de chargement des messages:', error);
                messageContainer.innerHTML = '<p style="text-align: center; color: red;">Erreur lors du chargement de la conversation.</p>';
            });
        };

        // Événement pour ouvrir la modal de messagerie
        messageBtns.forEach(button => {
            button.addEventListener('click', function() {
                const eventId = this.getAttribute('data-event-id');
                const receiverId = this.getAttribute('data-receiver-id');
                const eventTitle = this.getAttribute('data-event-title');
                
                document.getElementById('modalTitle').textContent = `Discussion pour l'événement : ${eventTitle}`;
                eventIdInput.value = eventId;
                receiverIdInput.value = receiverId;
                
                loadMessages(eventId, receiverId);
                modal.style.display = 'block';
            });
        });
        
        // Fermer la modal
        closeBtn.addEventListener('click', function() {
            modal.style.display = 'none';
        });
        
        // Fermer la modal en cliquant à l'extérieur
        window.addEventListener('click', function(event) {
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        });
        
        // Gérer la soumission du formulaire de message
        messageForm.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const messageText = messageTextarea.value.trim();
            if (messageText === '') {
                alert('Le message ne peut pas être vide.');
                return;
            }

            const formData = new FormData(this);
            const originalButtonText = submitButton.textContent;
            submitButton.textContent = 'Envoi...';
            submitButton.disabled = true;

            fetch('send_message.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Ajouter le nouveau message directement
                    const messageDiv = document.createElement('div');
                    messageDiv.className = `message my-message`;
                    messageDiv.innerHTML = `
                        <p><strong>Vous</strong>: ${messageTextarea.value}</p>
                        <span>${new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}</span>
                    `;
                    messageContainer.appendChild(messageDiv);
                    messageTextarea.value = '';
                    messageContainer.scrollTop = messageContainer.scrollHeight;
                } else {
                    alert('Erreur: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Erreur:', error);
                alert('Erreur lors de l\'envoi du message.');
            })
            .finally(() => {
                submitButton.textContent = originalButtonText;
                submitButton.disabled = false;
            });
        });
    });
</script>
</script>
</body>
</html>