<?php
	if(!function_exists('db_connect')){
		include_once(__DIR__ . '/db.php');
	}
	if(!isset($dbServer)){
		include_once(__DIR__ . '/config.php');
	}

	$con = db_link();
	if(!$con){
		$con = db_connect($dbServer, $dbUsername, $dbPassword, $dbDatabase);
	}
	if(!$con){
		echo "Failed to connect to database: " . db_error($con, true);
	}
?>
