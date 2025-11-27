<?php
require_once '../Configuration/dbconnect.php';
session_start(); // Pour récupérer idOrganisation de l'utilisateur

$frontend = "http://localhost:3000"; // l'URL exacte de ton front
header("Access-Control-Allow-Origin: $frontend");
header("Access-Control-Allow-Credentials: true");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");



$organization_id = $_SESSION['user']['organization_id'] ?? null;
if (!$organization_id) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Non autorisé']);
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT idPriority, COUNT(*) AS total
        FROM tickets t
        JOIN users u ON t.user = u.idUtilisateur
        WHERE t.organization_id = :orgId
        GROUP BY idPriority
    ");
    $stmt->execute(['orgId' => $organization_id]);
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Initialiser toutes les priorités à 0
    $priorities = [
        'Faible' => 0,
        'Moyenne' => 0,
        'Élevée' => 0
    ];

    // Mapper les résultats selon idPriority
    foreach ($result as $row) {
        switch ($row['idPriority']) {
            case 1:
                $priorities['Élevée'] = (int)$row['total'];
                break;
            case 2:
                $priorities['Moyenne'] = (int)$row['total'];
                break;
            case 3:
                $priorities['Faible'] = (int)$row['total'];
                break;
        }
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'labels' => array_keys($priorities),
            'counts' => array_values($priorities)
        ]
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur']);
}
