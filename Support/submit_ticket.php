<?php
require_once '../Configuration/dbconnect.php';
require_once '../email/sendemail.php'; // Fonction sendTicketNotificationEmail()

// =============================
// 🔧 Configuration CORS
// =============================
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: http://localhost:3000");
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS'); 
header('Access-Control-Allow-Headers: Content-Type, Authorization'); 
header('Access-Control-Allow-Credentials: true'); 

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// =============================
// ✅ Vérification de la méthode
// =============================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["error" => "Méthode HTTP non autorisée."]);
    exit;
}

// =============================
// 🧾 Lecture des données envoyées
// =============================
// ⚠️ Ce script attend un FormData (multipart/form-data) et non un JSON pur
$category = $_POST['category'] ?? null;
$priority = $_POST['priority'] ?? null;
$title = $_POST['title'] ?? null;
$description = $_POST['description'] ?? null;
$userId = $_POST['userid'] ?? null;

if (!$category || !$priority || !$userId || !$title || !$description) {
    http_response_code(400);
    echo json_encode(["error" => "Tous les champs sont requis."]);
    exit;
}

// =============================
// 👤 Récupération des informations utilisateur
// =============================
$stmt = $pdo->prepare("SELECT email FROM users WHERE idUtilisateur = ?");
$stmt->execute([$userId]);
$recipientEmail = $stmt->fetchColumn();

if (!$recipientEmail) {
    http_response_code(400);
    echo json_encode(["error" => "Utilisateur introuvable ou email non défini."]);
    exit;
}

// =============================
// 🎫 Vérification de la catégorie
// =============================
$stmt = $pdo->prepare("SELECT idCategorie FROM categorieTickets WHERE libelleCategorie = ?");
$stmt->execute([$category]);
$idCategorie = $stmt->fetchColumn();

if (!$idCategorie) {
    http_response_code(400);
    echo json_encode(["error" => "Catégorie invalide."]);
    exit;
}

// =============================
// 🗄️ Insertion du ticket
// =============================
try {
    $stmt = $pdo->prepare("INSERT INTO tickets (titreTicket, descriptionTicket, idCategorie, user, Priorite) 
                           VALUES (:titreTicket, :descriptionTicket, :idCategorie, :user, :Priorite)");
    $stmt->execute([
        'titreTicket' => $title,
        'descriptionTicket' => $description,
        'idCategorie' => $idCategorie,
        'user' => $userId,
        'Priorite' => $priority
    ]);

    $ticketId = $pdo->lastInsertId();

    // =============================
    // 📸 Gestion des fichiers joints
    // =============================
    $uploadDir = __DIR__ . '/uploads/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $savedFiles = [];

    if (!empty($_FILES['attachments']['name'][0])) {
        foreach ($_FILES['attachments']['tmp_name'] as $key => $tmpName) {
            $originalName = basename($_FILES['attachments']['name'][$key]);
            $newName = time() . '_' . preg_replace('/\s+/', '_', $originalName);
            $targetFile = $uploadDir . $newName;

            // Vérifie et déplace le fichier uploadé
            if (move_uploaded_file($tmpName, $targetFile)) {
                $savedFiles[] = $newName;

                // Enregistre le nom du fichier dans la table ticket_files
                $stmtFile = $pdo->prepare("INSERT INTO ticket_files (ticket_id, file_name) VALUES (?, ?)");
                $stmtFile->execute([$ticketId, $newName]);
            }
        }
    }

    // =============================
    // ✉️ Envoi d’email de notification
    // =============================
    $emailResult = sendTicketNotificationEmail($recipientEmail, $title, $ticketId, 'creation', $description);

    // =============================
    // ✅ Réponse finale
    // =============================
    echo json_encode([
        "success" => true,
        "message" => "Ticket créé avec succès.",
        "ticket_id" => $ticketId,
        "files" => $savedFiles,
        "emailSent" => $emailResult['emailSent'] ?? true
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["error" => "Erreur serveur : " . $e->getMessage()]);
}
?>
