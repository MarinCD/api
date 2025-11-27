<?php
require_once '../Configuration/dbconnect.php';

// Fonction générique pour exécuter une requête et retourner tous les résultats
function fetch_all($query, $params = []) {
    global $pdo;
    try {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

// Temps moyen de réponse par jour de la semaine
function get_avg_response_time_per_day($organization_id) {
    global $pdo;

    $query = "
    SET lc_time_names = 'en_US';
    ";

    // Exécution SET lc_time_names
    $pdo->exec($query);

    $query = "
    SELECT 
        d.Jour AS JourSemaine,
        ROUND(COALESCE(AVG(TIMESTAMPDIFF(MINUTE, t.CreateDate, r.FirstResponse)/60), 0), 2) AS AverageResponseTime_Hours
    FROM (
        SELECT 'Monday' AS Jour
        UNION SELECT 'Tuesday'
        UNION SELECT 'Wednesday'
        UNION SELECT 'Thursday'
        UNION SELECT 'Friday'
        UNION SELECT 'Saturday'
        UNION SELECT 'Sunday'
    ) d
    LEFT JOIN tickets t
        ON DAYNAME(t.CreateDate) = d.Jour
       AND YEARWEEK(t.CreateDate, 1) = YEARWEEK(NOW(), 1)
       AND t.organization_id = :org_id
    LEFT JOIN (
        SELECT idTicket, MIN(DatePublication) AS FirstResponse
        FROM ticketReponse
        GROUP BY idTicket
    ) r ON t.idTicket = r.idTicket
    GROUP BY d.Jour
    ORDER BY FIELD(d.Jour, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday');
    ";

    return fetch_all($query, ['org_id' => $organization_id]);
}

// En-têtes CORS et JSON
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: http://localhost:3000");
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Traitement de la requête GET
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Récupérer éventuellement l'id de l'organisation depuis GET
    $organization_id = isset($_GET['organization_id']) ? intval($_GET['organization_id']) : 4;

    try {
        $response_times = get_avg_response_time_per_day($organization_id);

        echo json_encode([
            'success' => true,
            'data'    => $response_times
        ]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error'   => 'Erreur serveur : ' . $e->getMessage()
        ]);
    }
} else {
    http_response_code(405);
    echo json_encode([
        'error' => 'Méthode HTTP non autorisée.'
    ]);
}
