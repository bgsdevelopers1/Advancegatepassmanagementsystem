<?php
function countrecords($tablename)
{
	include("countervalidate.php");
	$safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $tablename);
	$sql = "SELECT COUNT(*) AS cnt FROM `{$safeTable}`";

	if($result = db_query($sql, $con)){
		$row = db_fetch_assoc($result);
		$rowcount = isset($row['cnt']) ? intval($row['cnt']) : 0;
		printf("%d", $rowcount);
	}
}

function customquery($table, $queryitem)
{
	include("countervalidate.php");
	$safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
	$safeItem = db_escape($queryitem, $con);
	$sql = "SELECT COUNT(*) AS cnt FROM `{$safeTable}` WHERE status='{$safeItem}'";

	if($result = db_query($sql, $con)){
		$row = db_fetch_assoc($result);
		$rowcount = isset($row['cnt']) ? intval($row['cnt']) : 0;
		printf("%d", $rowcount);
	}
}
?>
