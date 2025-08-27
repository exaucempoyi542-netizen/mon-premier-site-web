<?php
session_start();
require_once 'bd.php';

if (empty($_SESSION['user_id'])) {
    die("Vous devez être connecté pour participer !");
}

if (!empty($_POST['event_id'])) {
    $event_id = (int)$_POST['event_id'];
    $user_id = (int)$_SESSION['user_id'];

    // Vérifier si l'utilisateur est déjà inscrit
    $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM participants WHERE event_id = ? AND user_id = ?");
    $stmtCheck->execute([$event_id, $user_id]);
    if ($stmtCheck->fetchColumn() > 0) {
        header("Location: index.php?message=already_registered");
        exit;
    }

    // Ajouter la participation
    $stmt = $pdo->prepare("INSERT INTO participants(event_id, user_id) VALUES(?, ?)");
    $stmt->execute([$event_id, $user_id]);

    header("Location: index.php?message=success");
    exit;
}
header("Location: index.php");
