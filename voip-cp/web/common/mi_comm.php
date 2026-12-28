<?php
 /*
 * Copyright (C) 2011 OpenSIPS Project
 *
 * This file is part of opensips-cp, a free Web Control Panel Application for 
 * OpenSIPS SIP server.
 *
 * opensips-cp is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * opensips-cp is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, USA.
 */


/*
 * Normalize the $errors value populated by mi_command()/write2json() into a
 * human-readable string. $errors may be either a numeric array of transport
 * messages (curl/HTTP errors) or the associative MI error object
 * (['code'=>.., 'message'=>..]) returned by OpenSIPS.
 */
function mi_error_text($errors)
{
	if (isset($errors['message']))
		return $errors['message'];
	if (is_array($errors))
		return $errors[0] ?? 'Unknown error';
	if (is_string($errors) && $errors !== '')
		return $errors;
	return 'Unknown error';
}

// callers may hand over $errors as "" or as an earlier error string, and
// appending to a string with [] is a fatal error
function mi_add_error(&$errors, $text)
{
	if (!is_array($errors))
		$errors = array();
	$errors[] = $text;
}

function write2json($command, $params_array, $json_url, &$errors, &$curlCode = null){
	global $config;

	$args = array( "jsonrpc" => "2.0", "id"=> 1 );
	$args['method'] = trim($command);
	if ( isset($params_array) && !empty($params_array)) 
		$args['params'] = $params_array;
	$data_string = json_encode($args);
	if ($data_string === false) {
		mi_add_error($errors, "Cannot encode MI request: ".json_last_error_msg());
		return NULL;
	}

	// MI connector strings come from the database (boxes config) and may carry
	// stray whitespace; newer libcurl rejects such URLs outright with
	// CURLE_URL_MALFORMAT instead of trimming them
	$json_url = trim($json_url);

	if (!function_exists('curl_init')) {
		mi_add_error($errors, "The PHP cURL extension is not available");
		return NULL;
	}
	$ch = curl_init();
	if ($ch === false) {
		mi_add_error($errors, "Cannot initialize cURL");
		return NULL;
	}
	curl_setopt($ch, CURLOPT_URL, $json_url);
	curl_setopt($ch, CURLOPT_POSTFIELDS, $data_string);
	curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, TRUE);
	curl_setopt($ch, CURLOPT_HEADER, FALSE);
    // Use the same connection and total limits for MI as the other tools.
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
	curl_setopt($ch, CURLOPT_HTTPHEADER, array(
		'Content-Type: application/json',                                                                                
		'Content-Length: ' . strlen($data_string))                                                                       
	);
	$response = curl_exec($ch);

	if($response === false){
		$curlCode = curl_errno($ch);
        mi_add_error($errors, curl_error($ch));
		return NULL;
	}

	$status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

	curl_close($ch);

	if ($status>=300) {
		mi_add_error($errors, "MI HTTP request failed with ".$status." reply");
		return NULL;
	}

	// A proxy can return an HTML page or an empty body with HTTP 200.
	// Do not pass a failed decode to array_key_exists() on PHP 8.
	$res = json_decode($response,true);
	if (json_last_error() !== JSON_ERROR_NONE) {
		mi_add_error($errors, "Invalid MI JSON (HTTP ".$status."): ".json_last_error_msg());
		return NULL;
	}
	if (!is_array($res)) {
		mi_add_error($errors, "Invalid MI response: expected a JSON-RPC object");
		return NULL;
	}
	if (isset($res["error"])) {
		if (!is_array($res["error"]) || !isset($res["error"]["message"])
		    || !is_string($res["error"]["message"])) {
			mi_add_error($errors, "Invalid MI JSON-RPC error object");
			return NULL;
		}
		$errors = $res["error"];
		return NULL;
	}
	// A present result with value null is a valid reply.
	if (!array_key_exists("result", $res)) {
		mi_add_error($errors, "Invalid MI response: missing JSON-RPC result or error");
		return NULL;
	}

	return $res['result'];
}


function mi_command($command, $params_array, $mi_url, &$errors, $suppress_error=false)
{
	if (empty($mi_url)) {
		mi_add_error($errors, "Failed to send MI command to an empty-string MI URL!");
		return;
	}

	/* identify and break down the MI URL */
	$a=explode(":",$mi_url);

	if ($a[0]!="json") {
		mi_add_error($errors, "Unknown/Unsupported type[".$a[0]."] for MI URL <".$mi_url.">");
		return;
	}

	if (!isset($a[1]) || strlen($a[1])==0){
		mi_add_error($errors, "No URL found in JSON MI URL <".$mi_url.">");
		return;
	}

    $dashboard = defined('OCP_DASHBOARD_RENDER') || defined('OCP_DASHBOARD_REFRESH');
    if ($dashboard) {
        // A widget can reuse the same error variable across several commands.
        $errors = [];
        $method = preg_replace('/[^a-zA-Z0-9_.-]/', '', substr($command, 0, 64));
        // Only skip repeated transport timeouts on the same endpoint in this request.
        static $timedOut = [];
        if (isset($timedOut[$mi_url])) {
            mi_add_error($errors, 'MI endpoint timed out earlier in this request');
            $GLOBALS['dashboard_mi_error'] = 'MI: узел не ответил вовремя';
            return null;
        }
    }

    $started = hrtime(true);
    $curlCode = 0;
    $output = write2json(trim($command), $params_array, substr($mi_url, 5), $errors, $curlCode);
    if ($dashboard) {
        $ms = (hrtime(true) - $started) / 1e6;
        $code = isset($errors['code']) ? (int)$errors['code'] : null;
        if ($ms >= 500 || !empty($errors)) {
            error_log(sprintf('Dashboard MI method=%s ms=%.0f code=%s curl_errno=%d phase=%s',
                $method, $ms, $code ?? (empty($errors) ? 'ok' : 'error'), $curlCode,
                defined('OCP_DASHBOARD_REFRESH') ? 'refresh' : 'render'));
        }
        if (!empty($errors)) {
            if ($curlCode === 28) {
                $timedOut[$mi_url] = true;
                $reason = 'превышено время ожидания';
            } elseif ($code === -32601) {
                $reason = 'метод недоступен (−32601)';
            } else {
                $reason = 'ошибка запроса';
            }
            $GLOBALS['dashboard_mi_error'] ??= "MI $method: $reason";
            if (defined('OCP_DASHBOARD_REFRESH')) {
                header('X-Dashboard-Method: '.$method);
                if ($code !== null) header('X-Dashboard-MI: '.$code);
                http_response_code($curlCode === 28 ? 504 : 502);
            }
        }
        // Never inject JSON-RPC errors into the panel or widget response.
        return $output;
    }

	/* print here only the errors from MI level (bad param, no cmd, etc), but not errors from cmd level */
	if (!$suppress_error && isset($errors["code"]) && $errors["code"]<0) {
		echo "<font color='red'>"."MI command failed with code ".$errors["code"]." (".$errors["message"].")"."</font>";
	}

	return $output; 
}

?>
