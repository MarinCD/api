<?php
require_once '../Configuration/dbconnect.php';

// Headers CORS
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: http://localhost:3000");
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["error" => "Méthode HTTP non autorisée."]);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['idTicket'], $input['fileName'])) {
    http_response_code(400);
    echo json_encode(["error" => "Tous les champs sont requis."]);
    exit;
}

$idTicket = $input['idTicket'];
$fileName = $input['fileName'];

// 1️⃣ Supprimer le fichier physique
$filePath = __DIR__ . "/uploads/" . basename($fileName);
if (file_exists($filePath)) {
    unlink($filePath);
}

// 2️⃣ Supprimer l'entrée dans la base de données
$stmt = $pdo->prepare("DELETE FROM ticket_files WHERE ticket_id = ? AND file_name = ?");
$stmt->execute([$idTicket, $fileName]);

echo json_encode(["success" => true, "message" => "Fichier supprimé avec succès."]);
