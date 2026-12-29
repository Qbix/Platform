<?php

/**
 * @module Q
 */

/**
 * Functions for doing various things
 * @class Q_Utils
 */

define('Q_UTILS_CONNECTION_TIMEOUT', 30);
define('Q_UTILS_INTERNAL_TIMEOUT', 1);

class Q_Utils
{
	/**
	 * Converts timestamps to standard UNIX timestamp with seconds.
	 * Accepts timestamps with seconds or milliseconds.
	 * @method timestamp
	 * @static
	 * @param $timestamp
	 * @return {float}
	 */
	static function timestamp($timestamp)
	{
		$timestamp = intval($timestamp);
		return $timestamp > 10000000000 ? round($timestamp / 1000) : $timestamp;
	}
	
	/**
	 * Generates cryptographically random letter sequence.
	 * The reason the platform doesn't provide an equivalent function on the client side
	 * is because servers don't trust client input anyway, so we discourage clients from
	 * generating any sort of random secrets, in case trust in theim would be misplaced.
	 * @method randomString
	 * @static
	 * @param {integer} [$len=8]
	 * @param {string} [$characters='abcdefghijklmnopqrstuvwxyz'] All the characters from which to construct possible ids
	 * @return {string}
	 */
	static function randomString(
		$len = 8, 
		$characters = 'abcdefghijklmnopqrstuvwxyz')
	{
		$characters_len = strlen($characters);
		$result = str_repeat(' ', $len);
		for ($i=0; $i<$len; ++$i) {
			$index = is_callable('random_int')
				? random_int(0, $characters_len-1)
				: mt_rand(0, $characters_len-1);
			$result[$i] = $characters[$index];
		}
		return $result;
	}
	
	/**
	 * Returns a random hexadecimal string of the specified length
	 * @method randomHexString
	 * @static
	 * @param {integer} $length The length of the desired string
	 * @return {string}
	 */
	static function randomHexString($length)
	{
		if (is_callable('random_bytes')) {
			$temp = bin2hex(random_bytes($length));
		} else {
			if (!Q_Config::get('Q', 'random', 'dontRandomize', false)) {
				srand();
			}
			$temp = '';
			for ($i=0; $i<$length; $i += 40) {
				$temp .= sha1(mt_rand().microtime());
			}
		}
		return substr(sha1($temp), 0, $length);
	}

	/**
	 * Encodes hex data in base64
	 * @method hexToBase64
	 * @static
	 * @param {array|string} $data
	 * @return {string}
	 */
	static function hexToBase64($data)
	{
		if (!ctype_xdigit($data) || (strlen($data) & 1)) {
			return false;
		}
		$data = base64_encode(pack('H*', $data));
		return str_replace(
			array('z', '+', '/', '='),
			array('zz', 'za', 'zb', 'zc'),
			$data
		);
	}

	/**
	 * Decodes some data from base64
	 * @method base64ToHex
	 * @static
	 * @param {array|string} $encoded
	 * @return {string}
	 */
	static function base64ToHex($encoded)
	{
		if (!$encoded) {
			return '';
		}
		$result = '';
		$len = strlen($encoded);
		$i = 0;
		$replacements = array(
			'z' => 'z',
			'a' => '+',
			'b' => '/',
			'c' => '='
		);
		while ($i < $len-1) {
			$r = $encoded[$i];
			$c1 = $encoded[$i];
			++$i;
			if ($c1 == 'z') {
				$c2 = $encoded[$i];
				if (isset($replacements[$c2])) {
					$r = $replacements[$c2];
					++$i;
				}
			}
			$result .= $r;
		}
		if ($i < $len) {
			$result .= $encoded[$i];
		}
		return bin2hex(base64_decode($result));
	}

	/**
	 * Converts ASCII to hex
	 * @method asc2hex
	 * @static
	 * @param {string} $ascii
	 * @return {string} The hex string
	 */
	 static function asc2hex ($ascii) {
		$result = '';
		$len = strlen($ascii);
		for ($i=0; $i<$len; $i++) {
			$result .= sprintf("%02x",ord(substr($ascii,$i,1)));
		}
		return $result;
	 }
	 
	/**
	 * Converts hex to ASCII
	 * @method hex2asc
	 * @static
	 * @param {string} $hex
	 * @return {string}
	 */
	 static function hex2asc($hex) {
		$result = '';
		$len = strlen($hex);
		for ($i=0;$i<$len;$i+=2) {
			if ($chr = hexdec(substr($hex,$i,2))) {
				$result.=chr($chr);
			}
			
		}
		return $result;
	 }

	 /**
	 * Converts hex to ASCII
	 * @method hex2urlencoded
	 * @static
	 * @param {string} $hex
	 * @return {string}
	 */
	 static function hex2urlencoded($hex) {
		$result = '';
		$len = strlen($hex);
		for ($i=0;$i<$len;$i+=2) {
			$result .= '%'.substr($hex,$i,2);
		}
		return $result;
	 }

	/**
	 * Converts arbitrary-precision decimal number to hex (without '0x')
	 * @method dec2hex
	 * @static
	 * @param {string} $dec
	 * @param {boolean} [$prefix='0x'] set to false to skip prepending prefix
	 * @return {string} The hex string, with any potential prefix applied
	 */
	static function dec2hex ($dec, $prefix='0x') {
		$hex = '';
		do {    
			$last = bcmod($dec, 16);
			$hex = dechex($last).$hex;
			$dec = bcdiv(bcsub($dec, $last), 16);
		} while($dec>0);
		return $prefix ? ($prefix . $hex) : $hex;
	 }
	 
	/**
	 * Converts hex to arbitrary-precision decimal number
	 * @method hex2dec
	 * @static
	 * @param {string} $hex
	 * @param {string} [$prefix='0x'] the prefix to strip, if it is found
	 * @return {string} The arbitrary-precision decimal number
	 */
	 static function hex2dec($hex, $prefix='0x') {
		if ($prefix and substr($hex, 0, 2) == $prefix) {
			$hex = substr($hex, strlen($prefix));
		}
		if (strlen($hex) == 1) {
			return hexdec($hex);
		}
		$remain = substr($hex, 0, -1);
		$last = substr($hex, -1);
		return bcadd(bcmul(16, self::hex2dec($remain)), hexdec($last));
	 }

	static function urlencodeNonAscii($text) {
		$arr = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
		foreach ($arr as $k => $c) {
			if (mb_ord($c) > 255) {
				$arr[$k] = urlencode($c);
			}
		}
		return implode('', $arr);
	}

	static function toSnakeCase($camelCase)
	{
		return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $camelCase));
	}
	
	static function explodeEscaped($delimiter, $str, $escapeChar = '\\')
	{
	    $double = "\0\0\0_doub";
	    $escaped = "\0\0\0_esc";
	    $str = str_replace($escapeChar . $escapeChar, $double, $str);
	    $str = str_replace($escapeChar . $delimiter, $escaped, $str);
	    $split = explode($delimiter, $str);
	    foreach ($split as &$val) {
			$val = str_replace(array($double, $escaped), array($escapeChar, $delimiter), $val);
		}
	    return $split;
	}

	static function memoryLimit()
	{
		$val = trim(ini_get('memory_limit'));
		if ($val === '' or (int)$val < 0) {
			return PHP_INT_MAX; // -1 (or empty) means no limit
		}
		$last = strtolower($val[strlen($val)-1]);
		if (!ctype_digit($last)) {
			$val = substr($val, 0, -1);
		}
		$val = (int)$val;
		switch($last) {
			// The 'G' modifier is available since PHP 5.1.0
			case 'g':
				$val *= 1024;
			case 'm':
				$val *= 1024;
			case 'k':
				$val *= 1024;
		}
		return $val;
	}

	/**
	 * Serializes a (potentially multi-dimensional) array into a string.
	 * @param {array} $data
	 * @param {string} [$separator='&']
	 * @return {string}
	 */
	static function serialize(array $data, $separator = '&')
	{
		self::ksort($data);
		return str_replace(
			'+', '%20', 
			http_build_query($data, '', $separator, PHP_QUERY_RFC3986)
		);
	}

	/**
	 * Unserializes a string previously produced by Q_Utils::serialize()
	 * back into an associative array.
	 *
	 * @param {string} $string
	 * @param {string} [$separator='&']
	 * @return {array}
	 */
	static function unserialize($string, $separator = '&')
	{
		// Defensive: ensure valid string
		if (!is_string($string) || $string === '') {
			return array();
		}

		$result = array();

		// parse_str automatically urldecodes and builds nested arrays
		parse_str(str_replace($separator, '&', $string), $result);

		// Ensure keys are sorted in consistent order (like serialize)
		self::ksort($result);
		return $result;
	}

	/**
	 * Like regular ksort, but in-place sorts nested arrays recursively too
	 * @param {&$array} The array to be sorted in-place
	 * @param {integer} [$flags] like in ksort
	 * @return {boolean} always returns true
	 */
	static function ksort(&$array, $flags = SORT_REGULAR)
	{
		foreach ($array as &$value) {
			if (is_array($value)) {
				self::ksort($value, $flags);
			}
		}
		return ksort($array, $flags);
	}

	/**
	 * Generates signature for the data
	 * @method signature
	 * @static
	 * @param {array|string} $data
	 * @param {string} [$secret] A different secret to use for generating the signature
	 * @return {string}
	 */
	static function signature($data, $secret = null)
	{
		if (!isset($secret)) {
			$secret = Q_Config::get('Q', 'internal', 'secret', null);
		}
		if (!isset($secret)) {
			$secret = Q_Utils::generateLocalSecret();
		}
		if (is_array($data)) {
			$data = self::serialize($data);
		}
		return hash_hmac('sha1', $data, $secret);
	}

	/**
	 * Sign the data
	 * @method sign
	 * @static
	 * @param {array} $data The array of data
	 * @param {array|string} [$fieldKeys] Path of the key under which to save signature
	 * @param {string} [$secret] Can pass a different secret to use for generating the signature
	 *  than the one found in Q/internal/secret config.}
	 * @return {array} The data, with the signature added unless $secret is null
	 */
	static function sign($data, $fieldKeys = null, $secret = null) {
		if (!isset($secret)) {
			$secret = Q_Config::get('Q', 'internal', 'secret', null);
		}
		if (!isset($secret)) {
			$secret = Q_Utils::generateLocalSecret();
		}
		if (!$fieldKeys) {
			$sf = Q_Config::get('Q', 'internal', 'sigField', 'sig');
			$fieldKeys = array("Q.$sf");
		}
		if (is_string($fieldKeys)) {
			$fieldKeys = array($fieldKeys);
		}
		$ref = &$data;
		for ($i=0, $c = count($fieldKeys); $i<$c-1; ++$i) {
			if (!array_key_exists($fieldKeys[$i], $ref)) {
				$ref[ $fieldKeys[$i] ] = array();
			}
			$ref = &$ref[ $fieldKeys[$i] ];
		}
		$ef = end($fieldKeys);
		unset($ref[$ef]);
		$ref[$ef] = Q_Utils::signature($data, $secret);
		return $data;
	}

	/**
	 * Generate a local secret from random entropy that is created once per
	 * installation and stored in APP_LOCAL_DIR/Q/entropy. The result is memoized
	 * for the life of the process. Q_Utils.generateLocalSecret() in Node.js reads
	 * the same file and derives the same value, so PHP and Node.js sign and verify
	 * each other's internal requests when Q/internal/secret is not configured.
	 * @method generateLocalSecret
	 * @static
	 * @protected
	 * @return {string} 64 hex characters
	 * @throws {Q_Exception_FilePermissions} If the entropy can't be read or stored
	 */
	protected static function generateLocalSecret()
	{
		static $secret = null;
		if (isset($secret)) {
			return $secret;
		}
		$entropy = self::localEntropy();
		return $secret = hash_hmac('sha256', 'Q/Utils/generateLocalSecret', $entropy);
	}

	/**
	 * Reads the stored entropy from APP_LOCAL_DIR/Q/entropy, creating it if missing.
	 * The file is written to a temporary name and then hard-linked into place,
	 * so concurrent PHP and Node.js processes never see a partial file and
	 * all end up reading the value that won the race.
	 * @method localEntropy
	 * @static
	 * @protected
	 * @return {string} 64 hex characters
	 */
	protected static function localEntropy()
	{
		$dir = APP_LOCAL_DIR . DS . 'Q';
		$filename = $dir . DS . 'entropy';
		$entropy = self::readEntropy($filename);
		if (isset($entropy)) {
			return $entropy;
		}
		if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
			throw new Q_Exception_FilePermissions(array(
				'action' => 'create',
				'filename' => $dir,
				'recommendation' => ' Please set the app local directory to be writable.'
			));
		}
		$tmp = $filename . '.' . bin2hex(random_bytes(8)) . '.tmp';
		$umask = umask(0077);
		$written = @file_put_contents($tmp, bin2hex(random_bytes(32)) . "\n");
		umask($umask);
		if ($written === false) {
			throw new Q_Exception_FilePermissions(array(
				'action' => 'write',
				'filename' => $tmp,
				'recommendation' => ' Please set the app local directory to be writable.'
			));
		}
		if (!@link($tmp, $filename) && !file_exists($filename)) {
			@rename($tmp, $filename); // filesystems without hard links
		}
		@unlink($tmp);
		$entropy = self::readEntropy($filename);
		if (!isset($entropy)) {
			throw new Q_Exception_FilePermissions(array(
				'action' => 'create',
				'filename' => $filename,
				'recommendation' => ' Please set the app local directory to be writable.'
			));
		}
		return $entropy;
	}

	/**
	 * @method readEntropy
	 * @static
	 * @protected
	 * @param {string} $filename
	 * @return {string|null} The entropy, or null if the file doesn't exist
	 * @throws {Q_Exception_FailedValidation} If the file exists but isn't 64 hex characters
	 */
	protected static function readEntropy($filename)
	{
		if (!is_file($filename)) {
			return null;
		}
		$entropy = trim((string)@file_get_contents($filename));
		if (!preg_match('/^[0-9a-f]{64}$/', $entropy)) {
			throw new Q_Exception_FailedValidation(array(
				'message' => "$filename should contain 64 hex characters. Delete it to generate new entropy."
			));
		}
		return $entropy;
	}

	/**
	 * Calculates a hash code from a string, to match String.prototype.hashCode() in Q.js
	 * @static
	 * @param {string} $text
	 * @return {integer}
	 */
	static function hashCode($text)
	{
		$hash = 5381;
		$len = strlen($text);
		if (!$len) {
			return $hash;
		}
		for ($i=0; $i<$len; ++$i) {
			$c = ord($text[$i]);
			$hash = $hash % 16777216;
			$hash = (($hash<<5)-$hash)*$c+$c;
			$hash = $hash & $hash; // Convert to 32bit integer
		}
		return abs($hash);
	}
	
	/**
	 * Some basic obfuscation to thwart scrapers from getting emails, phone numbers, etc.
	 * @static
	 * @method obfuscate
	 * @param {string} $text The text to obfuscate
	 * @param {string} [$key="blah"] Some key to use for obfuscation
	 * @return {text}
	 */
	static function obfuscate($text, $key = ' ')
	{
		$len = strlen($text);
		$len2 = strlen($key);
		$result = '';
		for ($i=0; $i<$len; ++$i) {
			$j = $i % $len2;
			$diff = self::ord($text[$i]) - self::ord($key[$j]);
			$result .= ($diff < 0 ? '1' : '0') . self::chr(abs($diff));
		}
		return $result;
	}
	
	/**
	 * Like ord but handles utf-8 encoding
	 * @static
	 * @method ord
	 * @param {string} $text
	 * @return {integer}
	 */
	static function ord($text) { 
	    $k = mb_convert_encoding($text, 'UCS-2LE', 'UTF-8'); 
	    $k1 = ord(substr($k, 0, 1)); 
	    $k2 = ord(substr($k, 1, 1)); 
	    return $k2 * 256 + $k1; 
	}
	
	/**
	 * Like chr but handles utf-8 encoding
	 * @static
	 * @method chr
	 * @param {integer} $intval
	 * @return {string}
	 */
	static function chr($intval) {
		return mb_convert_encoding(pack('n', $intval), 'UTF-8', 'UTF-16BE');
	}

	/**
	 * Normalizes text by converting it to lower case, and
	 * replacing all non-accepted characters with underscores.
	 * @method normalize
	 * @static
	 * @param {string} $text The text to normalize
	 * @param {string} [$replacement='_'] A string to replace one or more unacceptable characters.
	 *  You can also change this default using the config Db/normalize/replacement
	 * @param {string|boolean} [$characters='/[^\p{L}0-9]+/u'] Defaults to allow alphanumerics across most languages. 
	 *  You can also change this default using the config Db/normalize/characters
	 *  You can pass true here to allow only ASCII alphanumerics i.e. '/[^A-Za-z0-9]+/'
	 *  Or pass a string identifying regexp characters that are not acceptable.
	 * @param {integer} [$numChars=200] Defaults to 200, maximum length of normalized string
	 * @param {boolean} [$keepCaseIntact=false] If true, doesn't convert to lowercase
	 * @return {string}
	 * @throws {Q_Exception_RequiredField} if $text is null
	 */
	static function normalize(
		$text,
		$replacement = '_',
		$characters = null,
		$numChars = 200,
		$keepCaseIntact = false)
	{
		if (!isset($text)) {
			throw new Q_Exception_RequiredField(array('field' => 'text'));
		}
		if (!isset($characters)) {
			$characters = '/[^\p{L}0-9]+/u';
			if (class_exists('Q_Config')) {
				$characters = Q_Config::get('Db', 'normalize', 'characters', $characters);
			}
		}
		if (!$numChars) {
			$numChars = 200;
		}
		if (!isset($replacement)) {
			$replacement = '_';
			if (class_exists('Q_Config')) {
				$replacement = Q_Config::get('Db', 'normalize', 'replacement', $replacement);
			}
		}
		if (!$keepCaseIntact) {
			$text = mb_strtolower($text, 'UTF-8');
		}
		$result = preg_replace($characters, $replacement, $text);
		if (mb_strlen($result) > $numChars) {
			$result = substr($result, 0, $numChars - 11) . '_' 
					  . self::hashCode(substr($result, $numChars - 11));
		}
		return $result;
	}
	/**
	 * Converts the first character of a string to upper case.
	 * @method ucfirst
	 * @static
	 * @param {string} $string
	 * @param {string} [$encoding='UTF-8']
	 * @return {string}
	 */
	static function ucfirst($string, $encoding = 'UTF-8')
	{
		$strlen = mb_strlen($string, $encoding);
		$firstChar = mb_substr($string, 0, 1, $encoding);
		$then = mb_substr($string, 1, $strlen - 1, $encoding);
		return mb_strtoupper($firstChar, $encoding) . $then;
	}
	/**
	 * Converts to uppercase the first character of each word in the string.
	 * @method ucwords
	 * @static
	 * @param {string} $string String
	 * @param {string} [$encoding='UTF-8'] encoding
	 * @return {string}
	 */
	static function ucwords($string, $encoding='UTF-8')
	{
		$string = mb_convert_case($string, MB_CASE_TITLE, $encoding);
		return $string;
	}
	/**
	 * Hashes text in a standard way. It uses md5, which is fast and irreversible,
	 * so it's good for things like indexes, but not for obscuring information.
	 * @method hash
	 * @static
	 * @param {string} $test
	 * @return {string}
	 */
	static function hash($text)
	{
		return md5(Db::normalize($text));
	}

	/**
	 * Cache-timing-safe variant of ord()
	 *
	 * @internal You should not use this directly from another application
	 *
	 * @param string $chr
	 * @return int
	 * @throws TypeError
	*/
	static function chrToInt($chr)
	{
		/* Type checks: */
		if (!is_string($chr)) {
			throw new TypeError('Argument 1 must be a string, ' . gettype($chr) . ' given.');
		}
		/** @var array<int, int> $chunk */
		$chunk = unpack('C', $chr);
		return (int) ($chunk[1]);
	}

    /**
	 * Safe string length
	 *
	 * @internal You should not use this directly from another application
	 *
	 * @ref mbstring.func_overload
	 *
	 * @param string $str
	 * @return int
	*/
	static function strlen($str)
	{
		return (int) (
			self::isMbStringOverride()
				? mb_strlen($str, '8bit')
				: strlen($str)
		);
	}

	/**
	 * Returns whether or not mbstring.func_overload is in effect.
	 *
	 * @internal You should not use this directly from another application
	 *
	 * @return bool
	*/
	protected static function isMbStringOverride()
	{
		static $mbstring = null;

		if ($mbstring === null) {
			$mbstring = extension_loaded('mbstring')
			&& (ini_get('mbstring.func_overload') & MB_OVERLOAD_STRING);
		}
		/** @var bool $mbstring */
		return $mbstring;
	}

	/**
	 * Does a diff similar to array_diff but recursive
	 * Taken from https://stackoverflow.com/a/29526501/467460
	 * @method recursiveDiff
	 * @static
	 * @param {array} $arr1
	 * @param {array} $arr2
	 * @return {$array}
	 */
	static function recursiveDiff($arr1, $arr2)
	{
		$outputDiff = array();
		foreach ($arr1 as $key => $value) {
			// if the key exists in the second array, recursively call this function 
			// if it is an array, otherwise check if the value is in arr2
			if (array_key_exists($key, $arr2)) {
				if (is_array($value)) {
					$recursiveDiff = self::recursiveDiff($value, $arr2[$key]);
					if (count($recursiveDiff)) {
						$outputDiff[$key] = $recursiveDiff;
					}
				} else if (!in_array($value, $arr2)) {
					$outputDiff[$key] = $value;
				}
			} else if (!in_array($value, $arr2)) {
				// if the key is not in the second array, check if the value is in 
				// the second array (this is a quirk of how array_diff works)
				$outputDiff[$key] = $value;
			}
		}
		return $outputDiff;
	}

	/**
	 * A polyfill for hash_equals
	 * @param string $a
	 * @param string $b
	 *
	 * @return bool
	*/
	static function hashEquals($a, $b)
	{
		if (is_callable('hash_equals')) {
			// PHP 5.6
			return hash_equals($a, $b);
		}
		try {
			if (class_exists('ParagonIE_Sodium_Core_Util')) {
				// sodium_compat
				try {
					return ParagonIE_Sodium_Core_Util::hashEquals($a, $b);
				} catch (SodiumException $ex) {

				}
			}
			// Home-grown polyfill:
			$d = 0;
			/** @var int $len */
			$len = self::strlen($a);
			if ($len !== self::strlen($b)) {
				return false;
			}
			for ($i = 0; $i < $len; ++$i) {
				$d |= self::chrToInt($a[$i]) ^ self::chrToInt($b[$i]);
			}

			if ($d !== 0) {
				return false;
			}

			return $a === $b;
		} catch (TypeError $ex) {
			// Safe bet: Fail closed
			return false;
		}
	}
	
	/**
	 * Replace any line breaks with CRLF characters 
	 * @method lineBreaks
	 * @static
	 * @param {string} $input
	 * @param {string} [$out="\r\n"] What to use in the output
	 */
	static function lineBreaks($input, $out = "\r\n")
	{
		$input = str_replace("\n", "\r\n", $input);
		$input = str_replace("\r\r\n", "\r\n", $input);
		$input = str_replace("\r", "\r\n", $input);
		$input = str_replace("\r\n\n", "\r\n", $input);
		if ($out != "\r\n") {
			$input = str_replace("\r\n", $out);
		}
		return $input;
	}

	/**
	 * Get the lines from a csv file.
	 * You may want to use str_getcsv($line, ',') to parse each line further.
	 * But, warning: this strips enclosure characters from lines.
	 * You may want to just use the 
	 * @method csvLines
	 * @param {string} $input
	 * @param {string} [$enclosure='"']
	 * @param {string} [$escape="\\"]
	 * @param {string|true} [$lineBreak="\n"] Pass true to work with line breraks
	 *  consisting of either "\r", "\n" or "\r\n"
	 * @return array
	 */
	static function csvLines(
		$input, 
		$enclosure = '"', 
		$escape = "\\", 
		$lineBreak = "\n")
	{
		if ($lineBreak === true) {
			$input = self::lineBreaks($input, "\n");
			$lineBreak = "\n";
		}
		$result = array();
		$lines = str_getcsv($input, $lineBreak, $enclosure, $escape);
		foreach ($lines as $line) {
			if ($line = trim($line)) {
				$result[] = $line;
			}
		}
		return $result;
	}
	
	/**
	 * @method csv
	 * @static
	 * @param {string} $input
	 * @param {string} [$delimiter=","]
	 * @param {boolean} [$skipEmptyLines=true]
	 * @param {boolean} [$trimFields=true]
	 */
	static function csv (
		$input,
		$delimiter = ",",
		$skipEmptyLines = true,
		$trimFields = true)
	{
		$r = '{{-=csv=-}}';
	    $enc = preg_replace('/(?<!")""/', $r, $input);
	    $enc = preg_replace_callback(
	        '/"(.*?)"/s',
	        function ($field) {
	            return urlencode(utf8_encode($field[1]));
	        },
	        $enc
	    );
	    $lines = preg_split($skipEmptyLines ? ($trimFields ? '/( *\R)+/s' : '/\R+/s') : '/\R/s', $enc);
		$res1 = array();
		foreach ($lines as $line) {
			$res2 = array();
            $fields = $trimFields 
				? array_map('trim', explode($delimiter, $line))
				: explode($delimiter, $line);
			foreach ($fields as $field) {
				$res2[] = str_replace($r, '"', utf8_decode(urldecode($field)));
			}
			$res1[] = $res2;
		}
		return $res1;
	}

	/**
	 * Removes invisible UNICODE characters from text
	 * @method removeInvisibleCharacters
	 * @static
	 * @param {string} $input
	 * @return {string}
	 */
	static function removeInvisibleCharacters($input)
	{
		$pattern = '/[\x{200B}\x{200C}\x{200D}\x{2060}\x{202E}\x{202D}\x{202A}\x{202B}\x{202C}\x{2066}\x{2067}\x{2068}\x{2069}\x{FEFF}\x{00AD}]/u';
		return preg_replace($pattern, '', $input);
	}

	/**
	 * Generates a Universally Unique IDentifier, version 4.
	 * This function generates a truly random UUID.
	 * @method uuid
	 * @static
	 * @see http://tools.ietf.org/html/rfc4122#section-4.4
	 * @see http://en.wikipedia.org/wiki/UUID
	 * @return {string} A UUID, made up of 32 hex digits and 4 hyphens.
	 */
	static function uuid() {
		
		if (!self::$urand) {
			self::$urand = @fopen ( '/dev/urandom', 'rb' );
		}

		$pr_bits = false;
		if (is_callable('random_bytes')) {
			$pr_bits .= random_bytes(16);
		} elseif (is_resource ( self::$urand )) {
			$pr_bits .= @fread ( self::$urand, 16 );
		}
		if (! $pr_bits) {
			$fp = @fopen ( '/dev/urandom', 'rb' );
			if ($fp !== false) {
				$pr_bits .= @fread ( $fp, 16 );
				@fclose ( $fp );
			} else {
				// If /dev/urandom isn't available (eg: in non-unix systems), use mt_rand().
				$pr_bits = "";
				for($cnt = 0; $cnt < 16; $cnt ++) {
					$pr_bits .= chr ( mt_rand ( 0, 255 ) );
				}
			}
		}
		$time_low = bin2hex ( substr ( $pr_bits, 0, 4 ) );
		$time_mid = bin2hex ( substr ( $pr_bits, 4, 2 ) );
		$time_hi_and_version = bin2hex ( substr ( $pr_bits, 6, 2 ) );
		$clock_seq_hi_and_reserved = bin2hex ( substr ( $pr_bits, 8, 2 ) );
		$node = bin2hex ( substr ( $pr_bits, 10, 6 ) );
		
		/**
		 * Set the four most significant bits (bits 12 through 15) of the
		 * time_hi_and_version field to the 4-bit version number from
		 * Section 4.1.3.
		 * @see http://tools.ietf.org/html/rfc4122#section-4.1.3
		 */
		$time_hi_and_version = hexdec ( $time_hi_and_version );
		$time_hi_and_version = $time_hi_and_version >> 4;
		$time_hi_and_version = $time_hi_and_version | 0x4000;
		
		/**
		 * Set the two most significant bits (bits 6 and 7) of the
		 * clock_seq_hi_and_reserved to zero and one, respectively.
		 */
		$clock_seq_hi_and_reserved = hexdec ( $clock_seq_hi_and_reserved );
		$clock_seq_hi_and_reserved = $clock_seq_hi_and_reserved >> 2;
		$clock_seq_hi_and_reserved = $clock_seq_hi_and_reserved | 0x8000;
		
		return sprintf ( '%08s-%04s-%04x-%04x-%012s', $time_low, $time_mid, $time_hi_and_version, $clock_seq_hi_and_reserved, $node );
	}
	
	/**
	 * Takes parts of a string
	 * @method parts
	 * @static
	 * @param {string} $source the string to split by the separator
	 * @param {integer} $ofset just like in array_slice
	 * @param {integer} $length just like in array_slice
	 * @param {string} $separator the separator, defaults to '/'
	 * @return {string} the extracted parts, joined together again by the separator
	 */
	static function parts($source, $offset, $length = null, $separator = '/')
	{
		return implode($separator, array_slice(explode($separator, $source), $offset, $length));
	}

	static function socket($ip, $port, &$errno, &$errstr, $timeout = null)
	{
		if (isset(self::$sockets[$ip][$port])) {
			return self::$sockets[$ip][$port];
		}
		return self::$sockets[$ip][$port] = @fsockopen($ip, $port, $errno, $errstr, $timeout);
	}
	
	/**
 	 * Sends a post and returns right away.
 	 * In the url being called, make sure it ignores user aborts.
	 * For example, in PHP call ignore_user_abort(true) at the top of that script.
	 * @method postAsync
	 * @static
	 * @param {string|array} $uri The url to post to
	 * @param {array} $params An associative array of params
	 * @param {string} [$user_agent=null] The user-agent string to send. 
	 *  If null, is replaced by default of "Mozilla/5.0 ..."
	 *  If false, not sent.
	 * @param {integer} [$timeout=30] number of seconds before timeout, defaults to 30 if you pass null
	 * @param {boolean} [$throwIfRefused=false] Pass true here to throw an exception whenever Node process is not running or refuses the request
	 * @param {boolean} [$closeSocket=false] Pass true to close the socket after sending. The default is to do HTTP pipelining.
	 * @return {boolean} Returns whether the post succeeded.
	 */
	static function postAsync(
		$uri,
		$params,
		$user_agent = null,
		$timeout = Q_UTILS_CONNECTION_TIMEOUT,
		$throwIfRefused = false,
		$closeSocket = false)
	{
		if (!is_array($params)) {
			throw new Exception("\$params must be an array");
		}
		$post_string = http_build_query($params);
		
		$headers = array();
		$ip = null;
		if (is_array($uri)) {
			$url = $uri[0];
			if (isset($uri[1])) {
				$ip = $uri[1];
			}
		} else {
			$url = $uri;
		}
		$parts = parse_url($url);		
		$host = $parts['host'];
		if (!isset($ip)) $ip = $host;
		$request_uri = isset($parts['path']) ? $parts['path'] : '';
		if (!empty($parts['query'])) $request_uri .= "?".$parts['query'];
		$port = !empty($parts['port']) ? ':'.$parts['port'] : '';
		$url = $parts['scheme']."://".$ip.$port.$request_uri;

		if (empty($parts['path'])) $parts['path'] = '/';
		$headers[] = "POST " . $parts['path'] . " HTTP/1.1";
		$headers[] = "Host: ".$host;
		$headers[] = "Content-Type: application/x-www-form-urlencoded";
		$headers[] = "Content-Length: " . strlen($post_string) . "";
		if ($user_agent !== false) {
			if (is_null($user_agent)) {
				$user_agent = 'Mozilla/5.0 (Windows; U; Windows NT 5.1; en-US; rv:1.8.1.9) Gecko/20071025 Firefox/2.0.0.9';
			}
			$headers[] ="User-Agent: $user_agent";
		}
		$out = implode("\r\n", $headers);
		$out .= "\r\nConnection: " . ($closeSocket ? 'Close' : 'Keep-Alive');
		$out .= "\r\n\r\n";
		if (isset($post_string))
			$out .= $post_string;

		$port = isset($parts['port']) ? $parts['port'] : 80;
		$fp = self::socket($ip, $port, $errno, $errstr, $timeout);
		if (!$fp) {
			if ($throwIfRefused) {
				$app = Q::app();
				throw new Q_Exception("PHP couldn't open a socket to " . $url . " (" . $errstr . ") Go to scripts/$app and run node $app.js");
			}
			return false;
		}
		$result = (fwrite($fp, $out) !== false);
		$result = $result && fflush($fp);
		$result = $result && fclose($fp);
		self::$sockets[$ip][$port] = null;
		return $result;
	}

		/**
 	 * Sends an asynchronous HTTP-style POST request over a Unix domain socket
 	 * and returns immediately.
 	 * The receiving script should ignore user aborts if it needs to complete
 	 * processing regardless of client connection state.
	 * For example, in PHP call ignore_user_abort(true) at the top of that script.
	 *
	 * This method uses HTTP framing but communicates over a Unix socket
	 * instead of TCP. It is intended for internal communication with
	 * a local Node.js process listening on a socket such as
	 * "/run/qbix/<app>.sock".
	 *
	 * @method postAsyncSocket
	 * @static
	 * @param {string} $socketPath Absolute filesystem path to the Unix socket
	 * @param {string} $path The HTTP path to post to (e.g. "/Q/node")
	 * @param {array} $params An associative array of params
	 * @param {string} [$user_agent=null] The user-agent string to send.
	 *  If null, replaced by default of "Mozilla/5.0".
	 *  If false, not sent.
	 * @param {integer} [$timeout=30] Number of seconds before timeout.
	 *  Defaults to Q_UTILS_CONNECTION_TIMEOUT if null.
	 * @param {boolean} [$throwIfRefused=false] Pass true to throw an exception
	 *  if the socket cannot be opened or the request is refused.
	 * @param {boolean} [$closeSocket=false] Pass true to close the socket
	 *  after sending. The default is to use HTTP keep-alive semantics.
	 * @return {boolean} Returns whether the post succeeded.
	 */
	static function postAsyncSocket(
		$socketPath,
		$path,
		$params,
		$user_agent = null,
		$timeout = Q_UTILS_CONNECTION_TIMEOUT,
		$throwIfRefused = false,
		$closeSocket = false)
	{
		if (!is_array($params)) {
			throw new Exception("\$params must be an array");
		}

		$post_string = http_build_query($params);

		if (empty($path)) {
			$path = '/';
		}

		$headers = array();
		$headers[] = "POST $path HTTP/1.1";
		$headers[] = "Host: localhost";
		$headers[] = "Content-Type: application/x-www-form-urlencoded";
		$headers[] = "Content-Length: " . strlen($post_string);

		if ($user_agent !== false) {
			if (is_null($user_agent)) {
				$user_agent = 'Mozilla/5.0';
			}
			$headers[] = "User-Agent: $user_agent";
		}

		$out = implode("\r\n", $headers);
		$out .= "\r\nConnection: " . ($closeSocket ? 'Close' : 'Keep-Alive');
		$out .= "\r\n\r\n";
		$out .= $post_string;

		$fp = @stream_socket_client(
			"unix://".$socketPath,
			$errno,
			$errstr,
			$timeout
		);

		if (!$fp) {
			if ($throwIfRefused) {
				throw new Q_Exception(
					"PHP couldn't open Unix socket $socketPath ($errstr)"
				);
			}
			return false;
		}

		$result = (fwrite($fp, $out) !== false);
		$result = $result && fflush($fp);
		$result = $result && fclose($fp);

		return $result;
	}

	/**
	 * Issues a POST request, and returns the response
	 * @method post
	 * @static
	 * @param {string|array} $url The URL to post to
	 *  This can also be an array of ($url, $ip) to send the request
	 *  to a particular IP, while retaining the hostname and request URI
	 * @param {array|string} $data The data content to post or an array of ($field => $value) pairs
	 * @param {string} [$user_agent=null] The user-agent string to send. Defaults to Mozilla.
	 * @param {array} [$curl_opts=array()] Any curl options you want define obviously. These options will rewrite default.
	 * @param {string|array} [$header=null] Set the headers, if any, here instead of curl_opts
	 * @param {integer} [$timeout=30] number of seconds before timeout, defaults to 30 if you pass null
	 * @param {callable} [$callback=null] Optional callback invoked with ($ch, $result)
	 * @param {boolean} [$returnHandle=false] Whether to return the curl handle instead of executing
	 * @return {string|false|resource} The response, false if not received, or curl handle if requested
	 * 
	 * **NOTE:** *The function waits for it, which might take a while! Consider using startBarch()*
	 */
	static function post (
		$url,
		$data,
		$user_agent = null,
		$curl_opts = array(),
		$header = null,
		$timeout = Q_UTILS_CONNECTION_TIMEOUT,
		$callback = null,
		$returnHandle = false
	) {
		return self::request('POST', $url, $data, $user_agent, $curl_opts, $header, $timeout, $callback, $returnHandle);
	}

	/**
	 * Issues a PUT request, and returns the response
	 * @method put
	 * @static
	 * @param {string|array} $url The URL to post to
	 *  This can also be an array of ($url, $ip) to send the request
	 *  to a particular IP, while retaining the hostname and request URI
	 * @param {array|string} $data The data content to post or an array of ($field => $value) pairs
	 * @param {string} [$user_agent=null] The user-agent string to send. Defaults to Mozilla.
	 * @param {array} [$curl_opts=array()] Any curl options you want define obviously. These options will rewrite default.
	 * @param {string|array} [$header=null] Set the headers, if any, here instead of curl_opts
	 * @param {integer} [$timeout=30] number of seconds before timeout, defaults to 30 if you pass null
	 * @param {callable} [$callback=null] Optional callback invoked with ($ch, $result)
	 * @param {boolean} [$returnHandle=false] Whether to return the curl handle instead of executing
	 * @return {string|false|resource} The response, false if not received, or curl handle if requested
	 *
	 * **NOTE:** *The function waits for it, which might take a while! Consider using startBarch()*
	 */
	static function put (
		$url,
		$data,
		$user_agent = null,
		$curl_opts = array(),
		$header = null,
		$timeout = Q_UTILS_CONNECTION_TIMEOUT,
		$callback = null,
		$returnHandle = false
	) {
		return self::request('PUT', $url, $data, $user_agent, $curl_opts, $header, $timeout, $callback, $returnHandle);
	}

	/**
	 * Issues a GET request, and returns the response
	 * @method get
	 * @static
	 * @param {string|array} $url The URL to get
	 *  This can also be an array of ($url, $ip) to send the request
	 *  to a particular IP, while retaining the hostname and request URI
	 * @param {string} [$user_agent=null] The user-agent string to send. Defaults to Mozilla.
	 * @param {array} [$curl_opts=array()] Any curl options you want define obviously. These options will rewrite default.
	 * @param {string|array} [$header=null] Set the headers, if any, here instead of curl_opts
	 * @param {integer} [$timeout=30] number of seconds before timeout, defaults to 30 if you pass null
	 * @param {callable} [$callback=null] Optional callback invoked with ($ch, $result)
	 * @param {boolean} [$returnHandle=false] Whether to return the curl handle instead of executing
	 * @return {string|false|resource} The response, false if not received, or curl handle if requested
	 * 
	 * **NOTE:** *The function waits for it, which might take a while! Consider using startBarch()*
	 */
	static function get (
		$url,
		$user_agent = null,
		$curl_opts = array(),
		$header = null,
		$timeout = Q_UTILS_CONNECTION_TIMEOUT,
		$callback = null,
		$returnHandle = false
	) {
		return self::request('GET', $url, null, $user_agent, $curl_opts, $header, $timeout, $callback, $returnHandle);
	}

	/**
	 * Start batching HTTP requests, or switch to an existing batch.
	 * Can also be used to start and switch between concurrent batches.
	 * @method batchUse
	 * @param {string} [$batchName=''] You can pass a batch name here, to handle concurrent batching flows
	 * @static
	 */
	static function batchUse($batchName = '')
	{
		if (!empty(self::$batching[$batchName])) {
			throw new Q_Exception("Nested batching not supported");
		}
		self::$batchName = $batchName;
		self::$batching[$batchName] = true;
		if (empty(self::$batchQueue[$batchName])) {
			self::$batchQueue[$batchName] = array();
		}
	}

	/**
	 * Execute batched HTTP requests all at once.
	 * Use this to 
	 * @method batchExecute
	 * @param {string} [$batchName=''] You can pass a batch name here, to handle concurrent batching flows
	 * @static
	 * @return {array} The array of response bodies, keyed by batch index
	 */
	static function batchExecute($batchName = '')
	{
		if (empty(self::$batching[$batchName])) {
			return array();
		}

		self::$batching[$batchName] = false;

		if (empty(self::$batchQueue[$batchName])) {
			return array();
		}

		$paramsArray = array();
		foreach (self::$batchQueue[$batchName] as $i => $item) {
			$paramsArray[$i] = $item['params'];
		}

		$resultsInfo = array();

		// Bodies come back as return value, infos by reference
		$results = self::requestMulti($paramsArray, $resultsInfo);

		foreach ($results as $i => $body) {
			$cb = self::$batchQueue[$batchName][$i]['callback'];
			if ($cb && is_callable($cb)) {
				try {
					call_user_func(
						$cb,
						isset($resultsInfo[$i]) ? $resultsInfo[$i] : array(),
						$body
					);
				} catch (Exception $e) {
					error_log($e);
				}
			}
		}

		self::$batchQueue[$batchName] = array();
		return $results;
	}

	/**
	 * Cancel batched HTTP requests on named batch.
	 * @method batchCancel
	 * @param {string} [$batchName=''] You can pass a batch name here, to handle concurrent batching flows
	 * @static
	 * @return {array} The array of response bodies, keyed by batch index
	 */
	static function batchCancel($batchName = '')
	{
		if (empty(self::$batching[$batchName])
		or empty(self::$batchQueue[$batchName])) {
			return array();
		}
		self::$batching[$batchName] = false;
		self::$batchQueue[$batchName] = array();
		return $results;
	}

	/**
	 * Issues multiple HTTP requests via curl_multi, and returns the responses
	 * @method requestMulti
	 * @static
	 * @param {array} $paramsArray An array where each entry is an array of parameters to ::request
	 *   Can be an associative array, in which case the results will match by key.
	 * @return {array} The array of results from curl_multi_getcontent, with keys matching $paramsArray.
	 */
	static function requestMulti($paramsArray, &$resultsArray = array())
	{
		if (!function_exists('curl_multi_init')) {
			throw new Q_Exception("requestMulti requires curl_multi");
		}

		$mh = curl_multi_init();
		$pipe = defined('CURLPIPE_MULTIPLEX') ? CURLPIPE_MULTIPLEX : 0;
		curl_multi_setopt($mh, CURLMOPT_PIPELINING, $pipe);

		$handles = array();

		foreach ($paramsArray as $k => $params) {
			if (!is_array($params)) {
				throw new Q_Exception("requestMulti: each entry must be an array of request() params");
			}

			// Normalize to positional array
			$params = array_values($params);

			// Ensure at least 9 parameters
			for ($i = count($params); $i < 9; ++$i) {
				$params[$i] = null;
			}

			// Force $returnHandle = true (index 8)
			$params[8] = true;

			// NOTE: requestMulti() always forces $returnHandle=true
			// so that batching never intercepts curl_multi internals
			$ch = call_user_func_array(array('Q_Utils', 'request'), $params);

			if (!$ch || !self::isCurlHandle($ch)) {
				throw new Q_Exception("requestMulti: request() did not return a curl handle");
			}

			$handles[$k] = $ch;
			curl_multi_add_handle($mh, $ch);
		}

		// Execute all requests safely
		do {
			do {
				$status = curl_multi_exec($mh, $active);
			} while ($status === CURLM_CALL_MULTI_PERFORM);

			if ($active) {
				$rc = curl_multi_select($mh, 1.0);
				if ($rc === -1) {
					// Prevent busy loop if no file descriptors are ready
					usleep(1000);
				}
			}
		} while ($active && $status === CURLM_OK);

		// Collect results
		$results = array();
		foreach ($handles as $k => $ch) {
			$results[$k] = curl_multi_getcontent($ch);
			$resultsArray[$k] = array_merge(
				curl_getinfo($ch),
				array(
					'index' => $k,
					'errno' => curl_errno($ch),
					'error' => curl_error($ch)
				)
			);
			curl_multi_remove_handle($mh, $ch);
			curl_close($ch);
		}

		curl_multi_close($mh);
		return $results;
	}

	/**
	 * Names the request headers that carry a credential, which request()
	 * must not let a redirect carry to another host.
	 *
	 * A header counts when its name contains auth, key, token, secret, pass,
	 * sig (sign, signature), hmac, jwt, bearer, session, cookie or credential
	 * (Api-Key, X-Api-Key, X-Goog-Api-Key, Proxy-Authorization, X-Auth-Token,
	 * X-Q-HMAC, X-Hub-Signature, ...), or is listed
	 * in the Q/curl/credentialHeaders config. Authorization and Cookie are
	 * left out when $curlStripsAuth and libcurl is 7.83.0 or later: that
	 * libcurl withholds them itself from a hop to another host, port or
	 * scheme, so those requests may keep following redirects.
	 * @method credentialHeaders
	 * @static
	 * @param {array} $headerLines Lines like "Name: value"
	 * @param {boolean} [$curlStripsAuth=true] Whether the request goes through curl
	 * @return {array} The names of the credential headers found, lowercased
	 */
	static function credentialHeaders($headerLines, $curlStripsAuth = true)
	{
		$extra = array_map('strtolower',
			(array)Q_Config::get('Q', 'curl', 'credentialHeaders', array())
		);
		if ($curlStripsAuth && function_exists('curl_version')) {
			$v = curl_version();
			$curlStripsAuth = !empty($v['version_number'])
				&& $v['version_number'] >= 0x075300;
		} else {
			$curlStripsAuth = false;
		}
		$found = array();
		foreach ((array)$headerLines as $line) {
			$pos = strpos((string)$line, ':');
			if (!$pos) {
				continue;
			}
			$name = strtolower(trim(substr($line, 0, $pos)));
			if ($curlStripsAuth
			&& ($name === 'authorization' || $name === 'cookie')) {
				continue;
			}
			if (in_array($name, $extra, true) || preg_match(
				'/auth|key|token|secret|pass|sig|hmac|jwt|bearer|session|cookie|credential/',
				$name
			)) {
				$found[] = $name;
			}
		}
		return array_values(array_unique($found));
	}

	/**
	 * Names the fields of a request body that carry a credential, such as
	 * the apiKey that Websites_News_Newsapi and Websites_News_Eventregistry
	 * post. curl resends a POST body on a 307 or 308 redirect to whatever
	 * host the Location names, so request() does not follow redirects for
	 * such a body.
	 *
	 * Field names are split into words (apiKey, api_key, api-key, X.apiKey
	 * all give "key"), and a field counts when a word is one of key, apikey,
	 * token, secret, password, passwd, pass, passphrase, auth, authorization,
	 * credential(s), sig, signature, hmac, jwt, bearer, session, sessionid or
	 * cookie, or its whole name is listed in the Q/curl/credentialFields
	 * config. Whole words, unlike the header check, because body fields are
	 * many and freely named: "keywords" or "design" must not count.
	 * @method credentialFields
	 * @static
	 * @param {array|string} $data An array of fields, or a urlencoded or JSON string
	 * @return {array} The names of the credential fields found, as given
	 */
	static function credentialFields($data)
	{
		if (is_string($data)) {
			$trimmed = trim($data);
			if ($trimmed === '') {
				return array();
			}
			$decoded = null;
			if ($trimmed[0] === '{' || $trimmed[0] === '[') {
				$decoded = json_decode($trimmed, true);
			}
			if (!is_array($decoded)) {
				$decoded = array();
				parse_str($trimmed, $decoded);
			}
			$data = $decoded;
		}
		if (!is_array($data)) {
			return array();
		}
		$extra = array_map('strtolower',
			(array)Q_Config::get('Q', 'curl', 'credentialFields', array())
		);
		$words = array(
			'key', 'apikey', 'token', 'secret', 'password', 'passwd', 'pass',
			'passphrase', 'auth', 'authorization', 'credential', 'credentials',
			'sig', 'signature', 'hmac', 'jwt', 'bearer', 'session', 'sessionid',
			'cookie'
		);
		$found = array();
		$stack = array($data);
		while ($stack) {
			foreach (array_pop($stack) as $k => $v) {
				if (is_array($v)) {
					$stack[] = $v;
				}
				if (!is_string($k)) {
					continue;
				}
				if (in_array(strtolower($k), $extra, true)) {
					$found[] = $k;
					continue;
				}
				$split = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $k);
				$parts = preg_split('/[^a-z0-9]+/', strtolower($split), -1, PREG_SPLIT_NO_EMPTY);
				if (array_intersect($parts, $words)) {
					$found[] = $k;
				}
			}
		}
		return array_values(array_unique($found));
	}

	/**
	 * Issues an http request, and returns the response
	 * @method request
	 * @static
	 * @private
	 * @param {string} $method The http method to use
	 * @param {string|array} $url The URL to request
	 *  This can also be an array of ($url, $ip) to send the request
	 *  to a particular IP, while retaining the hostname and request URI
	 * @param {array|string} $data The data content to post or an array of ($field => $value) pairs
	 * @param {string} [$user_agent=null] The user-agent string to send. Defaults to Mozilla.
	 * @param {array} [$curl_opts=array()] Any curl options you want define obviously. These options will rewrite default.
	 * @param {string|array} [$header=null] Set the headers, if any, here instead of curl_opts
	 * @param {integer} [$timeout=30] number of seconds before timeout, defaults to 30 if you pass null
	 * @param {callable} [&$callback] Optionally pass something callable here, and it will be
	 *  called with the CURL handle before it's closed, if CURL was used.
	 * @param {boolean} [$returnHandle=false] Set to true to return the curl handle instead of executing it
	 * @return {string|false} The response, or false if not received
	 *
	 * Only http and https URLs are requested, on the first hop (unless
	 * $curl_opts sets CURLOPT_PROTOCOLS_STR or CURLOPT_PROTOCOLS) and on
	 * every redirect. Redirects are not followed at all when a header names
	 * a credential (see credentialHeaders()), when $curl_opts sets
	 * CURLOPT_COOKIE, or when a non-GET body has a credential field (see
	 * credentialFields()): the 3xx response is returned instead. Pass
	 * CURLOPT_UNRESTRICTED_AUTH => true in $curl_opts to follow anyway,
	 * sending those headers and that body to every hop.
	 *
	 * **NOTE:** *The function waits for it, which might take a while! But you can call startBatch()*
	 */
	static function request(
		$method,
		$uri,
		$data = null,
		$user_agent = null,
		$curl_opts = array(),
		$header = null,
		$timeout = Q_UTILS_CONNECTION_TIMEOUT,
		$callback = null,
		$returnHandle = false
	) {
		// FIX 1: only batch logical requests, never internal plumbing
		$batchName = self::$batchName;
		if (!empty(self::$batching[$batchName]) && !$returnHandle) {
			$index = count(self::$batchQueue[$batchName]);

			// FIX 2: strip callback from params; batchExecute owns callbacks
			$args = func_get_args();
			$args[7] = null; // remove callback from request params

			self::$batchQueue[$batchName][] = array(
				'params' => $args,
				'callback' => $callback
			);
			return $index;
		}

		$method = strtoupper($method);
		if (!isset($user_agent)) {
			$user_agent = Q_Config::expect('Q', 'curl', 'userAgent');
		}
		$ip = null;
		if (is_array($uri)) {
			$url = $uri[0];
			if (isset($uri[1])) {
				$ip = $uri[1];
			}
		} else {
			$url = $uri;
		}

		if (!is_array($curl_opts)) {
			$curl_opts = array();
		}

		// A string of header lines used to reach neither curl nor the
		// redirect check below: split it into lines like the array
		// form, so the caller's headers are sent and checked.
		if (is_string($header)) {
			$header = trim($header) === ''
				? null
				: preg_split('/\r\n|\n/', trim($header));
		}

		$parts = parse_url($url);
		$scheme = strtolower((string)Q::ifset($parts, 'scheme', ''));
		$host = $parts['host'];
		if (!isset($ip)) $ip = $host;
		$request_uri = isset($parts['path']) ? $parts['path'] : '/';
		$port = isset($parts['port']) ? ':'.$parts['port'] : '';
		$url = $parts['scheme']."://".$ip.$port.$request_uri;
		if (!empty($parts['query'])) {
			$url .= '?' . $parts['query'];
		}

		if (Q::isAssociative($header)) {
			$temp = array();
			foreach ($header as $k => $v) {
				$parts = explode('-', $k);
				$parts = array_map('strtolower', $parts);
				$parts = array_map('ucfirst', $parts);
				$k = implode('-', $parts);
				$temp[] = "$k: $v";
			}
			$header = $temp;
		}

		$headers = array("Host: ".$host);
		$found = false;
		$h = null;

		if (is_array($header)) {
			foreach ($header as $h) {
				if (Q::startsWith($h, 'Content-Type:')) {
					$found = true;
					break;
				}
			}
		}

		if (isset($header) and is_array($header)
		and $h === 'Content-Type: multipart/form-data') {
			if (function_exists('curl_init')) {
				$dataContent = $data;
			} else {
				list($contentType, $dataContent) = self::multipartFormData($data);
			}
		} else {
			if (is_array($data)) {
				$dataContent = http_build_query($data, '', '&');
			} else {
				$dataContent = is_string($data) ? $data : '';
			}
		}

		if (is_array($header)) {
			foreach ($header as $h2) {
				if (preg_match("/[^._ :;.,\/\"'?!(){}[\]@<>=\-+*#$&`|~\\^%a-zA-Z0-9]/", $h2)) {
					throw new Q_Exception_WrongType(array(
						'field' => 'header',
						'type' => 'valid HTTP header'
					));
				}
			}
		}

		if (!isset($header) or is_array($header)) {
			$headers[] = "User-Agent: $user_agent";
			if (!isset($header)) {
				$header = array();
			}
			if ($data) {
				if ($method === 'GET') {
					$url = Q_Uri::fixUrl("$url?$data");
				} else {
					if (!$found) {
						$headers[] = "Content-Type: application/x-www-form-urlencoded";
					} else if ($h === 'Content-Type: application/json'
					and is_array($data)) {
						$dataContent = json_encode($data);
					}
					$foundContentLengthHeader = false;
					foreach ($header as $h) {
						if (Q::startsWith($h, 'Content-Length:')) {
							$foundContentLengthHeader = true;
						}
					}
					if (!$foundContentLengthHeader and is_string($dataContent)) {
						$headers[] = "Content-Length: " . strlen($dataContent);
					}
				}
			}
			if ($header) {
				if (Q::isAssociative($header)) {
					$h = array();
					foreach ($header as $k => $v) {
						$h[] = "$k: $v";
					}
					$header = $h;
				}
				$headers = array_merge($headers, $header);
			}
			$header = implode("\r\n", $headers);
		} else {
			$header = explode("\r\n", $header);
		}

		// Redirects: curl resends every CURLOPT_HTTPHEADER line
		// to every hop, so a header like Api-Key went wherever a Location
		// pointed, on any protocol curl speaks. Hops are limited to http and
		// https, and a request carrying a credential header is not
		// redirected at all unless the caller sets CURLOPT_UNRESTRICTED_AUTH.
		// Authorization and Cookie are left to curl, which drops them on a
		// change of host, port or scheme since 7.83.0.
		$sentHeaders = array_merge(
			$headers,
			is_array($header) ? $header : explode("\r\n", (string)$header)
		);
		$credentialHeaders = self::credentialHeaders(
			$sentHeaders, function_exists('curl_init')
		);
		// CURLOPT_COOKIE is resent to every hop, whatever the host, unlike a
		// Cookie header line, so it counts as a credential header.
		if (defined('CURLOPT_COOKIE') && !empty($curl_opts[CURLOPT_COOKIE])) {
			$credentialHeaders[] = 'CURLOPT_COOKIE';
		}
		// A credential in the body (apiKey=...) goes to whatever host a 307
		// or 308 names; curl offers no way to follow 301-303 but not those,
		// so such a request is not redirected at all. A GET puts
		// $data in the query, which a redirect target does not inherit.
		$credentialFields = ($method !== 'GET' && $data)
			? self::credentialFields($data)
			: array();
		$followRedirects = (!$credentialHeaders && !$credentialFields)
			|| !empty($curl_opts[CURLOPT_UNRESTRICTED_AUTH]);

		// The first hop is limited to http and https like the redirects.
		// A caller that needs another scheme passes
		// CURLOPT_PROTOCOLS_STR (or CURLOPT_PROTOCOLS) in $curl_opts.

		if (function_exists('curl_init')) {
			$ch = curl_init();
			if (!$followRedirects) {
				$curl_opts[CURLOPT_FOLLOWLOCATION] = false;
			}
			if (!isset($curl_opts[CURLOPT_PROTOCOLS])
			and !(defined('CURLOPT_PROTOCOLS_STR')
				&& isset($curl_opts[CURLOPT_PROTOCOLS_STR]))) {
				if (defined('CURLOPT_PROTOCOLS_STR')) {
					$curl_opts[CURLOPT_PROTOCOLS_STR] = 'http,https';
				} else {
					$curl_opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
				}
			}
			$curl_opts = $curl_opts + array(
				CURLOPT_USERAGENT => $user_agent,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_HEADER => false,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_ENCODING => "",
				CURLOPT_AUTOREFERER => true,
				CURLOPT_CONNECTTIMEOUT => $timeout,
				CURLOPT_TIMEOUT => $timeout,
				CURLOPT_MAXREDIRS => 10,
			);
			if (defined('CURLOPT_REDIR_PROTOCOLS_STR')) {
				$curl_opts += array(CURLOPT_REDIR_PROTOCOLS_STR => 'http,https');
			} else {
				$curl_opts += array(
					CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS
				);
			}
			curl_setopt_array($ch, $curl_opts);

			switch ($method) {
				case 'GET':
					curl_setopt($ch, CURLOPT_URL, $url);
					break;
				default:
					curl_setopt_array($ch, array(
						CURLOPT_URL => $url,
						CURLOPT_POSTFIELDS => $dataContent,
						CURLOPT_CUSTOMREQUEST => $method
					));
					break;
			}

			if (!empty($headers)) {
				curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
			}

			if ($returnHandle) {
				return $ch;
			}

			$result = curl_exec($ch);

			if (!$result) {
				$error = curl_error($ch);
				if ($error) {
					throw new Exception($error);
				}
			}

			if ($callback and is_callable($callback)) {
				$info = curl_getinfo($ch);
				call_user_func($callback, $info, $result);
			}
			curl_close($ch);
		} else {
			if ($scheme !== 'http' && $scheme !== 'https') {
				throw new Q_Exception_WrongValue(array(
					'field' => 'url',
					'range' => 'an http or https URL'
				));
			}
			$context = stream_context_create(array(
				'http' => array(
					'method' => $method,
					'header' => $header,
					'content' => $dataContent,
					'follow_location' => $followRedirects ? 1 : 0,
					'max_redirects' => 10,
					'timeout' => $timeout
				)
			));
			$sock = fopen($url, 'rb', false, $context);
			if ($sock) {
				$result = '';
				while (!feof($sock)) {
					$result .= fgets($sock, 4096);
				}
				fclose($sock);
			}
		}

		return $result;
	}


	/**
	 * Generates multipart/form-data content, for
	 * non-curl-based calls to Q::request() variants
	 * @method multipartFormData
	 * @static
	 * @param {array} $postfields
	 * @return {array} array(contentType, body)
	 */
	static function multipartFormData($postfields)
	{
		$algos = hash_algos();
		$hashAlgo = null;
		foreach (array('sha1', 'md5') as $preferred) {
			if (in_array($preferred, $algos)) {
				$hashAlgo = $preferred;
				break;
			}
		}
		if ($hashAlgo === null) {
			list($hashAlgo) = $algos;
		}
		$boundary =
			'----------------------------' .
			substr(hash($hashAlgo, 'cURL-php-multiple-value-same-key-support' . microtime()), 0, 12);
		$body = array();
		$crlf = "\r\n";
		$fields = array();
		foreach ($postfields as $key => $value) {
			if (is_array($value)) {
				foreach ($value as $v) {
					$fields[] = array($key, $v);
				}
			} else {
				$fields[] = array($key, $value);
			}
		}
		foreach ($fields as $field) {
			list($key, $value) = $field;
			if (strpos($value, '@') === 0) {
				preg_match('/^@(.*?)$/', $value, $matches);
				list($dummy, $filename) = $matches;
				$body[] = '--' . $boundary;
				$body[] = 'Content-Disposition: form-data; name="' . $key . '"; filename="' . basename($filename) . '"';
				$body[] = 'Content-Type: application/octet-stream';
				$body[] = '';
				$body[] = file_get_contents($filename);
			} else {
				$body[] = '--' . $boundary;
				$body[] = 'Content-Disposition: form-data; name="' . $key . '"';
				$body[] = '';
				$body[] = $value;
			}
		}
		$body[] = '--' . $boundary . '--';
		$body[] = '';
		$contentType = 'multipart/form-data; boundary=' . $boundary;
		return array($contentType, join($crlf, $body));
	}

	/**
	 * Queries an external server. Expects json object with 
	 * either ['slots']['data'] or ['error'] fields filled
	 * @method queryExternal
	 * @static
	 * @param {string} $handler the handler to call
	 * @param {array} [$data=array()] Associative array of data of the message to send.
	 * @param {string|array} [$url=null] and url to query. Default to 'Q/web/appRootUrl' config value
	 * @return {mixed} The response from the server
	 */
	static function queryExternal($handler, $data = array(), $url = null)
	{
		if (!is_array($data)) {
			throw new Q_Exception_WrongType(array('field' => 'data', 'type' => 'array'));
		}
		$data['Q.ajax'] = 'json';
		$data['Q.slotNames'] = 'data';

		if ((!isset($url)) && !($url = Q_Config::get('Q', 'web', 'appRootUrl', false)))
			throw new Q_Exception("Root URL is not defined in Q_Utils::queryExternal");

		if (is_array($url)) {
			$server = array();
			$server[] = "{$url[0]}/action.php/$handler";
			if (isset($url[1])) $server[] = $url[1];
		} else {
			$server = "$url/action.php/$handler";
		}
		$response = self::post(
			$server,
			self::sign($data),
			null,
			array(),        // curl_opts
			null,           // header
			Q_UTILS_CONNECTION_TIMEOUT
		);
		if (empty($response)) {
			throw new Q_Exception("Utils::queryExternal: not sent");
		}
		$result = Q::json_decode($response, true);
		
		// TODO: check signature of returned data

		if (isset($result['errors'])) {
			throw new Q_Exception($result['errors']);
		}
		return isset($result['slots']['data']) ? $result['slots']['data'] : null;
	}

	/**
	 * Sends a query to Node.js internal server and gets the response
	 * This method shall make communications behind firewal
	 * @method queryInternal
	 * @static
	 * @param {string} $handler is used as 'Q/method' while querying $url 
	 * @param {array} [$data=array()] Associative array of data of the message to send.
	 * @param {string|array} [$url=null] and url to query. Default to 'Q/nodeInternal' config value and path '/Q_Utils/query'
	 * @return {mixed} The response from the server
	 */
	static function queryInternal($handler, $data = array(), $url = null)
	{
		if (!is_array($data)) {
			throw new Q_Exception_WrongType(array('field' => 'data', 'type' => 'array'));
		}

		if (!isset($url)) {
			$nodeh = Q_Config::get('Q', 'nodeInternal', 'host', null);
			$nodep = Q_Config::get('Q', 'nodeInternal', 'port', null);
			$url = $nodep && $nodeh ? "http://$nodeh:$nodep" : false;
		}

		if (!$url) {
			throw new Q_Exception("Q_Utils::queryInternal: the nodeInternal config is missing");
		}
		
		if (is_array($url)) {
			$server = array();
			$server[] = "{$url[0]}/$handler";
			if (isset($url[1])) $server[] = $url[1];
		} else {
			$server = "$url/$handler";
		}
		$response = self::post(
			$server,
			self::sign($data),
			null,
			array(),   // curl_opts
			null,
			Q_UTILS_CONNECTION_TIMEOUT
		);
		if (empty($response)) {
			throw new Q_Exception("Utils::queryInternal: not sent");
		}
		$result = Q::json_decode($response, true);

		// TODO: check signature of returned data

		// delete the above line to throw on error
		if (isset($result['errors'])) {
			$msg = is_array($result['errors'])
				? reset($result['errors'])
				: $result['errors'];
			throw new Q_Exception($msg);
		}
		return isset($result['data']) ? $result['data'] : null;
	}
	
	/**
	 * Sends an internal message to Node.js, optionally with a reply, webhook, or echo.
	 *
	 * If "Q.clientId" is in $_REQUEST, adds it into the data automatically.
	 *
	 * The third argument is an options array. For backward compatibility,
	 * passing a boolean here is treated as the legacy $throwIfRefused flag.
	 *
	 * @method sendToNode
	 * @static
	 * @param {array} $data Associative array to send. Must contain "Q/method" so
	 *   Node can dispatch on it.
	 * @param {string|array} [$url=null] URL or [url, ip] pair. Defaults to the
	 *   Q/nodeInternal socket, falling back to host:port.
	 * @param {array|boolean} [$options=array()] Options controlling the call:
	 * @param {boolean} [$options.throwIfRefused=false] Throw if Node is not
	 *   reachable or refuses the request.
	 * @param {boolean} [$options.reply=false] If true, wait for a synchronous
	 *   response from Node and return the parsed JSON. If false (default),
	 *   the call is fire-and-forget.
	 * @param {string|null} [$options.webhook=null] Either a full URL or a
	 *   relative route (e.g. "AI/webhook/transcription") that Node should POST
	 *   to when a delayed result is ready. Relative routes are expanded against
	 *   the current app's base URL.
	 * @param {mixed} [$options.echo=null] Opaque context that Node will return
	 *   untouched when firing the webhook. Useful for correlating async results
	 *   back to stream / user / workflow state without a lookup table. Signed
	 *   automatically so it can be validated on the way back in. Size-capped
	 *   by Q/ipc/echoMaxBytes (default 8192).
	 * @param {integer} [$options.timeout] Override Q_UTILS_INTERNAL_TIMEOUT.
	 * @return {mixed} When reply=false: true on successful dispatch, false if no
	 *   transport was reachable (or throws, per throwIfRefused). When reply=true:
	 *   the decoded JSON response body from Node.
	 */
	static function sendToNode($data, $url = null, $options = array())
	{
		if (!is_array($data)) {
			throw new Q_Exception_WrongType(array(
				'field' => 'data', 'type' => 'array'
			));
		}
		if (empty($data['Q/method'])) {
			throw new Q_Exception_RequiredField(array(
				'field' => 'Q/method'
			));
		}

		// Backward compat: boolean $options is legacy $throwIfRefused.
		if (is_bool($options)) {
			$options = array('throwIfRefused' => $options);
		} else if (!is_array($options)) {
			$options = array();
		}

		$throwIfRefused = (bool)Q::ifset($options, 'throwIfRefused', false);
		$webhook        = Q::ifset($options, 'webhook', null);
		$echo           = Q::ifset($options, 'echo', null);
		$job            = (bool)Q::ifset($options, 'job', false);
		$timeout        = Q::ifset($options, 'timeout', Q_UTILS_INTERNAL_TIMEOUT);

		$clientId = Q_Request::special('clientId', null);
		if (isset($clientId)) {
			$data['Q.clientId'] = $clientId;
		}

		// If the caller wants a correlation id, mint one here and embed it.
		$jobId = null;
		if ($job) {
			$jobId = 'job_' . self::randomHexString(16);
			$data['Q.jobId'] = $jobId;
		}

		// Webhook: accept full URL or relative route, expanded against base URL.
		if ($webhook !== null && $webhook !== '') {
			if (is_string($webhook) && !preg_match('/^https?:\/\//i', $webhook)) {
				$baseUrl = Q_Request::baseUrl();
				$webhook = rtrim($baseUrl, '/') . '/action.php/' . ltrim($webhook, '/');
			}
			$data['Q.webhook'] = $webhook;
		}

		// Echo: signed opaque context. Node returns it verbatim on webhook fire.
		if ($echo !== null) {
			$maxBytes = (int)Q_Config::get('Q', 'ipc', 'echoMaxBytes', 8192);
			$encoded  = is_string($echo) ? $echo : Q::json_encode($echo);
			if (strlen($encoded) > $maxBytes) {
				throw new Q_Exception(
					"Q_Utils::sendToNode: echo payload exceeds $maxBytes bytes "
					. "(got " . strlen($encoded) . "); store it and reference by id instead"
				);
			}
			$data['Q.echo'] = self::sign(array('echo' => $echo));
		}

		Q::event(
			'Q/Utils/sendToNode',
			array('data' => $data, 'url' => $url, 'options' => $options),
			'before'
		);

		// Determine socket path.
		$socketPath = Q_Config::get('Q', 'nodeInternal', 'socket', null);
		if (!$socketPath) {
			$app = Q::app();
			$socketPath = "/run/qbix/$app.sock";
		}
		$path = '/Q/node';

		$sent = false;

		// Try socket first.
		if ($socketPath && file_exists($socketPath)) {
			$sent = self::postAsyncSocket(
				$socketPath,
				$path,
				self::sign($data),
				null,
				$timeout,
				$throwIfRefused
			);
		}

		// Fallback to TCP.
		if ($sent === false) {
			$nodeh = Q_Config::get('Q', 'nodeInternal', 'host', null);
			$nodep = Q_Config::get('Q', 'nodeInternal', 'port', null);
			if ($nodeh && $nodep) {
				$url = "http://$nodeh:$nodep$path";
				$sent = self::postAsync(
					$url,
					self::sign($data),
					null,
					$timeout,
					$throwIfRefused
				);
			}
		}

		// If caller asked for a jobId, always return it (even if transport failed
		// but throwIfRefused was false — the caller can distinguish by the return
		// value type: string jobId means sent, false means nothing happened).
		if ($job) {
			return $sent ? $jobId : false;
		}
		return $sent;
	}

	/**
	 * Like array_unique but handles an array of arrays
	 * @method arrayUnique
	 * @static
	 * @param {array} $arr The input array
	 * @return {array} An array with only unique elements, preserving the order of the input array
	 */
	static function arrayUnique($arr) {
		return array_intersect_key($arr, array_unique(array_map('serialize', $arr)));
	}
	
	/**
	 * Unserializes session stored in PHP 5.2 and 5.3 format
	 * @method unserializeSession
	 * @static
	 * @param {string} $val
	 * @return {array}
	 */
	static function unserializeSession($val)
	{
		$result = array();

		// prefixing with semicolon to make it easier to write the regular expression
		$val = ';' . $val;

		// regularexpression to find the keys
		$keyreg = '/;([^|{}"]+)\|/';

		// find all keys
		$matches = array();
		preg_match_all($keyreg, $val, $matches);

		// only go further if we found some keys
		if (isset($matches[1])) {
			$keys = $matches[1];

			// find the values by splitting the input on the key regular expression
			$values = preg_split($keyreg, $val);

			// unshift the first value since it's always empty (due to our semicolon prefix)
			if (count($values) > 1) {
				array_shift($values);
			}

			// combine the $keys and $values
			$result = array_combine($keys, $values);
		}

		return $result;
	}

	/**
	 * Given some optional input identifying objects in the system,
	 * returns the hostname and port for connecting to a Qbix Node.js server
	 * set up for working with those objects.
	 * @method nodeUrl
	 * @static
	 * @param {array} [$where=array()] An array of key => value pairs
	 * @throws {Q_Exception_MissingConfig} If node host or port are not defined
	 */
	static function nodeUrl ($where = array())
	{
		$url = null;
		if (!empty(self::$nodeUrlRouters)) {
			foreach (self::$nodeUrlRouters as $router) {
				if (false === Q::event(
					$router, @compact('where'), false, false, $url
				)) {
					break;
				}
			}
		}
		if (!isset($url)) {
			$url = Q_Config::get('Q', 'node', 'url', null);
		}
		if (isset($url)) {
			return Q_Uri::interpolateUrl($url);
		}
		$host = Q_Config::get('Q', 'node', 'host', null);
		$port = Q_Config::get('Q', 'node', 'port', null);
		if ($host === null || $host === '{{host}}') {
			$baseUrl = "https://freecities.app";
			$host = parse_url($baseUrl, PHP_URL_HOST);
		}
		if (!isset($port) || !isset($host)) {
			return null;
		}
		$https = Q_Config::get('Q', 'node', 'https', Q_Request::isSecure(true));
		$s = $https ? 's' : '';
		return "http$s://$host:$port";
	}
	
	/**
	 * Returns path option for socket.io connection
	 * @method socketPath
	 * @static
	 * @throws {Q_Exception_MissingConfig} If node host or port are not defined
	 */
	static function socketPath ()
	
	{
		return Q_Config::get('Q', 'node', 'socket', 'path', '/socket.io');
	}

	/**
	 * Copies a file or directory from path to another. May overwrite existing files.
	 * @method copy
	 * @static
	 * @param {string} $source
	 * @param {string} $dest
	 * @throws {Q_Exception_MissingConfig} If node host or port are not defined
	 */
	static function copy($source, $dest)
	{
		
		if (file_exists($source) and !is_dir($source) and !is_dir($dest)) {
			// just copies a file
			copy($source, $dest);
			return;	
		}
		
		if (file_exists($dest) and (is_dir($source) xor is_dir($dest))) {
			throw new Q_Exception("Q_Utils::copy doesn't work if one parameter is a file and one is a directory");
		}

		$dir = opendir($source);
		@mkdir($dest);
		while (false !== ( $file = readdir($dir)) ) {
			if (($file != '.') && ($file != '..')) {
				if ( is_dir($source.DS.$file) ) {
					self::copy($source.DS.$file, $dest.DS.$file);
				} else {
					copy($source . DS . $file,$dest.DS.$file);
				}
			}
		}
		closedir($dir);
		
	}

	/**
	 * Checks whether the path can be used for reading files in the current session
	 * @method canReadFromPath
	 * @static
	 * @param {string} $path
	 * @return {boolean}
	 */
	static function canReadFromPath(
		$path
	) {
		$result = Q::event(
			"Q/Utils/canReadFromPath",
			@compact('path'),
			'before'
		);
		$paths = array(APP_FILES_DIR);
		foreach (Q::plugins() as $plugin) {
			$c = strtoupper($plugin).'_PLUGIN_FILES_DIR';
			if (defined($c)) {
				$paths[] = constant($c);
			}
		}
		$paths[] = Q_FILES_DIR;
		if (strpos($path, "../") === false
		and strpos($path, "..".DS) === false) {
			foreach ($paths as $p) {
				$len = strlen($p);
				if (strncmp($path, $p, $len) === 0) {
					// we can read from this path
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Checks whether the path can be used for writing files in the current session
	 * @method canWriteToPath
	 * @static
	 * @param {string} $path The filesystem path to check. Will change all directory separators to "/"
	 * @param {mixed} [$throwIfNotWritable=false] Defaults to false.
	 * Set to true to throw a Q_Exception_CantWriteToPath if hooks explicitly set result = false
	 * Set to null to skip firing the "before" event, thereby skipping hooks for access checks.
	 * The null value is useful for when the filename is generated by the app, not the user.
	 * @param {boolean} [$mkdirIfMissing] Defaults to false.
	 * Pass true here to make a directory at the specified path, if it's writeable but missing.
	 * Pass a string here to override the umask before making the directory.
	 * @return {boolean|null} the hooks should set a boolean, but null as an edge case means false
	 */
	static function canWriteToPath(
		$path, 
		$throwIfNotWritable = false, 
		$mkdirIfMissing = false
	) {
		$path = str_replace(DS, '/', $path);
		$result = Q::event(
			"Q/Utils/canWriteToPath",
			@compact('path', 'throwIfNotWritable', 'mkdirIfMissing'),
			'before'
		);
		if (isset($result) and !$result and $throwIfNotWritable) {
			throw new Q_Exception_CantWriteToPath(@compact('path', 'mkdirIfMissing'));
		}
		if (!$mkdirIfMissing && !is_string($mkdirIfMissing)) {
			return $result; // it may be null, if not explicitly set
		}
		$paths = array(APP_FILES_DIR);
		foreach (Q::plugins() as $plugin) {
			$c = strtoupper($plugin).'_PLUGIN_FILES_DIR';
			if (defined($c)) {
				$paths[] = constant($c);
			}
		}
		$paths[] = Q_FILES_DIR;
		if (strpos($path, "../") === false
		and strpos($path, "..".DS) === false) {
			foreach ($paths as $p) {
				if (Q::startsWith(str_replace('\\', '/', $path), str_replace('\\', '/', $p))) {
					// we can write to this path
					if (!file_exists($path)) {
						$mask = is_string($mkdirIfMissing)
							? umask($mkdirIfMissing)
							: umask(0000);
						if (!@mkdir($path, 0777, true)) {
							throw new Q_Exception_FilePermissions(array(
								'action' => 'create',
								'filename' => $path,
								'recommendation' => ' Please set your files directory to be writable.'
							));
						}
						umask($mask);
					}
					return true;
				}
			}
		}
		return $result;
	}
	
	static function colored($text, $foreground_color = null, $background_color = null)
	{
		return Q_Terminal::colored($text, $foreground_color, $background_color);
	}
	
	static function cp ($src, $dest)
	{
		if (is_file($src)) {
			return copy($src, $dest);
		}
		if (!is_dir($src)) {
			return false;
		}
		@mkdir($dest);
		foreach(scandir($src) as $file) {
			if( $file == "." || $file == ".." ) {
				continue;
			}
			if( is_dir( $src.DS.$file ) ) {
				self::cp( $src.DS.$file, $dest.DS.$file );
			} else {
				copy( $src.DS.$file, $dest.DS.$file );
			}
		}
		return true;
	}

	/**
	 * Determines type (version) of IP protocol.
	 * @method protocolOfIP
	 * @static
	 * @param {string} $ip The IP address to check
	 * @return {string|false} "v4", "v6", or false if not valid
	 */
	static function protocolOfIP($ip)
	{
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			return 'v4';
		}
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
			return 'v6';
		}
		return false;
	}

	/**
	 * Determines whether the given IP address is a public IP address
	 * @method isPublicIP
	 * @static
	 * @param {string} $ip The IP address to check
	 * @return {boolean} true if the IP is a public IP address, false otherwise
	 */
	static function isPublicIP($ip)
	{
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
			return true;
		}
		return false;
	}

	/**
	 * Find out whether we are running in a Windows environment
	 * @method isWindows
	 * @static
	 * @return {boolean}
	 */
	static function isWindows()
	{
		return strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
	}
	
	/**
	 * Create a symlink
	 * @method symlink
	 * @static
	 * @param {string} $target Filename of the target to which the symlink points
	 * @param {string} $link Filename of where to store the link
	 * @param {boolean} [$skipIfExists=false]
	 * @return {boolean} true if link was created, false if it already exists
	 * @throws Q_Exception if link could not be created
	 */
	static function symlink($target, $link, $skipIfExists = false)
	{
		// Make sure destination directory exists
		if(!file_exists(dirname($link))) {
			$mask = umask(Q_Config::get('Q', 'internal', 'umask', 0000));
			mkdir(dirname($link), 0777, true);
			umask($mask);
		}

		if (is_dir($link) && !is_link($link)) {
			echo Q_Utils::colored(
				"[WARN] Symlink '$link' (target: '$target') was not created".PHP_EOL, 
				'red', 'yellow'
			);
			return;
		}

		if (is_link($link)) {
			if ($skipIfExists) {
				return false;
			}
			if (!@rmdir($link)) {
				unlink($link);
			}
		}

		@symlink($target, $link);
		if (self::isWindows() and !file_exists($link)) {
			symlink($target, $link);
			$pswitch = is_dir($target) ? '/d' : '';
			$target = str_replace('/', DS, $target);
			$link = str_replace('/', DS, $link);
			exec('mklink ' . $pswitch . ' "' . $link . '" "' . $target . '"');
		}

		if (self::$echoVerbose) {
			echo "Made symlink $link -> $target" . PHP_EOL;
		}

		if (!file_exists($link)) {
			throw new Q_Exception("Link $link to target $target was not created");
		}
	}

	/**
	 * Moves a file to a timestamped snapshot directory and replaces the
	 * original path with a symlink, preserving the apparent location while
	 * making the content immutable at the snapshot path.
	 *
	 * @method snapshot
	 * @static
	 * @param {string} $filename  Full path to the file to snapshot
	 * @param {array}  [$options]
	 * @param {string} [$options.directory]  Snapshot store root. Defaults to
	 *   Q/snapshots/directory config, then APP_FILES_DIR/Q/snapshots.
	 * @return {boolean} Whether the snapshot and symlink were both created
	 */
	static function snapshot($filename, $options = array())
	{
		$directory = APP_FILES_DIR . DS . Q::ifset($options, 'directory', Q_Config::get(
			'Q', 'snapshots', 'directory', 'Q' . DS . 'snapshots'
		));
		$path = $directory . DS . time();
		if (!@mkdir($path, 0777, true)) {
			return false;
		}
		$dest = $path . DS . basename($filename);
		return rename($filename, $dest)
			&& (bool) Q_Utils::symlink($dest, $filename);
	}

	/**
	 * Recursively traverse directory and remove everything in it.
	 * Then remove the directory.
	 * @method rmdir
	 * @static
	 * @param {string} $dir
	 */
	static function rmdir($dir)
	{
		if (!file_exists($dir)) {
			return true;
		}
		if (!is_dir($dir)) {
			return unlink($dir);
		}
		foreach (scandir($dir) as $item) {
			if ($item == '.' || $item == '..') {
				continue;
			}
			if (!self::rmdir($dir . DIRECTORY_SEPARATOR . $item)) {
				return false;
			}
		}
		return rmdir($dir);
	}
	
	/**
	 * Used to split ids into one or more segments, in order to store millions
	 * of files under a directory, without running into limits of various filesystems
	 * on the number of files in a directory.
	 * Consider using Amazon S3 or another service for uploading files in production.
	 * @method splitId
	 * @static
	 * @param {string} $id the id to split, this can also be a path ending in a userId
	 * @param {integer} [$lengths=3] the lengths of each segment (the last one can be smaller)
	 * @param {string} [$delimiter=DIRECTORY_SEPARATOR] the delimiter to put between segments
	 * @param {string} [$internalDelimiter='/'] the internal delimiter, if it is set then only the last part is split, and instances of internalDelimiter are replaced by delimiter
	 * @param {string} [$checkRegEx] The RegEx to check and throw an exception if id doesn't match. Pass null here to skip the RegEx check.
	 * @return {string} containing the segments, delimited by the delimiter
	 * @throw {Q_Exception_WrongValue} 
	 */
	static function splitId(
		$id,
		$lengths = 3,
		$delimiter = DIRECTORY_SEPARATOR,
		$internalDelimiter = '/',
		$checkRegEx = '/^[a-zA-Z0-9\.\-\_~]{1,63}$/'
	) {
		if (isset($checkRegEx)) {
			if (!preg_match($checkRegEx, $id)) {
				throw new Q_Exception_WrongValue(array(
					'field' => 'id',
					'range' => $checkRegEx
				));
			}
		}
		if (!$internalDelimiter) {
			return implode($delimiter, str_split($id, $lengths));
		}
		$parts = explode($internalDelimiter, $id);
		$last = array_pop($parts);
		$prefix = $parts ? (implode($delimiter, $parts) . $delimiter) : '';
		return $prefix . implode($delimiter, str_split($last, $lengths));
	}

	/**
	 * Used to join a string that was previously produced by Q_Utils::splitId()
	 * @method joinId
	 * @static
	 * @param {string} $id the id to split, this can also be a path ending in a userId
	 * @param {string} [$delimiter=DIRECTORY_SEPARATOR] the delimiter to put between segments
	 * @return {string} the original userId
	 */
	static function joinId(
		$splitId,
		$delimiter = DIRECTORY_SEPARATOR
	) {
		return implode('', explode($delimiter, $splitId));
	}

	/**
	 * Adjusts paths with ../foo from content in src file to
	 * generate content meant for dest file.
	 * Currently works with CSS files.
	 * @method adjustRelativePaths
	 * @static
	 * @param {string} $content The content in which to adust url(paths)
	 * @param {string} $src The path at which the old file was
	 * @param {string} $dest The path at which the new file will be
	 * @param {string} [$fileType] The only supported file type is "css" for now
	 * @param {string&} [$relativePathPrefix] Pass a variable to be filled with the relative
	 *   prefix that is prepended to all URLs
	 */
	static function adjustRelativePaths($content, $src, $dest, $fileType = 'css', &$relativePathPrefix = null)
	{
		if (Q_Valid::url($src)) {
			$src = parse_url($src, PHP_URL_PATH);
		}
		$dest_parts = explode('/', $dest);
		$src_parts = explode('/', $src);
		$j = 0;
		foreach ($dest_parts as $i => $p) {
			if (!isset($src_parts[$i]) or $src_parts[$i] !== $dest_parts[$i]) {
				break;
			}
			$j = $i+1;
		}
		$dc = count($dest_parts);
		$sc = count($src_parts);
		$relativePathPrefix = str_repeat("../", $dc-$j-1)
			. implode('/', array_slice($src_parts, $j, $sc-$j-1));
		if ($relativePathPrefix) {
			$relativePathPrefix .= '/';
		}
		if ($fileType !== 'css') {
			throw new Q_Exception_WrongValue(array(
				'field' => 'fileType',
				'range' => 'css',
				'value' => $fileType
			));
		}
		return preg_replace(
			array(
				"/@import[\s](?!url\()(\'|\\\"){0,1}(?!data|http\:\/\/|https\:\/\/|\'|\\\")/",
				// "/@import[\s]url\((\'|\\\"){0,1}(?!data|http\:\/\/|https\:\/\/|\'|\\\")/",
				"/url\((\'|\\\")*(?!data\:|http\:\/\/|https\:\/\/|\'|\\\")/"
			),
			array(
				'@import $1'.$relativePathPrefix,
				// '@import url($1'.$relativePathPrefix,
				'url($1'.$relativePathPrefix,
			),
			$content
		);
	}

	/**
	 * Normalize paths to use DS, used mostly on Windows
	 * @method normalizePath
	 * @static
	 * @param {string|array} $path the path or paths to normalize
	 */
	static function normalizePath (&$path)
	{
		$symbol = (DS === '/') ? '\\' : '/';
		switch (gettype($path)) {
			case "string":
				$path = str_replace($symbol, DS, $path);
				break;
			case "array":
				array_walk($path, function (&$item, $key, $symbol) {
					$item = str_replace($symbol, DS, $item);
				}, $symbol);
				break;
		}
		return $path;
	}
	
	/**
	 * Take a URL that starts with baseURL and normalize it in a consistent way
	 * to something that can be stored as a filename.
	 * @method normalizeUrlToPath
	 * @static
	 * @param {string} $url
	 * @param {string} [$baseUrl] to override the default request baseUrl
	 * @return $filename A relative filename that can be stored or appended to
	 */
	static function normalizeUrlToPath ($url, $baseUrl = null)
	{
		if (!$baseUrl) {
			$baseUrl = Q_Request::baseUrl(true, true);
		}
		if (!Q::startsWith($url, $baseUrl)) {
			return null;
		}
		$tail = substr($url, strlen($baseUrl) + 1);
		$parts = explode('/', $tail);
		if (!end($parts)) {
			$tail .= Q_Config::get('Q', 'urls', 'normalizeLastEmptySegment', '');
		}
		$normalized = Q_Utils::normalize($tail, '_', '/[^\\/_A-Za-z0-9-]+/', null, 200, true);
		return str_replace('/', DS, $normalized);
	}
	
	/**
	 * Returns the cartesian product composed of all combinations of values
	 * from an array of arrrays.
	 * @method normalizePath
	 * @static
	 * @param {array} $input an array of arrays
	 * @return {array} The cartesian product
	 */
	static function cartesianProduct($input)
	{
	    $result = array(array());
	    foreach ($input as $key => $values) {
	        $append = array();
	        foreach($result as $product) {
	            foreach($values as $item) {
	                $product[$key] = $item;
	                $append[] = $product;
	            }
	        }
	        $result = $append;
	    }
	    return $result;
	}

	/**
	 * Returns a file size limit in bytes based on the PHP upload_max_filesize and post_max_size
	 * @method maxUploadSize
	 * @return {integer}
	 */
	static function maxUploadSize () {
		static $max_size = -1;

		if (!function_exists('parse_size')) {
			function parse_size($size) {
				$unit = preg_replace('/[^bkmgtpezy]/i', '', $size); // Remove the non-unit characters from the size.
				$size = preg_replace('/[^0-9\.]/', '', $size); // Remove the non-numeric characters from the size.
				if ($unit) {
					// Find the position of the unit in the ordered string which is the power of magnitude to multiply a kilobyte by.
					return round($size * pow(1024, stripos('bkmgtpezy', $unit[0])));
				}

				return round($size);
			}
		}

		if ($max_size < 0) {
			// Start with post_max_size.
			$post_max_size = parse_size(ini_get('post_max_size'));
			if ($post_max_size > 0) {
				$max_size = $post_max_size;
			}

			// If upload_max_size is less, then reduce. Except if upload_max_size is
			// zero, which indicates no limit.
			$upload_max = parse_size(ini_get('upload_max_filesize'));
			if ($upload_max > 0 && $upload_max < $max_size) {
				$max_size = $upload_max;
			}
		}

		return $max_size;
	}

	/**
	 * Used to turn a filesize into a human-readable file size
	 * @method humanReadableFilesize
	 * @static
	 * @param {integer} $bytes the number of bytes in the file
	 * @param {integer} [$decimals=2] number of decimals to display, if any
	 * @return {string}
	 */
	static function humanReadableFilesize($bytes, $decimals = 2) {
		$sz = 'BKMGTP';
		$factor = floor((strlen($bytes) - 1) / 3);
		return sprintf("%.{$decimals}f", $bytes / pow(1024, $factor)) . @$sz[$factor];
	}


	/**
	 * Returns true if running under windows
	 * @return {boolean}
	 */
	static function osWindows()
	{
		return strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
	}

	/**
	 * Replaces the line breaks from \r\n to \n if on Windows
	 * @param {string}
	 * @return {string}
	 */
	static function replaceLinebreaks($content)
	{
		return str_replace("\r\n", "\n", $content);
	}

	/**
	 * Sorts keys such as "4x8x9" numerically by dimensions, left to right
	 * @method sortKeysNumerically
	 * @static
	 * @param {array&} $arr Reference to an array
	 * @return 
	 */
	static function sortKeysNumerically(&$arr)
	{
		return uksort($arr, array('Q_Utils', 'compareKeysNumerically'));
	}

	/**
	 * Sorts keys such as "4x8x9" by largest numerical dimension found
	 * @method sortKeysByLargestNumber
	 * @static
	 * @param {array&} $arr Reference to an array
	 * @return 
	 */
	static function sortKeysByLargestNumber(&$arr)
	{
		return uksort($arr, array('Q_Utils', 'compareKeysByLargestNumber'));
	}

	/**
	 * Sorts keys such as "4x8x9" numerically by multiplying dimensional components
	 * @method sortKeysByArea
	 * @static
	 * @param {array&} $arr Reference to an array
	 * @return 
	 */
	static function sortKeysByArea(&$arr)
	{
		return uksort($arr, array('Q_Utils', 'compareKeysByArea'));
	}

	/**
	 * Returns a MIME type for a given file extension.
	 *
	 * @method mimeType
	 * @static
	 * @param string $ext The lowercase file extension (e.g. "woff2", "png")
	 * @return string MIME type string (e.g. "font/woff2")
	 */
	static function mimeType($ext)
	{
		switch (strtolower($ext)) {

			// Fonts
			case 'ttf':   return 'application/x-font-ttf';
			case 'otf':   return 'font/otf';
			case 'woff':  return 'font/woff';
			case 'woff2': return 'font/woff2';
			case 'eot':   return 'application/vnd.ms-fontobject';
			case 'sfnt':  return 'application/font-sfnt';

			// Images
			case 'png':   return 'image/png';
			case 'jpg':
			case 'jpeg':  return 'image/jpeg';
			case 'gif':   return 'image/gif';
			case 'svg':   return 'image/svg+xml';
			case 'ico':
			case 'cur':   return 'image/vnd.microsoft.icon';
			case 'webp':  return 'image/webp';

			// Audio
			case 'mp3':   return 'audio/mpeg';
			case 'ogg':   return 'audio/ogg';
			case 'wav':   return 'audio/wav';
			case 'flac':  return 'audio/flac';

			// Video
			case 'mp4':   return 'video/mp4';
			case 'webm':  return 'video/webm';
			case 'ogv':   return 'video/ogg';
			case 'mov':   return 'video/quicktime';
			case 'flv':   return 'video/x-flv';

			// Text & Web
			case 'txt':   return 'text/plain';
			case 'css':   return 'text/css';
			case 'js':    return 'application/javascript';
			case 'json':  return 'application/json';
			case 'xml':   return 'application/xml';
			case 'csv':   return 'text/csv';
			case 'html':
			case 'htm':   return 'text/html';

			// Documents & Archives
			case 'pdf':   return 'application/pdf';
			case 'zip':   return 'application/zip';
			case 'tar':   return 'application/x-tar';
			case 'gz':    return 'application/gzip';
			case 'rar':   return 'application/vnd.rar';

			// Default
			default:      return 'application/octet-stream';
		}
	}


	/**
	 * Converts seconds to hh:mm:ss format
	 * @method secondsToHMS
	 * @static
	 * @param {integer} $seconds
	 */
	static function secondsToHMS($seconds)
	{
		$s = floor($seconds);
		$h = floor($s / 3600);
		$s -= $h * 3600;
		$m = floor($s / 60);
		$s -= $m * 60;
		return sprintf("%02d:%02d:%02d", $h, $m, $s);
	}

	/**
	 * Call this function to attempt garbage collection
	 * @method garbageCollect
	 * @static
	 */
	static function garbageCollect()
	{
		if (is_callable('gc_collect_cycles')) {
			gc_collect_cycles();
		}
	}

	/**
	 * Deterministically assigns a session/index pair into one of N segments.
	 * 
	 * Uses a JavaScript-style FNV-1a / MurmurHash-inspired hash mixing algorithm
	 * to ensure that results are consistent across PHP and JavaScript.
	 * 
	 * @method variant
	 * @static
	 * @param {string} $sessionId The session identifier (any string).
	 * @param {int} $index An index number to further differentiate the variant.
	 * @param {int} [$segments=2] Total number of segments (default is 2).
	 * @param {int} [$seed=0xBABE] Optional seed value to perturb the hash.
	 * @return {boolean} True if the computed variant falls into segment 0,
	 *   otherwise false. Useful for A/B or multivariate testing.
	 * 
	 * @example
	 *     // 50/50 split for A/B testing
	 *     if (Q_Utils::variant($sessionId, $userId)) {
	 *         // Variant A
	 *     } else {
	 *         // Variant B
	 *     }
	 */
	static function variant($sessionId, $index, $segments = 2, $seed = 0xBABE)
	{
		$mixedStr = $sessionId . ":" . $index . ":" . $seed;
		$hash = 0x811c9dc5; // JavaScript large prime offset
		$length = strlen($mixedStr);
		for ($i = 0; $i < $length; $i++) {
			$hash ^= ord($mixedStr[$i]); // XOR with character's ASCII value
			// JavaScript-style 32-bit multiplication (prevents PHP overflow)
			$hash = (int) (($hash * 0x01000193) & 0xFFFFFFFF);
			$hash = self::unsigned_right_shift($hash ^ self::unsigned_right_shift($hash, 17), 0);
			$hash = (int) (($hash * 0x85ebca6b) & 0xFFFFFFFF);
			$hash = self::unsigned_right_shift($hash ^ self::unsigned_right_shift($hash, 13), 0);
			$hash = (int) (($hash * 0xc2b2ae35) & 0xFFFFFFFF);
			$hash = self::unsigned_right_shift($hash ^ self::unsigned_right_shift($hash, 16), 0);
		}
		// Exact JavaScript-like unsigned integer handling
		$hash = $hash & 0xFFFFFFFF;
		return ($hash % $segments) === 0;
	}

	/**
	 * Check whether a string is base64-encoded data (no data URI).
	 * @method isBase64
	 * @static
	 * @param {string} $input
	 * @return {bool}
	 */
	static function isBase64($input)
	{
		if (!is_string($input)) {
			return false;
		}
		$input = trim($input);
		if ($input === '') {
			return false;
		}
		// Reject data URIs explicitly
		if (stripos($input, 'data:') === 0) {
			return false;
		}
		// Only base64 chars + whitespace
		if (!preg_match('#^[A-Za-z0-9+/=\s]+$#', $input)) {
			return false;
		}
		$clean = preg_replace('#\s+#', '', $input);
		// Length sanity
		if (strlen($clean) < 16 || (strlen($clean) % 4) !== 0) {
			return false;
		}
		// Strict decode must succeed
		return base64_decode($clean, true) !== false;
	}


	/**
	 * Normalize to raw binary.
	 * Accepts raw binary, base64, or data URI.
	 * @method toRawBinary
	 * @static
	 * @param {string} $input
	 * @return {string|false}
	 */
	static function toRawBinary($input)
	{
		if (!is_string($input) || $input === '') {
			return false;
		}
		$input = trim($input);
		// data:*;base64,...
		if (preg_match('#^data:[^;]+;base64,#i', $input)) {
			$payload = preg_replace('#^data:[^;]+;base64,#i', '', $input);
			$payload = preg_replace('#\s+#', '', $payload);

			$decoded = base64_decode($payload, true);
			return ($decoded !== false) ? $decoded : false;
		}
		// Bare base64
		if (self::isBase64($input)) {
			$clean = preg_replace('#\s+#', '', $input);
			return base64_decode($clean, true);
		}
		// Assume raw binary
		return $input;
	}

	/**
	 * Normalize input to base64 (no data URI).
	 * @method toBase64
	 * @static
	 * @param {string} $input Raw binary, base64, or data URI
	 * @return {string|false} Base64-encoded data
	 */
	static function toBase64($input)
	{
		$raw = self::toRawBinary($input);
		if ($raw === false) {
			return false;
		}

		return base64_encode($raw);
	}

	/**
	 * Deterministic CID (Content Identifier) for raw content
	 *
	 * Uses:
	 *   CIDv1
	 *   codec: raw (0x55)
	 *   hash: sha2-256
	 *
	 * @method cid
	 * @static
	 * @param string $content
	 * @return string CID string
	 */
	static function cid($content)
	{
		if ($content === null) {
			throw new Exception("Q_Utils::cid requires content");
		}

		if (!is_string($content)) {
			$content = strval($content);
		}

		$digest = hash('sha256', $content, true);

		/*
		multihash

		sha2-256 code = 0x12
		length = 32
		*/

		$multihash = chr(0x12) . chr(0x20) . $digest;

		/*
		CIDv1

		<version><codec><multihash>

		version = 1
		codec = raw = 0x55
		*/

		$version = chr(0x01);
		$codec = chr(0x55);

		$cidBytes = $version . $codec . $multihash;

		return self::base32($cidBytes);
	}

	/**
	 * Base32 encoding (CID compatible)
	 *
	 * lowercase RFC4648 without padding
	 *
	 * @method base32
	 * @static
	 * @param string $buffer
	 * @return string
	 */
	static function base32($buffer)
	{
		$alphabet = "abcdefghijklmnopqrstuvwxyz234567";

		$bits = 0;
		$value = 0;
		$output = "";

		$len = strlen($buffer);

		for ($i = 0; $i < $len; $i++) {

			$value = ($value << 8) | ord($buffer[$i]);
			$bits += 8;

			while ($bits >= 5) {

				$index = ($value >> ($bits - 5)) & 31;

				$output .= $alphabet[$index];

				$bits -= 5;
			}
		}

		if ($bits > 0) {
			$index = ($value << (5 - $bits)) & 31;
			$output .= $alphabet[$index];
		}

		return "b" . $output;
	}

	
	private static function unsigned_right_shift($x, $n) {
		return ($x >= 0) ? ($x >> $n) : (($x + 0x100000000) >> $n);
	}

	private static function compareKeysNumerically($a, $b)
	{
		$ap = preg_split('/\D/', $a, -1);
		$bp = preg_split('/\D/', $b, -1);
		foreach ($ap as $i => $av) {
			if (!isset($bp[$i])) {
				return 1;
			}
			$av = floatval($av);
			$bv = floatval($bp[$i]);
			if ($bv < $av) {
				return 1;
			} else if ($bv > $av) {
				return -1;
			}
		}
		return 0;
	}

	private static function compareKeysByLargestNumber($a, $b)
	{
		$ap = preg_split('/\D/', $a, -1);
		$bp = preg_split('/\D/', $b, -1);
		if (!$ap) {
			$ap = array();
		}
		if (!$bp) {
			$bp = array();
		}
		$am = max($ap);
		$bm = max($bp);
		return $am > $bm ? 1 : ($bm > $am ? -1 : 0);
	}

	private static function compareKeysByArea($a, $b)
	{
		$ap = preg_split('/\D+/', $a, -1, PREG_SPLIT_NO_EMPTY);
		$bp = preg_split('/\D+/', $b, -1, PREG_SPLIT_NO_EMPTY);

		$apArea = array_product(array_map('intval', $ap));
		$bpArea = array_product(array_map('intval', $bp));

		return ($apArea < $bpArea) ? -1 : (($apArea > $bpArea) ? 1 : 0);
	}

	private static function isCurlHandle($ch)
	{
		if (is_resource($ch)) {
			return true;
		}
		if (is_object($ch) && get_class($ch) === 'CurlHandle') {
			return true;
		}
		return false;
	}

	protected static $urand;
	protected static $sockets = array();
	
	public static $nodeUrlRouters = array();

	public static $echoVerbose = false;

	protected static $batching = array();
	protected static $batchQueue = array();
	public static $batchName = '';

}