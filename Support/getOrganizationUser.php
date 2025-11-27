<?php
session_start();

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: http://localhost:3000");
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');

require_once '../Configuration/dbconnect.php';

if (!isset($_SESSION['user']['organization_id'])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Non authentifié"]);
    exit;
}

$orgId = $_SESSION['user']['organization_id'];

try {
    $stmt = $pdo->prepare("SELECT id AS organization_id, uuid AS organization_uuid, name AS organization_name, created_at, updated_at FROM organizations WHERE id = :id");
    $stmt->execute(['id' => $orgId]);
    $org = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($org) {
        echo json_encode(["success" => true, "organization" => $org]);
    } else {
        echo json_encode(["success" => false, "message" => "Organisation introuvable"]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Erreur serveur", "error" => $e->getMessage()]);
}
