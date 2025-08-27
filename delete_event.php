<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Non authentifié']);
    exit();
}

require_once 'bd.php';

header('Content-Type: application/json');

// Vérifier que la requête est de type POST et qu'un event_id est fourni
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['event_id'])) {
    $event_id = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);
    $user_id = $_SESSION['user_id'];
    
    // Valider l'ID de l'événement
    if (!$event_id || $event_id <= 0) {
        echo json_encode(['success' => false, 'error' => "ID d'événement invalide."]);
        exit();
    }
    
    // Vérifier que l'utilisateur est bien le propriétaire de l'événement
    $stmt = $pdo->prepare("SELECT * FROM events WHERE id = ? AND user_id = ?");
    $stmt->execute([$event_id, $user_id]);
    $event = $stmt->fetch();
    
    if ($event) {
        try {
            // Commencer une transaction
            $pdo->beginTransaction();
            
            // Supprimer d'abord les participations liées à cet événement
            $stmt = $pdo->prepare("DELETE FROM participants WHERE event_id = ?");
            $stmt->execute([$event_id]);
            
            // Puis supprimer l'événement
            $stmt = $pdo->prepare("DELETE FROM events WHERE id = ?");
            $stmt->execute([$event_id]);
            
            // Valider la transaction
            $pdo->commit();
            
            echo json_encode(['success' => true, 'message' => "Événement supprimé avec succès!"]);
            exit();
            
        } catch (Exception $e) {
            // Annuler la transaction en cas d'erreur
            $pdo->rollBack();
            echo json_encode(['success' => false, 'error' => "Erreur lors de la suppression: " . $e->getMessage()]);
            exit();
        }
    } else {
        echo json_encode(['success' => false, 'error' => "Événement non trouvé ou vous n'avez pas les droits pour le supprimer."]);
        exit();
    }
} else {
    echo json_encode(['success' => false, 'error' => "Requête invalide."]);
    exit();
}
?>