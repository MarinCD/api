<?php
require_once '../Configuration/dbconnect.php';

// Fonction générique pour compter les OS contenant un mot-clé donné
function get_os_count($keyword) {
    global $pdo;

    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM hardware WHERE OSNAME LIKE ?");
        $stmt->execute(["%$keyword%"]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)$result['total'];
    } catch (Exception $e) {
        return 0;
    }
}

function get_recent_tickets($limit = 20) {
    global $pdo;

    try {
        $sql = "
            SELECT 
                t.idTicket,
                t.titreTicket,
                t.descriptionTicket,
                t.Priorite,
                t.createDate,
                t.UpdateDate,
                s.libellestatus AS status,
                c.libelleCategorie AS categorie,
                u.Login AS auteur,
                a.Login AS assigne
            FROM tickets t
            JOIN status s ON t.idstatus = s.idstatus
            JOIN categorieTickets c ON t.idCategorie = c.idCategorie
            JOIN users u ON t.user = u.idUtilisateur
            LEFT JOIN users a ON t.assigned_to = a.idUtilisateur
            WHERE t.organization_id = u.organization_id
            ORDER BY t.UpdateDate DESC
            LIMIT :limit
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
        $stmt->execute();

        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Ajouter le nombre de commentaires
        foreach ($tickets as &$ticket) {
            $stmt2 = $pdo->prepare("SELECT COUNT(*) as total FROM ticketReponse WHERE idTicket = ?");
            $stmt2->execute([$ticket['idTicket']]);
            $ticket['nbCommentaires'] = (int)$stmt2->fetchColumn();
        }

        return $tickets;
    } catch (Exception $e) {
        return [];
    }
}




function get_recent_activities($limit = 50) {
    global $pdo;

    try {
        $sql = "
            SELECT 
                va.idTicket,
                va.user,
                va.action,
                va.dateAction,
                t.organization_id
            FROM vue_activites va
            JOIN tickets t ON va.idTicket = t.idTicket
            JOIN users u ON t.user = u.idUtilisateur
            WHERE t.organization_id = u.organization_id
            ORDER BY va.dateAction DESC
            LIMIT :limit
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

function get_returned_hardware_per_month() {
    global $pdo;

    try {
        // Requête pour obtenir le nombre de PC ayant un retour par mois
        $stmt = $pdo->prepare("
            SELECT 
                MONTH(LASTCOME) AS month,
                COUNT(*) AS total_returns
            FROM 
                hardware
            WHERE 
                LASTCOME IS NOT NULL
                AND YEAR(LASTCOME) = YEAR(CURRENT_DATE)
            GROUP BY 
                MONTH(LASTCOME)
            ORDER BY 
                MONTH(LASTCOME);
        ");
        $stmt->execute();
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Créer un tableau avec tous les mois de l'année, initialisés à 0
        $months = [
            'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
            'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'
        ];

        $returns_per_month = array_fill(0, 12, 0);

        foreach ($result as $row) {
            $returns_per_month[$row['month'] - 1] = $row['total_returns'];
        }

        return array_map(function($month, $returns) {
            return ['month' => $month, 'total_returns' => $returns];
        }, $months, $returns_per_month);

    } catch (Exception $e) {
        return [];
    }
}

// En-têtes CORS et JSON
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: http://localhost:3000");
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');


// Méthode HTTP autorisée : GET uniquement
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stats = [
            'windows' => get_os_count('Windows'),
            'unix'    => get_os_count('unix'),
            'android' => get_os_count('android'),
            'macos'   => get_os_count('macos'),
            'monthly_stats' => get_returned_hardware_per_month(),
            'recent_activities' => get_recent_activities(50),
            'recent_tickets' => get_recent_tickets(20)

        ];

        echo json_encode([
            'success' => true,
            'data' => $stats
        ]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Erreur serveur : ' . $e->getMessage()
        ]);
    }
} else {
    http_response_code(405);
    echo json_encode([
        'error' => 'Méthode HTTP non autorisée.'
    ]);
}
?>
