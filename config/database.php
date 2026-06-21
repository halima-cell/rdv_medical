<?php
// config/database.php
define('DB_HOST',    'localhost');
define('DB_NAME',    'rdv_medical');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset='.DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            error_log('DB Error: ' . $e->getMessage());
            http_response_code(503);
            die('
<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">
<title>Erreur de connexion</title>
<style>body{font-family:sans-serif;text-align:center;padding:80px;background:#f8fafc;}
h2{color:#c00;}p{color:#666;font-size:.9rem;}</style></head>
<body><h2>⚠️ Service temporairement indisponible</h2>
<p>Impossible de se connecter à la base de données.<br>
Vérifiez que MySQL est démarré et que <code>config/database.php</code> est correctement configuré.</p>
</body></html>');
        }
    }
    return $pdo;
}
