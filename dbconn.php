<?php
	$host = "localhost:3308";
	$user = "root";
	$pass = "";
	$db = "financialaidsystem-new";
	$charset = "utf8mb4";

	$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
	$attributes = [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_EMULATE_PREPARES => false,
	];

	try{
		$pdo = new PDO($dsn, $user, $pass, $attributes);
	}
	catch(PDOException $e){
		error_log('Database connection failed: ' . $e->getMessage());
		http_response_code(500);
		exit('A database connection error occurred. Please try again later.');
	}
?>