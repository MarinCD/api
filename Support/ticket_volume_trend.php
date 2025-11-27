<?php
require_once '../Configuration/dbconnect.php';

// Fonction pour récupérer le volume de tickets par jour
function get_tickets_volume($startDate, $endDate, $idUser = null) {
    global $pdo;

    try {
        // Liste de toutes les dates dans l’intervalle
        $period = new DatePeriod(
            new DateTime($startDate),
            new DateInterval('P1D'),
            (new DateTime($endDate))->modify('+1 day')
        );
        $labels = [];
        foreach ($period as $dt) {
            $labels[] = $dt->format('Y-m-d');
        }

        // Préparer la requête
        if (!empty($idUser)) {
            $sql = "SELECT DATE(t.createDate) AS d, COUNT(*) AS c
                    FROM tickets t
                    INNER JOIN users u ON t.user = u.idUtilisateur
                    WHERE t.createDate BETWEEN :start AND :end
                      AND t.user = :idUser
                      AND t.organization_id = u.organization_id
                    GROUP BY DATE(t.createDate)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':start' => $startDate . ' 00:00:00',
                ':end'   => $endDate . ' 23:59:59',
                ':idUser'=> $idUser
            ]);
        } else {
            $sql = "SELECT DATE(t.createDate) AS d, COUNT(*) AS c
                    FROM tickets t
                    INNER JOIN users u ON t.user = u.idUtilisateur
                    WHERE t.createDate BETWEEN :start AND :end
                      AND t.organization_id = u.organization_id
                    GROUP BY DATE(t.createDate)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':start' => $startDate . ' 00:00:00',
                ':end'   => $endDate . ' 23:59:59'
            ]);
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Transformer en dictionnaire date => count
        $countByDate = [];
        foreach ($rows as $r) {
            $countByDate[$r['d']] = (int)$r['c'];
        }

        // Compléter les dates manquantes avec 0
        $data = [];
        foreach ($labels as $d) {
            $data[] = isset($countByDate[$d]) ? $countByDate[$d] : 0;
        }

        return [
            "start"  => $startDate,
            "end"    => $endDate,
            "labels" => $labels,
            "data"   => $data
        ];
    } catch (Exception $e) {
        return ["error" => "Une erreur est survenue : " . $e->getMessage()];
    }
}

// Définir les en-têtes CORS
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: http://localhost:3000");
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Identifier la méthode HTTP utilisée
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $start = isset($_GET['start']) ? $_GET['start'] : null;
    $end   = isset($_GET['end']) ? $_GET['end'] : null;
    $idUser = isset($_GET['idUser']) && !empty(trim($_GET['idUser'])) ? trim($_GET['idUser']) : null;

    // Valeurs par défaut (7 derniers jours)
    $now = new DateTime('now', new DateTimeZone('UTC'));
    $defaultEnd = $now->format('Y-m-d');
    $defaultStart = $now->modify('-6 days')->format('Y-m-d');

    $start = $start ?: $defaultStart;
    $end   = $end   ?: $defaultEnd;

    try {
        $result = get_tickets_volume($start, $end, $idUser);

        if (!isset($result['error'])) {
            echo json_encode(["success" => true, "stats" => $result]);
        } else {
            echo json_encode(["success" => false, "message" => $result['error']]);
        }
    } catch (Exception $e) {
        echo json_encode(["error" => "Une erreur inattendue est survenue : " . $e->getMessage()]);
    }
} else {
    http_response_code(405); // Méthode non autorisée
    echo json_encode(["error" => "Méthode HTTP non autorisée."]);
}
