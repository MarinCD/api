<?php
require_once '../Configuration/dbconnect.php';

// Fonction générique pour exécuter une requête et retourner une valeur unique
function fetch_single_value($query, $params = []) {
    global $pdo;
    try {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return array_values($result)[0]; // Récupère la première valeur
    } catch (Exception $e) {
        return null;
    }
}

// Tickets par mois
function get_tickets_per_month() {
    global $pdo;

    try {
        $stmt = $pdo->prepare("
            SELECT MONTH(t.createDate) AS month, COUNT(*) AS total_tickets
            FROM tickets t
            JOIN users u ON t.user = u.idUtilisateur
            WHERE YEAR(t.createDate) = YEAR(CURRENT_DATE)
              AND t.organization_id = u.organization_id
            GROUP BY MONTH(t.createDate)
            ORDER BY MONTH(t.createDate)
        ");
        $stmt->execute();
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $months = [
            'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
            'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'
        ];
        $tickets_per_month = array_fill(0, 12, 0);

        foreach ($result as $row) {
            $tickets_per_month[$row['month'] - 1] = $row['total_tickets'];
        }

        return array_map(function($month, $tickets) {
            return ['month' => $month, 'total_tickets' => $tickets];
        }, $months, $tickets_per_month);
    } catch (Exception $e) {
        return [];
    }
}

// Taux de clôture (%)
function get_closure_rate_percent() {
    global $pdo;

    try {
        $stmt = $pdo->prepare("
            SELECT ROUND(
                (SELECT COUNT(*) 
                 FROM tickets t
                 JOIN users u ON t.user = u.idUtilisateur
                 WHERE t.idstatus = 2 AND t.organization_id = u.organization_id
                ) * 100.0 / COUNT(*), 0
            ) AS closure_rate_percent
            FROM tickets t
            JOIN users u ON t.user = u.idUtilisateur
            WHERE t.organization_id = u.organization_id
        ");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['closure_rate_percent'];
    } catch (Exception $e) {
        return 0;
    }
}

// Temps moyen de résolution
function get_avg_resolution_time_hours() {
    global $pdo;

    try {
        $stmt = $pdo->prepare("
            SELECT AVG(TIMESTAMPDIFF(HOUR, t.createDate, t.UpdateDate)) AS avg_resolution_time_hours
            FROM tickets t
            JOIN users u ON t.user = u.idUtilisateur
            WHERE t.idstatus = 2 AND t.organization_id = u.organization_id
        ");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $hours = $result['avg_resolution_time_hours'];

        if ($hours === null) return 'N/A';
        if ($hours > 24) {
            $days = round($hours / 24, 1);
            return "{$days} j";
        } else {
            return round($hours, 1) . ' h';
        }
    } catch (Exception $e) {
        return 'N/A';
    }
}

// Tickets en cours
function get_tickets_in_progress_count() {
    return fetch_single_value("
        SELECT COUNT(*) AS in_progress_count
        FROM tickets t
        JOIN users u ON t.user = u.idUtilisateur
        WHERE t.idstatus != 2 AND t.organization_id = u.organization_id
    ");
}

// Total tickets
function get_total_tickets() {
    return fetch_single_value("
        SELECT COUNT(*) AS total
        FROM tickets t
        JOIN users u ON t.user = u.idUtilisateur
        WHERE t.organization_id = u.organization_id
    ");
}

// Tickets du mois en cours
function get_monthly_tickets() {
    return fetch_single_value("
        SELECT COUNT(*)
        FROM tickets t
        JOIN users u ON t.user = u.idUtilisateur
        WHERE MONTH(t.createDate) = MONTH(CURRENT_DATE())
          AND YEAR(t.createDate) = YEAR(CURRENT_DATE())
          AND t.organization_id = u.organization_id
    ");
}

// Tickets résolus
function get_resolved_tickets() {
    return fetch_single_value("
        SELECT COUNT(*)
        FROM tickets t
        JOIN users u ON t.user = u.idUtilisateur
        WHERE t.idstatus = 2 AND t.organization_id = u.organization_id
    ");
}

// Tickets résolus aujourd'hui
function get_resolved_today() {
    return fetch_single_value("
        SELECT COUNT(*)
        FROM tickets t
        JOIN users u ON t.user = u.idUtilisateur
        WHERE t.idstatus = 2
          AND DATE(t.UpdateDate) = CURRENT_DATE()
          AND t.organization_id = u.organization_id
    ");
}

// Tickets stagnants (>48h)
function get_stale_tickets() {
    return fetch_single_value("
        SELECT COUNT(*)
        FROM tickets t
        JOIN users u ON t.user = u.idUtilisateur
        WHERE t.idstatus != 2
          AND TIMESTAMPDIFF(HOUR, t.UpdateDate, NOW()) > 48
          AND t.organization_id = u.organization_id
    ");
}

// En-têtes CORS et JSON
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: http://localhost:3000");
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');


// Traitement de la requête GET
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stats = [
            'closure_rate_percent'      => get_closure_rate_percent(),
            'avg_resolution_time_hours' => get_avg_resolution_time_hours(),
            'tickets_in_progress_count' => get_tickets_in_progress_count(),
            'total_tickets'             => get_total_tickets(),
            'monthly_tickets'           => get_monthly_tickets(),
            'resolved_tickets'          => get_resolved_tickets(),
            'resolved_today'            => get_resolved_today(),
            'stale_tickets'             => get_stale_tickets(),
            'tickets_per_month'         => get_tickets_per_month(),
        ];

        echo json_encode([
            'success' => true,
            'data'    => $stats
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
