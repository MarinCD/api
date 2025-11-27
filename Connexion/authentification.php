<?php
// ============================
// ⚙️ Configuration des cookies de session
// ============================
session_set_cookie_params([
    'lifetime' => 3600,   // 1h
    'path' => '/',
    'domain' => 'localhost', // important pour cohérence
    'secure' => false,     // ❌ false car tu es en HTTP
    'httponly' => true,    // empêche l'accès JS
    'samesite' => 'Lax'    // Lax fonctionne mieux en local (None + secure sinon)
]);

session_start(); // Démarrer la session

// ============================
// 🌐 Gestion CORS
// ============================
header('Content-Type: application/json');

// ⚠️ Correspond exactement à ton front
header("Access-Control-Allow-Origin: http://localhost:3000");

header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');

// ✅ Gérer la requête preflight (OPTIONS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ============================
// 🧩 Connexion à la base de données
// ============================
require_once '../Configuration/dbconnect.php';

// ============================
// 🧠 Vérification du type de requête
// ============================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Méthode non autorisée"]);
    exit;
}

// ============================
// 📦 Lecture et validation des données
// ============================
$data = json_decode(file_get_contents("php://input"), true);

if (empty($data['username']) || empty($data['password'])) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Nom d'utilisateur et mot de passe requis"]);
    exit;
}

$username = htmlspecialchars($data['username'], ENT_QUOTES, 'UTF-8');
$password = htmlspecialchars($data['password'], ENT_QUOTES, 'UTF-8');

// ============================
// 🔍 Authentification
// ============================
try {
    $sql = "SELECT idUtilisateur, Login, idRole, email, organization_id, password 
            FROM users WHERE Login = :username";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':username', $username, PDO::PARAM_STR);
    $stmt->execute();

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && $password === $user['password']) {  // ⚠️ à remplacer par password_verify() plus tard

        $rolesAutorises = [1, 2, 3];
        if (in_array($user['idRole'], $rolesAutorises)) {

            // ✅ Stockage session
            $_SESSION['user'] = [
                'id' => $user['idUtilisateur'],
                'username' => $user['Login'],
                'role' => $user['idRole'],
                'email' => $user['email'],
                'organization_id' => $user['organization_id']
            ];

            session_regenerate_id(true);

            http_response_code(200);
            echo json_encode([
                "success" => true,
                "message" => "Connexion réussie",
                "user" => $_SESSION['user']
            ]);

        } else {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Rôle non autorisé"]);
        }

    } else {
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Identifiants incorrects"]);
    }

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Erreur interne du serveur",
        "error" => $e->getMessage()
    ]);
}
?>
