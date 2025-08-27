<?php
session_start();
require_once 'bd.php';

header('Content-Type: application/json');

$response = [
    'success' => false,
    'message' => 'Erreur lors du chargement des messages.',
    'messages' => []
];

if (!isset($_SESSION['user_id']) || !isset($_POST['event_id'])) {
    $response['message'] = 'Requête invalide ou utilisateur non connecté.';
    echo json_encode($response);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$eventId = (int)$_POST['event_id'];

try {
    // Récupérez les messages pour l'événement et l'utilisateur courant
    $stmt = $pdo->prepare("
        SELECT
            m.message,
            m.sent_at,
            m.sender_id,
            u.username AS sender_name
        FROM
            messages m
        JOIN
            users u ON m.sender_id = u.id
        WHERE
            m.event_id = :eventId AND (m.sender_id = :userId OR m.receiver_id = :userId)
        ORDER BY
            m.sent_at ASC
    ");
    $stmt->execute([
        ':eventId' => $eventId,
        ':userId' => $userId
    ]);

    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $response['success'] = true;
    $response['message'] = 'Messages chargés avec succès.';
    $response['messages'] = $messages;

} catch (PDOException $e) {
    error_log("Erreur de BDD lors du chargement des messages: " . $e->getMessage());
    $response['message'] = 'Erreur interne du serveur.';
}

echo json_encode($response);
exit;
?>