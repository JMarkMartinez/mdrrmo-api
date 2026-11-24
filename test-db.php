<?php
require_once __DIR__ . '/src/db_connection.php';
header('Content-Type: text/plain');
echo "Connected. PostGIS version: " . $pdo->query('SELECT PostGIS_Version()')->fetchColumn();