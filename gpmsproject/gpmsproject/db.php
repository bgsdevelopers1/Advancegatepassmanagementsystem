<?php

	/*
		Cloudflare D1 database driver + legacy mysql/mysqli support.
		Set DATABASE to 'd1' (default when CF_ACCOUNT_ID / CF_D1_DATABASE_ID / CF_API_TOKEN are configured).
	*/
	if(!function_exists('get_magic_quotes_gpc')){
		function get_magic_quotes_gpc(){
			return false;
		}
	}

	if(!defined('PREPEND_PATH')) define('PREPEND_PATH', '');

	if(!function_exists('gpms_load_env')){
		function gpms_load_env(){
			static $loaded = false;
			if($loaded) return;
			$loaded = true;

			$candidates = array(
				__DIR__ . '/.env',
				dirname(__DIR__) . '/.env',
				dirname(dirname(__DIR__)) . '/.env'
			);
			foreach($candidates as $envFile){
				if(!is_file($envFile) || !is_readable($envFile)) continue;
				$lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
				if($lines === false) continue;
				foreach($lines as $line){
					$line = trim($line);
					if($line === '' || $line[0] === '#') continue;
					$pos = strpos($line, '=');
					if($pos === false) continue;
					$key = trim(substr($line, 0, $pos));
					$val = trim(substr($line, $pos + 1));
					if((strlen($val) >= 2) && (($val[0] === '"' && substr($val, -1) === '"') || ($val[0] === "'" && substr($val, -1) === "'"))){
						$val = substr($val, 1, -1);
					}
					if(getenv($key) === false && !isset($_ENV[$key])){
						putenv("$key=$val");
						$_ENV[$key] = $val;
					}
				}
				break;
			}
		}
	}
	gpms_load_env();

	if(!defined('DATABASE')){
		if(getenv('CF_D1_DATABASE_ID') || getenv('CF_API_TOKEN')){
			define('DATABASE', 'd1');
		}elseif(function_exists('mysqli_connect')){
			define('DATABASE', 'mysqli');
		}else{
			define('DATABASE', 'mysql');
		}
	}

	define('mysql_charset', 'latin1');

	if(!class_exists('D1Result')){
		class D1Result {
			public $rows = array();
			public $pos = 0;
			public $columns = array();

			public function __construct($rows = array()){
				$this->rows = is_array($rows) ? array_values($rows) : array();
				$this->pos = 0;
				if(count($this->rows) > 0 && is_array($this->rows[0])){
					$this->columns = array_keys($this->rows[0]);
				}
			}
		}
	}

	if(!class_exists('D1Connection')){
		class D1Connection {
			public $account_id = '';
			public $database_id = '';
			public $api_token = '';
			public $last_insert_id = 0;
			public $affected_rows = 0;
			public $last_errno = 0;
			public $last_error = '';
		}
	}

	function d1_last_connect_error($msg = NULL){
		static $err = '';
		if($msg !== NULL) $err = $msg;
		return $err;
	}

	function d1_split_args($str){
		$args = array();
		$curr = '';
		$depth = 0;
		$in_sq = false;
		$in_dq = false;
		$len = strlen($str);
		for($i = 0; $i < $len; $i++){
			$ch = $str[$i];
			$prev = ($i > 0) ? $str[$i - 1] : '';
			if($ch === "'" && !$in_dq && $prev !== '\\'){
				$in_sq = !$in_sq;
			}elseif($ch === '"' && !$in_sq && $prev !== '\\'){
				$in_dq = !$in_dq;
			}elseif(!$in_sq && !$in_dq){
				if($ch === '(') $depth++;
				elseif($ch === ')' && $depth > 0) $depth--;
				elseif($ch === ',' && $depth === 0){
					$args[] = trim($curr);
					$curr = '';
					continue;
				}
			}
			$curr .= $ch;
		}
		if(trim($curr) !== '' || count($args) > 0){
			$args[] = trim($curr);
		}
		return $args;
	}

	function d1_replace_func_calls($sql, $funcName, $callback){
		$pattern = '/\b' . preg_quote($funcName, '/') . '\s*\(/i';
		while(preg_match($pattern, $sql, $m, PREG_OFFSET_CAPTURE)){
			$start = $m[0][1];
			$openParen = $start + strlen($m[0][0]) - 1;
			$len = strlen($sql);
			$depth = 1;
			$in_sq = false;
			$in_dq = false;
			$end = -1;
			for($i = $openParen + 1; $i < $len; $i++){
				$ch = $sql[$i];
				$prev = ($i > 0) ? $sql[$i - 1] : '';
				if($ch === "'" && !$in_dq && $prev !== '\\'){
					$in_sq = !$in_sq;
				}elseif($ch === '"' && !$in_sq && $prev !== '\\'){
					$in_dq = !$in_dq;
				}elseif(!$in_sq && !$in_dq){
					if($ch === '(') $depth++;
					elseif($ch === ')'){
						$depth--;
						if($depth === 0){
							$end = $i;
							break;
						}
					}
				}
			}
			if($end === -1) break;
			$inner = substr($sql, $openParen + 1, $end - $openParen - 1);
			$args = d1_split_args($inner);
			$replacement = call_user_func($callback, $args);
			$sql = substr($sql, 0, $start) . $replacement . substr($sql, $end + 1);
		}
		return $sql;
	}

	function d1_translate_sql($sql){
		$sql = trim($sql);

		// Convert INSERT IGNORE INTO -> INSERT OR IGNORE INTO
		$sql = preg_replace('/\bINSERT\s+IGNORE\s+INTO\b/i', 'INSERT OR IGNORE INTO', $sql);

		// Convert ORDER BY RAND() -> ORDER BY RANDOM()
		$sql = preg_replace('/\bRAND\s*\(\s*\)/i', 'RANDOM()', $sql);

		// Convert NOW() / CURDATE() / UNIX_TIMESTAMP()
		$sql = preg_replace('/\bNOW\s*\(\s*\)/i', "datetime('now')", $sql);
		$sql = preg_replace('/\bCURDATE\s*\(\s*\)/i', "date('now')", $sql);
		$sql = preg_replace('/\bUNIX_TIMESTAMP\s*\(\s*\)/i', 'unixepoch()', $sql);

		// Convert LCASE / UCASE
		$sql = preg_replace('/\bLCASE\s*\(/i', 'LOWER(', $sql);
		$sql = preg_replace('/\bUCASE\s*\(/i', 'UPPER(', $sql);

		// Convert CHAR_LENGTH(x) -> LENGTH(COALESCE(x, ''))
		$sql = d1_replace_func_calls($sql, 'CHAR_LENGTH', function($args){
			$expr = isset($args[0]) ? $args[0] : "''";
			return "LENGTH(COALESCE({$expr}, ''))";
		});

		// Convert CONCAT_WS(sep, a, b, ...)
		$sql = d1_replace_func_calls($sql, 'CONCAT_WS', function($args){
			if(count($args) < 2) return "''";
			$sep = array_shift($args);
			$parts = array();
			foreach($args as $arg){
				$parts[] = "COALESCE({$arg}, '')";
			}
			if($sep === "''" || $sep === '""'){
				return '(' . implode(' || ', $parts) . ')';
			}
			$nonEmpty = array();
			foreach($args as $idx => $arg){
				$prefix = ($idx === 0) ? '' : $sep . ' || ';
				$nonEmpty[] = "(CASE WHEN COALESCE({$arg}, '') != '' THEN " . ($idx === 0 ? $arg : "''") . " ELSE '' END)";
			}
			// Join non-empty parts with separator
			$joined = array();
			foreach($args as $arg){
				$joined[] = "NULLIF(COALESCE({$arg}, ''), '')";
			}
			if(count($joined) === 1) return "COALESCE({$joined[0]}, '')";
			$expr = "COALESCE({$joined[0]}, '')";
			for($i = 1; $i < count($joined); $i++){
				$expr = "({$expr} || CASE WHEN ({$expr}) != '' AND {$joined[$i]} IS NOT NULL THEN {$sep} ELSE '' END || COALESCE({$joined[$i]}, ''))";
			}
			return $expr;
		});

		// Convert CONCAT(a, b, ...)
		$sql = d1_replace_func_calls($sql, 'CONCAT', function($args){
			if(count($args) === 0) return "''";
			$parts = array();
			foreach($args as $arg){
				$parts[] = "COALESCE({$arg}, '')";
			}
			return '(' . implode(' || ', $parts) . ')';
		});

		// Convert DATE_FORMAT(expr, fmt) -> strftime(fmt, expr)
		$sql = d1_replace_func_calls($sql, 'DATE_FORMAT', function($args){
			$expr = isset($args[0]) ? $args[0] : "''";
			$fmt = isset($args[1]) ? $args[1] : "'%Y-%m-%d'";
			return "strftime({$fmt}, {$expr})";
		});

		// Convert TIME_FORMAT(expr, fmt) -> strftime(fmt, expr) (map %r to %H:%M:%S)
		$sql = d1_replace_func_calls($sql, 'TIME_FORMAT', function($args){
			$expr = isset($args[0]) ? $args[0] : "''";
			$fmt = isset($args[1]) ? $args[1] : "'%H:%M:%S'";
			$fmt = str_replace('%r', '%H:%M:%S', $fmt);
			return "strftime({$fmt}, {$expr})";
		});

		// Convert MySQL IF(cond, t, f) -> SQLite IIF(cond, t, f) and fix || logical OR inside cond
		$sql = d1_replace_func_calls($sql, 'IF', function($args){
			$cond = isset($args[0]) ? $args[0] : '0';
			$t = isset($args[1]) ? $args[1] : 'NULL';
			$f = isset($args[2]) ? $args[2] : 'NULL';
			// In MySQL, || in IF condition is logical OR; in SQLite || is concatenation
			$cond = preg_replace('/\s*\|\|\s*/', ' OR ', $cond);
			return "IIF({$cond}, {$t}, {$f})";
		});

		return $sql;
	}

	function d1_http_query($link, $sql){
		$url = "https://api.cloudflare.com/client/v4/accounts/{$link->account_id}/d1/database/{$link->database_id}/query";
		$payload = json_encode(array('sql' => $sql));

		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
		curl_setopt($ch, CURLOPT_TIMEOUT, 30);
		curl_setopt($ch, CURLOPT_HTTPHEADER, array(
			'Authorization: Bearer ' . $link->api_token,
			'Content-Type: application/json'
		));

		$raw = curl_exec($ch);
		$curlErr = curl_error($ch);
		$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if($raw === false){
			$link->last_errno = 2002;
			$link->last_error = 'D1 HTTP error: ' . $curlErr;
			return false;
		}

		$data = json_decode($raw, true);
		if(!is_array($data) || empty($data['success'])){
			$msg = 'D1 query failed (HTTP ' . $httpCode . ')';
			if(isset($data['errors'][0]['message'])){
				$msg = $data['errors'][0]['message'];
			}
			$link->last_errno = isset($data['errors'][0]['code']) ? intval($data['errors'][0]['code']) : 1;
			$link->last_error = $msg;
			return false;
		}

		$res0 = isset($data['result'][0]) ? $data['result'][0] : array();
		if(isset($res0['meta']['last_row_id'])){
			$link->last_insert_id = intval($res0['meta']['last_row_id']);
		}
		if(isset($res0['meta']['changes'])){
			$link->affected_rows = intval($res0['meta']['changes']);
		}
		$link->last_errno = 0;
		$link->last_error = '';

		$rows = isset($res0['results']) ? $res0['results'] : array();
		return new D1Result($rows);
	}

	function db_link($link = NULL){
		static $db_link;
		if($link !== NULL) $db_link = $link;
		return $db_link;
	}

	function db_close($link = NULL){
		db_link(false); /* close db link */
		switch(DATABASE){
			case 'd1':
				return true;
			case 'mysql':
				return mysql_close($link);
			case 'mysqli':
				return mysqli_close($link);
		}
	}

	function db_select_db($dbname, $link = NULL){
		if(!$link) $link = db_link();
		switch(DATABASE){
			case 'd1':
				return true;
			case 'mysql':
				return mysql_select_db($dbname, $link);
			case 'mysqli':
				return mysqli_select_db($link, $dbname);
		}
	}

	function db_fetch_array($res){
		switch(DATABASE){
			case 'd1':
				if(!($res instanceof D1Result) || $res->pos >= count($res->rows)) return false;
				$row = $res->rows[$res->pos++];
				return array_merge(array_values($row), $row);
			case 'mysql':
				return @mysql_fetch_array($res);
			case 'mysqli':
				return @mysqli_fetch_array($res, MYSQLI_BOTH);
		}
	}

	function db_fetch_assoc($res){
		switch(DATABASE){
			case 'd1':
				if(!($res instanceof D1Result) || $res->pos >= count($res->rows)) return false;
				return $res->rows[$res->pos++];
			case 'mysql':
				return @mysql_fetch_assoc($res);
			case 'mysqli':
				return @mysqli_fetch_assoc($res);
		}
	}

	function db_fetch_row($res){
		switch(DATABASE){
			case 'd1':
				if(!($res instanceof D1Result) || $res->pos >= count($res->rows)) return false;
				return array_values($res->rows[$res->pos++]);
			case 'mysql':
				return @mysql_fetch_row($res);
			case 'mysqli':
				return @mysqli_fetch_row($res);
		}
	}

	function db_num_fields($res){
		switch(DATABASE){
			case 'd1':
				if(!($res instanceof D1Result)) return 0;
				return count($res->columns);
			case 'mysql':
				return @mysql_num_fields($res);
			case 'mysqli':
				return @mysqli_num_fields($res);
		}
	}

	function db_num_rows($res){
		switch(DATABASE){
			case 'd1':
				if(!($res instanceof D1Result)) return 0;
				return count($res->rows);
			case 'mysql':
				return @mysql_num_rows($res);
			case 'mysqli':
				return @mysqli_num_rows($res);
		}
	}

	function db_affected_rows($link = NULL){
		if(!$link) $link = db_link();
		switch(DATABASE){
			case 'd1':
				return ($link instanceof D1Connection) ? $link->affected_rows : 0;
			case 'mysql':
				return mysql_affected_rows($link);
			case 'mysqli':
				return mysqli_affected_rows($link);
		}
	}

	function db_query($query, $link = NULL){
		if(!$link) $link = db_link();
		switch(DATABASE){
			case 'd1':
				if(!($link instanceof D1Connection)) return false;
				$trimmed = trim($query);

				// Handle MySQL SHOW COLUMNS FROM `table` [LIKE 'col']
				if(preg_match('/^SHOW\s+COLUMNS\s+FROM\s+`?([a-zA-Z0-9_]+)`?(?:\s+LIKE\s+[\'"]([^\'"]+)[\'"])?/i', $trimmed, $m)){
					$table = $m[1];
					$res = d1_http_query($link, "PRAGMA table_info(`{$table}`)");
					if(!$res) return false;

					// Gather indexed columns so 'Key' is populated accurately
					$indexedCols = array();
					$idxList = d1_http_query($link, "PRAGMA index_list(`{$table}`)");
					if($idxList && is_array($idxList->rows)){
						foreach($idxList->rows as $idxRow){
							if(empty($idxRow['name'])) continue;
							$idxInfo = d1_http_query($link, "PRAGMA index_info(`{$idxRow['name']}`)");
							if($idxInfo && is_array($idxInfo->rows)){
								foreach($idxInfo->rows as $colInfo){
									if(!empty($colInfo['name'])){
										$indexedCols[strtolower($colInfo['name'])] = !empty($idxRow['unique']) ? 'UNI' : 'MUL';
									}
								}
							}
						}
					}

					$likeCol = !empty($m[2]) ? strtolower($m[2]) : null;
					$mapped = array();
					foreach($res->rows as $r){
						if(!isset($r['name'])) continue;
						$colLower = strtolower($r['name']);
						if($likeCol !== null && $colLower !== $likeCol) continue;
						$key = !empty($r['pk']) ? 'PRI' : (isset($indexedCols[$colLower]) ? $indexedCols[$colLower] : '');
						$mapped[] = array(
							'Field' => $r['name'],
							'Type' => isset($r['type']) ? $r['type'] : 'TEXT',
							'Null' => !empty($r['notnull']) ? 'NO' : 'YES',
							'Key' => $key,
							'Default' => isset($r['dflt_value']) ? $r['dflt_value'] : null,
							'Extra' => !empty($r['pk']) ? 'auto_increment' : ''
						);
					}
					return new D1Result($mapped);
				}

				// Handle MySQL SHOW KEYS / SHOW INDEX FROM `table`
				if(preg_match('/^SHOW\s+(?:KEYS|INDEX|INDEXES)\s+FROM\s+`?([a-zA-Z0-9_]+)`?/i', $trimmed, $m)){
					$table = $m[1];
					$idxList = d1_http_query($link, "PRAGMA index_list(`{$table}`)");
					if(!$idxList) return false;
					$mapped = array();
					foreach($idxList->rows as $idxRow){
						if(empty($idxRow['name'])) continue;
						$idxName = $idxRow['name'];
						$idxInfo = d1_http_query($link, "PRAGMA index_info(`{$idxName}`)");
						if($idxInfo && is_array($idxInfo->rows)){
							foreach($idxInfo->rows as $colInfo){
								// Normalize index name: strip idx_<table>_ prefix if present so AppGini recognizes it
								$shortName = preg_replace('/^idx_' . preg_quote($table, '/') . '_/i', '', $idxName);
								$mapped[] = array(
									'Table' => $table,
									'Non_unique' => empty($idxRow['unique']) ? 1 : 0,
									'Key_name' => $shortName,
									'Seq_in_index' => (isset($colInfo['seqno']) ? intval($colInfo['seqno']) + 1 : 1),
									'Column_name' => isset($colInfo['name']) ? $colInfo['name'] : ''
								);
							}
						}
					}
					return new D1Result($mapped);
				}

				// Handle MySQL ALTER [IGNORE] TABLE `table` ADD [UNIQUE] INDEX `name` (`col1`, ...)
				if(preg_match('/^ALTER\s+(?:IGNORE\s+)?TABLE\s+`?([a-zA-Z0-9_]+)`?\s+ADD\s+(UNIQUE\s+)?(?:INDEX|KEY)\s+`?([a-zA-Z0-9_]+)`?\s*\(([^)]+)\)/i', $trimmed, $m)){
					$unique = !empty($m[2]) ? 'UNIQUE ' : '';
					return d1_http_query($link, "CREATE {$unique}INDEX IF NOT EXISTS `idx_{$m[1]}_{$m[3]}` ON `{$m[1]}` ({$m[4]})");
				}

				// Handle MySQL SHOW TABLES
				if(preg_match('/^SHOW\s+TABLES\b/i', $trimmed)){
					return d1_http_query($link, "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE '_cf_%'");
				}

				// Ignore MySQL-specific SET NAMES / SET SQL_MODE
				if(preg_match('/^SET\s+(NAMES|SQL_MODE|CHARACTER\s+SET)\b/i', $trimmed)){
					return new D1Result(array());
				}

				$translated = d1_translate_sql($trimmed);
				return d1_http_query($link, $translated);
			case 'mysql':
				return @mysql_query($query, $link);
			case 'mysqli':
				return @mysqli_query($link, $query);
		}
	}

	function db_insert_id($link = NULL){
		if(!$link) $link = db_link();
		switch(DATABASE){
			case 'd1':
				return ($link instanceof D1Connection) ? $link->last_insert_id : 0;
			case 'mysql':
				return mysql_insert_id($link);
			case 'mysqli':
				return mysqli_insert_id($link);
		}
	}

	function db_field_name($res, $field_offset){
		switch(DATABASE){
			case 'd1':
				if(!($res instanceof D1Result)) return false;
				return isset($res->columns[$field_offset]) ? $res->columns[$field_offset] : false;
			case 'mysql':
				return @mysql_field_name($res, $field_offset);
			case 'mysqli':
				$fo = @mysqli_fetch_field_direct($res, $field_offset);
				if($fo === false) return false;
				return $fo->name;
		}
	}

	function db_field_type($res, $field_offset){
		switch(DATABASE){
			case 'd1':
				if(!($res instanceof D1Result)) return false;
				return isset($res->columns[$field_offset]) ? 'string' : false;
			case 'mysql':
				return @mysql_field_type($res, $field_offset);
			case 'mysqli':
				$fo = @mysqli_fetch_field_direct($res, $field_offset);
				if($fo === false) return false;
				return $fo->type;
		}
	}

	function db_escape($str = NULL, $link = NULL){
		if(!$link) $link = db_link();
		switch(DATABASE){
			case 'd1':
				if($str === NULL) return '';
				return str_replace(array("'", "\0"), array("''", ''), (string)$str);
			case 'mysql':
				if(function_exists('mysql_real_escape_string'))    return mysql_real_escape_string($str, $link);
				return mysql_escape_string($str);
			case 'mysqli':
				return mysqli_real_escape_string($link, $str);
		}
	}

	function db_connect($host = NULL, $username = NULL, $passwd = NULL, $dbname = NULL, $port = NULL, $socket = NULL){
		switch(DATABASE){
			case 'd1':
				gpms_load_env();
				if(!function_exists('curl_init')){
					d1_last_connect_error('PHP cURL extension is required for Cloudflare D1.');
					return false;
				}
				$accountId = getenv('CF_ACCOUNT_ID') ?: '';
				$databaseId = getenv('CF_D1_DATABASE_ID') ?: '';
				$apiToken = getenv('CF_API_TOKEN') ?: '';
				if($accountId === '' || $databaseId === '' || $apiToken === ''){
					d1_last_connect_error('Cloudflare D1 credentials (CF_ACCOUNT_ID, CF_D1_DATABASE_ID, CF_API_TOKEN) are missing.');
					return false;
				}
				$link = new D1Connection();
				$link->account_id = $accountId;
				$link->database_id = $databaseId;
				$link->api_token = $apiToken;
				db_link($link);
				d1_last_connect_error('');
				return $link;
			case 'mysql':
				if($host === NULL) $host = ini_get("mysql.default_host");
				if($username === NULL) $username = ini_get("mysql.default_user");
				if($passwd === NULL) $passwd = ini_get("mysql.default_password");
				$link = mysql_connect($host, $username, $passwd);
				if(!$link) return false;
				db_link($link); /* db_link() can now be used to retrieve the db link from anywhere */
				@mysql_query("SET NAMES '" . mysql_charset . "'");
				if($dbname){ if(!mysql_select_db($dbname, $link)) return false; }
				return $link;
			case 'mysqli':
				if($host === NULL) $host = ini_get("mysqli.default_host");
				if($username === NULL) $username = ini_get("mysqli.default_user");
				if($passwd === NULL) $passwd = ini_get("mysqli.default_pw");
				if($dbname === NULL) $dbname = "";
				if($port === NULL) $port = ini_get("mysqli.default_port");
				if($socket === NULL) $socket = ini_get("mysqli.default_socket");
				$link = mysqli_connect($host, $username, $passwd, $dbname, $port, $socket);
				if(!$link) return false;
				db_link($link); /* db_link() can now be used to retrieve the db link from anywhere */
				mysqli_set_charset($link, mysql_charset);
				return $link;
		}
	}

	function db_errno($link = NULL, $mysqli_connect = false){
		if(!$link) $link = db_link();
		switch(DATABASE){
			case 'd1':
				if($mysqli_connect) return d1_last_connect_error() ? 1 : 0;
				return ($link instanceof D1Connection) ? $link->last_errno : 0;
			case 'mysql':
				return mysql_errno($link);
			case 'mysqli':
				if($mysqli_connect) return mysqli_connect_errno();
				return mysqli_errno($link);
		}
	}

	function db_error($link = NULL, $mysqli_connect = false){
		if(!$link) $link = db_link();
		switch(DATABASE){
			case 'd1':
				if($mysqli_connect) return d1_last_connect_error();
				return ($link instanceof D1Connection) ? $link->last_error : '';
			case 'mysql':
				return mysql_error($link);
			case 'mysqli':
				if($mysqli_connect) return mysqli_connect_error();
				return mysqli_error($link);
		}
	}
