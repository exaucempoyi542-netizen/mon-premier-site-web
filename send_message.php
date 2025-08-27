<?php
session_start();
require_once 'bd.php'; // Assurez-vous que ce fichier contient la connexion à votre base de données ($pdo)

header('Content-Type: application/json');

$response = [
    'success' => false,
    'message' => 'Une erreur est survenue lors de l\'envoi du message.'
];

// 1. Vérifiez si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    $response['message'] = 'Vous devez être connecté pour envoyer un message.';
    echo json_encode($response);
    exit;
}

// 2. Vérifiez que toutes les données nécessaires sont présentes
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['event_id'], $_POST['receiver_id'], $_POST['message_text'])) {
    $response['message'] = 'Requête invalide.';
    echo json_encode($response);
    exit;
}

// 3. Assainissez et validez les données
$senderId = (int)$_SESSION['user_id'];
$eventId = (int)$_POST['event_id'];
$receiverId = (int)$_POST['receiver_id'];
$messageText = trim($_POST['message_text']); // Le nom du champ POST est correct
$currentTime = date('Y-m-d H:i:s');

if (empty($messageText)) {
    $response['message'] = 'Le message ne peut pas être vide.';
    echo json_encode($response);
    exit;
}

if ($senderId === $receiverId) {
    $response['message'] = 'Vous ne pouvez pas vous envoyer de message à vous-même.';
    echo json_encode($response);
    exit;
}

try {
    // 4. Insérez le message dans la base de données
    // Utilisation de la colonne 'message' et 'is_read'
    $stmt = $pdo->prepare("INSERT INTO messages (event_id, sender_id, receiver_id, message, sent_at, is_read) VALUES (:eventId, :senderId, :receiverId, :message, :sentAt, :isRead)");
    $stmt->execute([
        ':eventId' => $eventId,
        ':senderId' => $senderId,
        ':receiverId' => $receiverId,
        ':message' => $messageText,
        ':sentAt' => $currentTime,
        ':isRead' => 0 // 0 par défaut pour un nouveau message non lu
    ]);

    if ($stmt->rowCount() > 0) {
        $response['success'] = true;
        $response['message'] = 'Message envoyé avec succès.';
    } else {
        $response['message'] = 'Échec de l\'envoi du message.';
    }

} catch (PDOException $e) {
    error_log("Erreur lors de l'envoi du message: " . $e->getMessage());
    $response['message'] = 'Une erreur est survenue lors de l\'envoi du message.';
}

echo json_encode($response);
exit;
?>