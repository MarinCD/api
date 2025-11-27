<?php
require_once '../Configuration/dbconnect.php';
require_once '../email/sendemail.php';

// CORS headers
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: http://localhost:3000");
header('Access-Control-Allow-Methods: GET, POST, OPTIONS'); 
header('Access-Control-Allow-Headers: Content-Type, Authorization'); 
header('Access-Control-Allow-Credentials: true'); 

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["error" => "Méthode HTTP non autorisée."]);
    exit;
}

// --- Récupérer les données du FormData ---
$idTicket = $_POST['idTicket'] ?? null;
$statusId = $_POST['status'] ?? null;
$priority = $_POST['priority'] ?? null;

if (!$idTicket || !$statusId || !$priority) {
    http_response_code(400);
    echo json_encode(["error" => "Tous les champs idTicket, status et priority sont requis."]);
    exit;
}

// --- Gérer les fichiers uploadés ---
$uploadedFiles = [];
if (!empty($_FILES['attachments']['name'][0])) {
    $uploadDir = __DIR__ . '/uploads/';
    if (!file_exists($uploadDir)) mkdir($uploadDir, 0755, true);

    foreach ($_FILES['attachments']['name'] as $key => $name) {
        $tmpName = $_FILES['attachments']['tmp_name'][$key];
        $uniqueName = time() . '_' . basename($name);
        $destination = $uploadDir . $uniqueName;

        if (move_uploaded_file($tmpName, $destination)) {
            $uploadedFiles[] = $uniqueName;

            // --- Insérer le fichier dans ticket_files ---
            $stmtFile = $pdo->prepare("INSERT INTO ticket_files (ticket_id, file_name) VALUES (:ticket_id, :file_name)");
            $stmtFile->execute([
                'ticket_id' => $idTicket,
                'file_name' => $uniqueName
            ]);
        } else {
            http_response_code(500);
            echo json_encode(["error" => "Erreur lors de l'upload du fichier $name"]);
            exit;
        }
    }
}

// --- Récupérer le ticket existant pour info email ---
$stmt = $pdo->prepare("SELECT t.titreTicket, u.email FROM tickets t JOIN users u ON t.user = u.idUtilisateur WHERE t.idTicket = :idTicket");
$stmt->execute(['idTicket' => $idTicket]);
$ticket = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$ticket) {
    http_response_code(404);
    echo json_encode(["error" => "Ticket non trouvé"]);
    exit;
}

// --- Mise à jour du ticket (status + priorité + update date) ---
try {
    $stmt = $pdo->prepare("
        UPDATE tickets 
        SET idStatus = :idStatus, Priorite = :Priorite, UpdateDate = NOW()
        WHERE idTicket = :idTicket
    ");
    $stmt->execute([
        'idStatus' => $statusId,
        'Priorite' => $priority,
        'idTicket' => $idTicket
    ]);

    // --- Récupérer le libellé du statut pour email ---
    $stmt2 = $pdo->prepare("SELECT libelleStatus FROM status WHERE idStatus = :statusId");
    $stmt2->execute(['statusId' => $statusId]);
    $libelleStatus = $stmt2->fetchColumn();

    // --- Envoi de l'email ---
    $emailResult = sendTicketNotificationEmail(
        $ticket['email'],
        $ticket['titreTicket'],
        $idTicket,
        'update',
        $libelleStatus,
        $priority
    );

    http_response_code(200);
    echo json_encode([
        "success" => true,
        "message" => "Ticket mis à jour avec succès",
        "emailSent" => $emailResult['emailSent'] ?? false,
        "uploadedFiles" => $uploadedFiles
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["error" => "Erreur lors de la mise à jour du ticket: " . $e->getMessage()]);
}
?>
