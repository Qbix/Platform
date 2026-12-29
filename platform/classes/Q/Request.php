<?php

/**
 * @module Q
 */
/**
 * Functions for dealing with a web server request
 * @class Q_Request
 */
class Q_Request
{
	/**
	 * Use this to get a field from the querystring (GET parameters)
	 * @param {string} $field The name of the field to get
	 * @param {mixed} [$default=null] The value to return if the field is not set
	 * @return {mixed} The value of the field, or $default if not set
	 */
	static function get($field, $default = null)
	{
		return Q::ifset($_GET, $field, $default);
	}

	/**
	 * Use this to determine whether or not the request is secure (HTTPS).
	 * @method isSecure
	 * @static
	 * @param {boolean} [$includingForwarded=false]
	 * Set to true to also consider X-Forwarded-Proto and similar headers
	 * that may be set by proxies/load balancers.
	 * @return {boolean}
	 */
	static function isSecure($includingForwarded = false)
	{
		// 1. Direct HTTPS indicators
		if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
			return true;
		}

		if (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443) {
			return true;
		}

		if ($includingForwarded) {

			// 2. Cloudflare (highest authority)
			if (isset($_SERVER['HTTP_CF_VISITOR'])) {
				$cf = json_decode($_SERVER['HTTP_CF_VISITOR'], true);
				if (!empty($cf['scheme']) && strtolower($cf['scheme']) === 'https') {
					return true;
				}
			}

			// 3. Cloudflare simple SSL flag
			if (isset($_SERVER['HTTP_CF_SSL']) &&
				strtolower($_SERVER['HTTP_CF_SSL']) === 'on') {
				return true;
			}

			// 4. X-Forwarded-Proto (may contain multiple values)
			if (isset($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
				$xfp = strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']);
				$parts = array_map('trim', explode(',', $xfp));
				if (in_array('https', $parts, true)) {
					return true;
				}
			}

			// 5. AWS/GCP load balancers: X-Forwarded-Scheme
			if (isset($_SERVER['HTTP_X_FORWARDED_SCHEME'])) {
				$xfs = strtolower($_SERVER['HTTP_X_FORWARDED_SCHEME']);
				$parts = array_map('trim', explode(',', $xfs));
				if (in_array('https', $parts, true)) {
					return true;
				}
			}

			// 6. Some nginx/FastCGI setups
			if (isset($_SERVER['HTTP_FRONT_END_HTTPS']) &&
				strtolower($_SERVER['HTTP_FRONT_END_HTTPS']) === 'on') {
				return true;
			}
		}

		return false;
	}

	/**
	 * Find out whether the request is coming from inside the computer,
	 * rather than over HTTP(s).
	 * Invocations from a cron job, or a command-line command, return true.
	 * Invocations over HTTP(s) return false even if from a local client.
	 * @method isInternal
	 * @static
	 * @return {boolean}
	 */
	static function isInternal()
	{
		// Qbix Server runs web requests under the CLI SAPI
		if (class_exists('Q_WebServer_State', false)
		and !empty($_SERVER['REQUEST_METHOD'])
		and !empty($_SERVER['REMOTE_ADDR'])) {
			return false;
		}
		if (defined('STDIN')
		or php_sapi_name() === 'cli'
		or array_key_exists('SHELL', $_ENV)
		or (empty($_SERVER['REMOTE_ADDR']) and !isset($_SERVER['HTTP_USER_AGENT']) and count($_SERVER['argv']) > 0)
		or !array_key_exists('REQUEST_METHOD', $_SERVER) ) {
			return true;
		}
		return false;
	}

	/**
	 * Check whether the current request came from this installation's Node.js process.
	 * The Q/before/Q_objects hook sets Q_NODE_REQUEST=true after verifying
	 * loopback + User-Agent + HMAC-SHA1. This method reads that flag.
	 * Falls back to loopback + UA check if the hook didn't run (misconfiguration).
	 * @method isFromNode
	 * @static
	 * @return {boolean}
	 */
	static function isFromNode()
	{
		if (!empty($_SERVER['Q_NODE_REQUEST'])) {
			return true;
		}
		// Fallback: loopback + UA only (no HMAC — config error path)
		$addr = Q::ifset($_SERVER, 'REMOTE_ADDR', '');
		if ($addr !== '127.0.0.1' && $addr !== '::1') return false;
		return Q::ifset($_SERVER, 'HTTP_USER_AGENT', '') === 'Node/Q.Utils';
	}

	/**
	 * Converts the specified fields from underscores
	 * @param {array} $fieldNames An array of field names
	 * @param {array} [$source=$_REQUEST] The source array
	 * @return {array} The source array, with the named fields with underscores
	 *  renamed to match the names in $fieldNames
	 */
	static function fromUnderscores($fieldNames, $source = null)
	{
		if (!isset($source)) {
			$source = $_REQUEST;
		}
		foreach ($fieldNames as $fn) {
			$fn2 = str_replace('.', '_', $fn);
			if (isset($source[$fn2])) {
				$source[$fn] = $source[$fn2];
				unset($source[$fn2]);
			}
		}
		return $source;
	}
	
	/**
	 * Get the base URL, possibly with a controller script
	 * @method baseUrl
	 * @static
	 * @param {boolean} [$withPossibleController=false]
	 *  If this is true, and if the URL contains 
	 *  the controller script, then the controller script is included 
	 *  in the return value. You can also pass a string here, which
	 *  will then be simply appended as the controller.
	 * @param {boolean} [$canonical=false]
	 *  Pass true here to just use the canonical info specified in the "Q"/"web" config.
	 */
	static function baseUrl(
	 $withPossibleController = false,
	 $canonical = false)
	{
		if ($canonical) {
			$ar = Q_Config::get('Q', 'web', 'appRootUrl', false);
			if (!$ar) {
				throw new Q_Exception_MissingConfig(array(
					'fieldpath' => 'Q/web/appRootUrl'
				));
			}
			$cs = Q_Config::get('Q', 'web', 'controllerSuffix', '');
			if (!$withPossibleController) {
				return $ar;
			}
			if (is_string($withPossibleController)) {
				return $ar . "/" . $withPossibleController;
			}
			return $ar . (!$cs || substr($cs, 0, 1) === '/' ? $cs : "/$cs");
		}
		
		if (isset(self::$base_url)) {
			if (is_string($withPossibleController)) {
				if (empty($withPossibleController)) {
					return self::$app_root_url;
				}
				return self::$app_root_url . "/" . $withPossibleController;
			}
			if ($withPossibleController) {
				return self::$base_url;
			}
			return self::$app_root_url;
		}
		
		if (isset($_SERVER['HTTP_HOST'])) {
			// This is a web request, so we can automatically determine
			// the app root URL. If you want the canonical one which the developer
			// may have specified in the config field "Q"/"web"/"appRootUrl"
			// then just query it via Q_Config::get().

			self::$requested_without_port = (
				strpos($_SERVER['HTTP_HOST'], ':') === false
			);
			
			// Infer things
			self::$controller_url = self::inferControllerUrl($script_name);

			// Get the app root URL
			self::$app_root_url = self::getAppRootUrl();

			// Automatically figure out whether to omit 
			// the controller name from the url
			self::$controller_present = (0 == strncmp(
				$_SERVER['REQUEST_URI'], 
				$_SERVER['SCRIPT_NAME'], 
				strlen($_SERVER['SCRIPT_NAME']) 
			));
			
			// Special case for action.php controller
			// in case a misconfigured web server executes index.php even though
			// a url of the form $base_url/action.php/... was requested,
			// we will try to detect action.php anyway, and set it accordingly
			$slashpos = strrpos($script_name, '/');
			$action_script_name = ($slashpos ? substr($script_name, 0, $slashpos) : '')
				. '/action.php';
			if (0 == strncmp(
				$_SERVER['REQUEST_URI'], 
				$action_script_name, 
				strlen($action_script_name) 
			)) {
				self::$controller_url = 
					substr(self::$controller_url, 0, strrpos(self::$controller_url, '/'))
					. '/action.php';
				self::$controller_present = true;
				Q::$controller = 'Q_ActionController';
			}

			// Set the base url
			self::$base_url = (self::$controller_present)
				? self::$controller_url
				: self::$app_root_url;
		} else {
			// This is not a web request, and we absolutely need
			// the canonical app root URL to have been specified.
			$ar = Q_Config::get('Q', 'web', 'appRootUrl', false);
			if (!$ar) {
				throw new Q_Exception_MissingConfig(array(
					'fieldpath' => 'Q/web/appRootUrl'
				));
			}
			$cs = Q_Config::get('Q', 'web', 'controllerSuffix', '');
			$tail = (!$cs || substr($cs, 0, 1) === '/' ? $cs : "/$cs");
			self::$app_root_url = $ar;
			self::$controller_url = $ar . $tail;
			self::$controller_present = false;
			self::$base_url = self::$controller_url;
		}
		
		if (is_string($withPossibleController)) {
			return self::$app_root_url . "/" . $withPossibleController;
		}
		if ($withPossibleController) {
			return self::$base_url;
		}
		return self::$app_root_url;
	}
	
	/**
	 * Returns the base URL, run through a proxy
	 * @method proxyBaseUrl
	 * @static
	 * @param {boolean} [$withPossibleController=false] If this is true, and if the URL contains 
	 *  the controller script, then the controller script is included 
	 *  in the base url. You can also pass a string here, which
	 *  will then be simply appended as the controller.
	 */
	static function proxyBaseUrl(
		$withPossibleController = false)
	{
		return Q_Uri::proxySource(self::baseUrl($withPossibleController));
	}
	
	/**
	 * Get the URL that was requested, possibly with a querystring
	 * @method url
	 * @static
	 * @param {mixed} [$queryFields=array()] If true, includes the entire querystring as requested.
	 *  If a string, appends the querystring correctly to the current URL.
	 *  If an associative array, adds these fields, with their values
	 *  to the existing querystring, while subtracting the fields corresponding
	 *  to null values in $query.
	 *  (For null values, the key is used as a regular expression
	 *  that matches all the fields to subtract.)
	 *  Then generates a querystring and includes it with the URL.
	 * @return {string} Returns the URL that was requested, possibly with a querystring.
	 */
	static function url($queryFields = array())
	{
		if (!isset($_SERVER['REQUEST_URI'])) {
			return null;
		}
		$request_uri = $_SERVER['REQUEST_URI'];
		$https = self::isSecure(true);

		$r_parts = explode('?', $request_uri, 2);
		$path = $r_parts[0];
		$request_querystring = isset($r_parts[1]) ? $r_parts[1] : '';

		if (!isset(self::$url)) {

			if (isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== '') {
				$server_name = $_SERVER['HTTP_HOST'];
			} else if (isset($_SERVER['SERVER_NAME']) && $_SERVER['SERVER_NAME'] !== '') {
				$server_name = $_SERVER['SERVER_NAME'];
			} else {
				throw new Exception('Cannot infer host: neither HTTP_HOST nor SERVER_NAME is set');
			}

			// Only append if $server_name does not already contain a port.
			$port = '';
			if (strpos($server_name, ':') === false
			&& isset($_SERVER['SERVER_PORT'])
			&& !in_array($_SERVER['SERVER_PORT'], array(80, 443))) {
				$port = ':' . $_SERVER['SERVER_PORT'];
			}

			$auth = '';
			if (isset($_SERVER['PHP_AUTH_USER']) && $_SERVER['PHP_AUTH_USER'] !== '') {
				$auth = $_SERVER['PHP_AUTH_USER'];
				if (isset($_SERVER['PHP_AUTH_PW'])) {
					$auth .= ':' . $_SERVER['PHP_AUTH_PW'];
				}
				$auth .= '@';
			}

			self::$url = sprintf(
				'http%s://%s%s%s',
				$https ? 's' : '',
				$auth,
				$server_name . $port,
				$path
			);
		}

		if (!$queryFields) {
			return self::$url;
		}
		$query = array();
		if ($request_querystring !== '') {
			Q::parse_str($request_querystring, $query);
		}
		if (is_string($queryFields)) {
			// e.g. "x=1&y=2"
			$qf_array = array();
			Q::parse_str($queryFields, $qf_array);
			$query = array_merge($query, $qf_array);

		} else if (is_array($queryFields)) {
			foreach ($queryFields as $key => $value) {

				if (isset($value)) {
					$query[$key] = $value;

				} else {
					foreach (array_keys($query) as $k) {
						if (preg_match($key, $k)) {
							unset($query[$k]);
						}
					}
				}
			}
		}
		if (!empty($query)) {
			return self::$url . '?' . http_build_query($query, '', '&');
		}
		return self::$url;
	}
	/**
	 * Get combination of module/action from URL
	 * @method uri
	 * @static
	 * @return {Q_Uri}
	 */
	static function uri()
	{
		if (!isset(self::$uri)) {
			self::$uri = Q_Uri::from(self::url());
		}
		return self::$uri;
	}
	/**
	 * Get just the part of the URL after the Q_Request::baseUrl() and slash.
	 * @method tail
	 * @static
	 * @param {string} [$url=Q_Request::url()] Defaults to the currently requested url
	 * @param {string} [$returnInvalidUrls=false] Set to true to return invalid URLs
	 *  that are passed, as the return value, treating them as relative URLs already.
	 * @return {string}
	 */
	static function tail(
	 $url = null,
	 $returnInvalidUrls = false)
	{
		if (!isset($url)) {
			// When the request came in through a front controller with extra path
			// (e.g. action.php/Safebox/workload), PATH_INFO *is* the tail — that is
			// exactly what it means. Trusting it avoids depending on
			// Q/web/controllerSuffix being configured to match whatever script the
			// caller used. Q.Utils.sendToPHP hardcodes ".../action.php/<path>",
			// while controllerSuffix defaults to '' — so without this the tail kept
			// the leading "action.php/" and no route ever matched, which is why
			// every Node->PHP call resolved to the app's notFound page.
			if (!empty($_SERVER['PATH_INFO'])) {
				return ltrim($_SERVER['PATH_INFO'], '/');
			}
			$url = self::url();
		} else if (!Q_Valid::url($url)){
			return $returnInvalidUrls ? $url : null;
		}
		$base_url = self::baseUrl(true); // first, try with the controller URL
		$base_url_len = strlen($base_url);
		if (substr($url, 0, $base_url_len) != $base_url) {
			$base_url = self::$app_root_url; // okay, try with the app root
			$base_url_len = strlen($base_url);
			if (substr($url, 0, $base_url_len) != $base_url) {
				return null;
			}
		}
		$result = substr($url, $base_url_len + 1);
		return $result ? $result : '';
	}

	/**
	 * Returns the origin of the current HTTP request, as the client claimed it:
	 * the Origin header, else X-Forwarded-Origin, else the scheme, host and
	 * port of the Referer.
	 *
	 * A request that carries none of these has no claimed origin, and this
	 * returns null. It used to fall back to the Host header, which is the
	 * server's own name, not the requester's: that made a header-less request
	 * look same-origin, and Q_Valid::requireOrigin() let it through. A
	 * cross-site GET navigation from a page with Referrer-Policy: no-referrer
	 * carries neither header, and with Q.method=post it reaches POST handlers.
	 * Pass $fallbackToHost = true for the old best-guess behaviour, never for
	 * an access decision.
	 *
	 * @method origin
	 * @static
	 * @param {boolean} [$fallbackToHost=false] Whether to guess scheme://Host
	 *   when the client sent no Origin, X-Forwarded-Origin or Referer.
	 * @return string|null  The request origin (scheme://host[:port]) or null if unknown.
	 */
	public static function origin($fallbackToHost = false)
	{
		if (isset($_SERVER['HTTP_ORIGIN'])) {
			return $_SERVER['HTTP_ORIGIN'];
		}
		if (isset($_SERVER['HTTP_X_FORWARDED_ORIGIN'])) {
			return $_SERVER['HTTP_X_FORWARDED_ORIGIN'];
		}
		if (isset($_SERVER['HTTP_REFERER'])) {
			$parts = parse_url($_SERVER['HTTP_REFERER']);
			if (!empty($parts['scheme']) && !empty($parts['host'])) {
				$origin = $parts['scheme'] . '://' . $parts['host'];
				if (!empty($parts['port'])
				&& (($parts['scheme'] === 'http' && $parts['port'] != 80)
				|| ($parts['scheme'] === 'https' && $parts['port'] != 443))) {
					$origin .= ':' . $parts['port'];
				}
				return $origin;
			}
		}
		if ($fallbackToHost && isset($_SERVER['HTTP_HOST'])) {
			$scheme = 'http';
			if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
				$scheme = 'https';
			}
			return $scheme . '://' . $_SERVER['HTTP_HOST'];
		}
		return null;
	}

	/**
	 * Use this method to check whether a service worker is being requested
	 * @method isServiceWorker
	 * @static
	 * @return {boolean}
	 */
	static function isServiceWorker()
	{
		$url = Q_Request::url();
		return ($url === Q_Uri::serviceWorkerURL());
	}
	
	/**
	 * Use this method to check whether a file is requested
	 * @method filename
	 * @static
	 * @param {boolean} [$anyExtension] Pass true to return the URL
	 *   regardless of any extension, as long as the last segment has
	 *   a dot in it, otherwise it still returns false.
	 * @return {string|false} Returns false if extension doesn't match.
	 *   Otherwise returns full filename of potentially requested file.
	 *   It first iterates any aliases in "Q"/"aliases" config, and returns
	 *   the first file it finds. Otherwise it returns the filename under
	 *   Q_Request::documentRoot(), whether or not it actually exists
	 *   on the file system. You can use file_exists() or realpath().
	 */
	static function filename($anyExtension = false)
	{
		$url = Q_Request::url();

		$ret = Q::event("Q/request/filename", @compact('url'), 'before');
		if (isset($ret)) {
			return $ret;
		}
		if ($anyExtension) {
			$parts = explode('/', $url);
			if (strpos(end($parts), '.') === false) {
				return false;
			}
		} else {
			$parts = explode('.', $url);
			$ext = end($parts);
			if (strpos($ext, '/') !== false) {
				$ext = '';
			}
			$extensions = Q_Config::expect("Q", "filename", "extensions");
			if (!in_array($ext, $extensions)) {
				return false;
			}
		}
		return Q_Uri::filenameFromUrl($url);
	}
	
	/**
	 * The names of slots that were requested, if any
	 * @method slotNames
	 * @static
	 * @param {boolean} [$returnDefaults=false] If set to true, returns the array of slot names set in config field 
	 *  named Q/response/$app/slotNames
	 *  in the event that slotNames was not specified at all in the request.
	 * @return {array}
	 */
	static function slotNames($returnDefaults = false)
	{
		if (isset(self::$slotNames_override)) {
			return self::$slotNames_override;
		}
		if (null === Q_Request::special('slotNames', null)) {
			if ($returnDefaults !== true) {
				return null;
			}
			$slotNames = Q_Config::get(
				'Q', 'response', 'slotNames',
				array('content', 'dashboard', 'title', 'notices') // notices should be last
			);
			if (Q_Request::isMobile()) {
				$mobile_slotNames = Q_Config::get(
					'Q', 'response', 'mobileSlotNames',
					false
				);
				if ($mobile_slotNames) {
					$slotNames = $mobile_slotNames;
				}
			}
			return $slotNames;
		}
		$slotNames = Q_Request::special('slotNames', null);
		if (empty($slotNames)) {
			return array();
		}
		if (is_string($slotNames)) {
			$arr = array();
			foreach (explode(',', $slotNames) as $sn) {
				$arr[] = $sn;
			}
			$slotNames = $arr;
		}
		return $slotNames;
	}
	
	/**
	 * Returns whether a given slot name was requested.
	 * @method slotNames
	 * @static
	 * @param {string} $slotName The name of the slot
	 * @return {boolean}
	 */
	static function slotName($slotName)
	{
		return in_array($slotName, Q_Request::slotNames(true));
	}
	
	/**
	 * The name of the callback that was specified, if any
	 * @method callback
	 * @static
	 * @return {string}
	 */
	static function callback()
	{
		return Q_Request::special('callback', null);
	}
	
	/**
	 * @method contentToEcho
	 * @static
	 * @return {array}
	 */
	static function contentToEcho()
	{
		return Q_Request::special('echo', null);
	}

	/**
	 * Detect whether the current request is from a known bot, crawler,
	 * or automated agent based on the User-Agent string.
	 *
	 * Returns null if the UA looks human.
	 * Returns an associative array if it matches a known bot:
	 *   'category' => string — one of: search, social, seo, ai, monitor,
	 *                          security, feed, headless, library, archiver
	 *   'match'    => string — the pattern fragment that matched
	 *   'name'     => string — human-readable name of the bot/service
	 *   'url'      => string — info/docs URL for this bot (if known)
	 *   'purpose'  => string — short description of what it does
	 *
	 * Usage:
	 *   $bot = Q_Request::isBot();
	 *   if ($bot) {
	 *       // $bot['category'], $bot['name'], $bot['purpose'], ...
	 *   }
	 *
	 * @method isBot
	 * @static
	 * @param {string} [$userAgent=null] Override UA string (defaults to $_SERVER['HTTP_USER_AGENT'])
	 * @return {array|null} Bot info array, or null if human
	 */
	static function isBot($userAgent = null)
	{
		if ($userAgent === null) {
			$userAgent = isset($_SERVER['HTTP_USER_AGENT'])
				? $_SERVER['HTTP_USER_AGENT'] : '';
		}

		if (!$userAgent) {
			return array(
				'category' => 'other',
				'match' => '(empty UA)',
				'name' => 'Unknown',
				'url' => '',
				'purpose' => 'Empty user-agent string (likely automated)'
			);
		}

		// ── Known bots with metadata ────────────────────────────────
		// Each entry: pattern, category, name, url, purpose
		// Patterns are case-insensitive regex fragments.

		static $bots = null;

		if ($bots === null) {
			$bots = array(

				// ── Search engine crawlers ──────────────────────────
				array('Googlebot',            'search',   'Googlebot',              'https://developers.google.com/search/docs/crawling-indexing/googlebot',    'Google web search indexing'),
				array('Googlebot-Image',      'search',   'Googlebot Images',       'https://developers.google.com/search/docs/crawling-indexing/googlebot',    'Google image search indexing'),
				array('Googlebot-News',       'search',   'Googlebot News',         'https://developers.google.com/search/docs/crawling-indexing/googlebot',    'Google News indexing'),
				array('Googlebot-Video',      'search',   'Googlebot Video',        'https://developers.google.com/search/docs/crawling-indexing/googlebot',    'Google video search indexing'),
				array('Google-InspectionTool', 'search',  'Google Inspection Tool',  'https://support.google.com/webmasters/answer/9012289',                    'Google Search Console URL inspection'),
				array('Google-Extended',      'ai',       'Google Extended',        'https://developers.google.com/search/docs/crawling-indexing/overview-google-crawlers', 'Gemini/Bard AI training'),
				array('Storebot-Google',      'search',   'Storebot Google',        'https://developers.google.com/search/docs/crawling-indexing/googlebot',    'Google Shopping product crawl'),
				array('GoogleOther',          'search',   'GoogleOther',            'https://developers.google.com/search/docs/crawling-indexing/googlebot',    'Google generic fetcher'),
				array('Google-Safety',        'search',   'Google Safety',          'https://safebrowsing.google.com/',                                         'Google Safe Browsing check'),
				array('APIs-Google',          'search',   'APIs-Google',            'https://developers.google.com/',                                           'Google API service fetcher'),
				array('AdsBot-Google',        'search',   'AdsBot Google',          'https://support.google.com/google-ads/answer/2404197',                     'Google Ads landing page checker'),
				array('Mediapartners-Google', 'search',   'Mediapartners Google',   'https://support.google.com/webmasters/answer/1061943',                    'Google AdSense content matching'),
				array('FeedFetcher-Google',   'feed',     'Google FeedFetcher',     'https://developers.google.com/',                                           'Google feed/subscription fetcher'),
				array('bingbot',              'search',   'Bingbot',                'https://www.bing.com/webmasters/help/which-crawlers-does-bing-use-8c184ec0', 'Microsoft Bing search indexing'),
				array('BingPreview',          'search',   'Bing Preview',           'https://www.bing.com/webmasters/',                                         'Bing link preview generation'),
				array('msnbot',               'search',   'MSNBot',                 'https://www.bing.com/webmasters/',                                         'Legacy Microsoft search crawler'),
				array('adidxbot',             'search',   'Bing Ads Bot',           'https://www.bing.com/webmasters/',                                         'Bing advertising crawler'),
				array('Baiduspider',          'search',   'Baiduspider',            'http://www.baidu.com/search/spider.html',                                 'Baidu search indexing (China)'),
				array('YandexBot',            'search',   'YandexBot',              'https://yandex.com/support/webmaster/robot-workings/check-yandex-robots.html', 'Yandex search indexing (Russia)'),
				array('YandexImages',         'search',   'Yandex Images',          'https://yandex.com/support/webmaster/',                                    'Yandex image search indexing'),
				array('Slurp',                'search',   'Yahoo! Slurp',           'https://help.yahoo.com/kb/slurp-crawling-page-sln22600.html',             'Yahoo search indexing'),
				array('DuckDuckBot',          'search',   'DuckDuckBot',            'https://duckduckgo.com/duckduckbot',                                      'DuckDuckGo search indexing'),
				array('Sogou',                'search',   'Sogou Spider',           'http://www.sogou.com/docs/help/webmasters.htm',                           'Sogou search indexing (China)'),
				array('Exabot',               'search',   'Exabot',                 'https://www.exalead.com/search/webmasterguide',                           'Exalead search indexing (France)'),
				array('Qwantify',             'search',   'Qwantify',               'https://help.qwant.com/bot/',                                             'Qwant search indexing (EU)'),
				array('Applebot',             'search',   'Applebot',               'https://support.apple.com/en-us/111855',                                  'Apple Siri/Spotlight indexing'),
				array('PetalBot',             'search',   'PetalBot',               'https://webmaster.petalsearch.com/',                                       'Huawei Petal search indexing'),
				array('Bytespider',           'search',   'Bytespider',             'https://www.bytedance.com/',                                               'ByteDance/TikTok search indexing'),
				array('NaverBot',             'search',   'NaverBot',               'https://searchadvisor.naver.com/',                                         'Naver search indexing (South Korea)'),
				array('Yeti/',                'search',   'Yeti',                   'https://searchadvisor.naver.com/',                                         'Naver Yeti crawler'),
				array('CocCocBot',            'search',   'CocCocBot',              'https://help.coccoc.com/',                                                 'Coc Coc search indexing (Vietnam)'),
				array('Seznambot',            'search',   'Seznambot',              'https://napoveda.seznam.cz/en/seznambot/',                                'Seznam search indexing (Czech Republic)'),
				array('Mail\\.RU_Bot',        'search',   'Mail.RU Bot',            'https://help.mail.ru/',                                                    'Mail.ru search indexing (Russia)'),

				// ── Social / link preview bots ──────────────────────
				array('facebookexternalhit',  'social',   'Facebook Crawler',       'https://developers.facebook.com/docs/sharing/webmasters/crawler/',         'Facebook/Instagram link preview'),
				array('Facebot',              'social',   'Facebot',                'https://developers.facebook.com/',                                         'Facebook crawler variant'),
				array('meta-externalagent',   'social',   'Meta External Agent',    'https://developers.facebook.com/',                                         'Meta (Instagram/Threads) link preview'),
				array('Twitterbot',           'social',   'Twitterbot',             'https://developer.x.com/en/docs/twitter-for-websites/cards',               'X/Twitter card preview'),
				array('LinkedInBot',          'social',   'LinkedInBot',            'https://www.linkedin.com/help/linkedin/answer/a521928',                    'LinkedIn link preview'),
				array('Slackbot',             'social',   'Slackbot',               'https://api.slack.com/robots',                                             'Slack link unfurling'),
				array('Slack-ImgProxy',       'social',   'Slack Image Proxy',      'https://api.slack.com/robots',                                             'Slack image proxy'),
				array('vkShare',              'social',   'VK Share',               'https://vk.com/dev/share_details',                                        'VKontakte link preview'),
				array('Discordbot',           'social',   'Discordbot',             'https://discord.com/',                                                     'Discord embed preview'),
				array('TelegramBot',          'social',   'TelegramBot',            'https://core.telegram.org/bots',                                          'Telegram link preview'),
				array('WhatsApp',             'social',   'WhatsApp',               'https://www.whatsapp.com/',                                                'WhatsApp link preview'),
				array('Viber/',               'social',   'Viber',                  'https://www.viber.com/',                                                   'Viber link preview'),
				array('SkypeUriPreview',      'social',   'Skype Preview',          'https://www.skype.com/',                                                   'Skype link preview'),
				array('Pinterestbot',         'social',   'Pinterestbot',           'https://www.pinterest.com/bot.html',                                      'Pinterest pin crawler'),
				array('Snapchat',             'social',   'Snapchat',               'https://www.snapchat.com/',                                                'Snapchat link preview'),
				array('Redditbot',            'social',   'Redditbot',              'https://www.reddit.com/r/redditdev/',                                     'Reddit link preview'),
				array('iMessageBot',          'social',   'iMessage Bot',           'https://developer.apple.com/',                                             'Apple iMessage link preview'),
				array('Mastodon/',            'social',   'Mastodon',               'https://joinmastodon.org/',                                                'Mastodon/Fediverse link preview'),
				array('Pleroma/',             'social',   'Pleroma',                'https://pleroma.social/',                                                  'Pleroma/Fediverse link preview'),
				array('Misskey/',             'social',   'Misskey',                'https://misskey-hub.net/',                                                 'Misskey/Fediverse link preview'),

				// ── SEO / marketing crawlers ────────────────────────
				array('AhrefsBot',            'seo',      'AhrefsBot',              'https://ahrefs.com/robot/',                                                'Ahrefs backlink/SEO analysis'),
				array('AhrefsSiteAudit',      'seo',      'Ahrefs Site Audit',      'https://ahrefs.com/robot/',                                                'Ahrefs site audit crawler'),
				array('SemrushBot',           'seo',      'SemrushBot',             'https://www.semrush.com/bot.html',                                        'Semrush SEO analysis'),
				array('SiteAuditBot',         'seo',      'Semrush Site Audit',     'https://www.semrush.com/bot.html',                                        'Semrush site audit crawler'),
				array('MJ12bot',              'seo',      'Majestic MJ12bot',       'https://mj12bot.com/',                                                     'Majestic SEO backlink mapping'),
				array('DotBot',               'seo',      'DotBot (Moz)',           'https://moz.com/help/moz-procedures/crawlers/dotbot',                     'Moz link analysis'),
				array('rogerbot',             'seo',      'Rogerbot (Moz)',         'https://moz.com/help/moz-procedures/crawlers/rogerbot',                   'Moz link graph crawler'),
				array('MojeekBot',            'seo',      'MojeekBot',              'https://www.mojeek.com/bot.html',                                         'Mojeek independent search engine'),
				array('Screaming Frog',       'seo',      'Screaming Frog',         'https://www.screamingfrog.co.uk/seo-spider/',                             'SEO site audit tool'),
				array('NetpeakSpider',        'seo',      'Netpeak Spider',         'https://netpeaksoftware.com/spider',                                      'SEO site audit tool'),
				array('ContentKingApp',       'seo',      'ContentKing',            'https://www.contentkingapp.com/',                                         'Real-time SEO monitoring'),
				array('SiteimproveBot',       'seo',      'Siteimprove Bot',        'https://siteimprove.com/',                                                'Accessibility/SEO crawler'),
				array('SEOkicks',             'seo',      'SEOkicks',               'https://www.seokicks.de/robot.html',                                      'SEOkicks backlink crawler'),
				array('serpstatbot',          'seo',      'Serpstat Bot',            'https://serpstat.com/bot/',                                                'Serpstat SEO analysis'),
				array('DataForSeoBot',        'seo',      'DataForSEO Bot',         'https://dataforseo.com/dataforseo-bot',                                   'DataForSEO API crawler'),
				array('BLEXBot',              'seo',      'BLEXBot',                'http://webmeup-crawler.com/',                                              'WebMeUp backlink research'),
				array('LinkpadBot',           'seo',      'LinkpadBot',             'https://www.linkpad.ru/',                                                  'Linkpad backlink analysis'),
				array('ZoominfoBot',          'seo',      'ZoomInfo Bot',           'https://www.zoominfo.com/about-zoominfo/privacy-manage-profile',           'ZoomInfo B2B data collection'),
				array('Grapeshot',            'seo',      'Grapeshot (Oracle)',      'https://www.oracle.com/cx/advertising/',                                  'Oracle contextual targeting'),

				// ── AI / LLM crawlers and RAG scrapers ──────────────
				array('GPTBot',               'ai',       'GPTBot (OpenAI)',         'https://platform.openai.com/docs/bots',                                   'OpenAI model training data'),
				array('ChatGPT-User',         'ai',       'ChatGPT User (OpenAI)',   'https://platform.openai.com/docs/bots',                                   'ChatGPT live web browsing for users'),
				array('OAI-SearchBot',        'ai',       'OAI SearchBot (OpenAI)',  'https://platform.openai.com/docs/bots',                                   'OpenAI search index retrieval'),
				array('ClaudeBot',            'ai',       'ClaudeBot (Anthropic)',   'https://support.anthropic.com/en/articles/8896518',                       'Anthropic Claude training data'),
				array('Claude-Web',           'ai',       'Claude-Web (Anthropic)',  'https://support.anthropic.com/',                                          'Anthropic Claude web browsing (deprecated)'),
				array('anthropic-ai',         'ai',       'Anthropic AI',           'https://support.anthropic.com/',                                          'Anthropic crawler (deprecated)'),
				array('Claude-User',          'ai',       'Claude User',            'https://support.anthropic.com/',                                          'Anthropic Claude user browsing'),
				array('Claude-SearchBot',     'ai',       'Claude SearchBot',       'https://support.anthropic.com/',                                          'Anthropic Claude search index'),
				array('PerplexityBot',        'ai',       'PerplexityBot',          'https://docs.perplexity.ai/docs/perplexity-bot',                          'Perplexity AI answer engine'),
				array('cohere-ai',            'ai',       'Cohere AI',              'https://cohere.com/',                                                      'Cohere model training'),
				array('Diffbot',              'ai',       'Diffbot',                'https://www.diffbot.com/',                                                 'Structured data extraction AI'),
				array('YouBot',               'ai',       'You.com Bot',            'https://you.com/',                                                         'You.com AI search engine'),
				array('Timpibot',             'ai',       'Timpibot',               'https://timpi.io/',                                                        'Timpi decentralized search'),
				array('VelenpublicBot',       'ai',       'Velen Bot',              'https://velen.io/',                                                        'Velen AI indexing'),
				array('Ai2Bot',               'ai',       'AI2 Bot (Allen AI)',     'https://allenai.org/',                                                     'Allen AI research crawling'),
				array('Kangaroo Bot',         'ai',       'Kangaroo Bot',           '',                                                                         'AI data collection'),
				array('CCBot',                'ai',       'Common Crawl Bot',       'https://commoncrawl.org/faq/',                                            'Common Crawl open dataset'),
				array('FacebookBot',          'ai',       'FacebookBot (Meta AI)',   'https://developers.facebook.com/',                                        'Meta AI model training'),
				array('ImagesiftBot',         'ai',       'ImageSift Bot',          '',                                                                         'Image dataset collection'),
				array('Omgilibot',            'ai',       'Omgili Bot',             'https://omgili.com/',                                                      'Discussion/forum data mining'),
				array('Webzio-Extended',      'ai',       'Webz.io Extended',       'https://webz.io/',                                                         'Web data feed for AI'),
				array('PiplBot',              'ai',       'PiplBot',                'https://pipl.com/',                                                        'People search data collection'),
				array('img2dataset',          'ai',       'img2dataset',            'https://github.com/rom1504/img2dataset',                                  'Image dataset downloader'),

				// ── Monitoring / uptime bots ────────────────────────
				array('Pingdom',              'monitor',  'Pingdom',                'https://www.pingdom.com/',                                                 'Website uptime monitoring'),
				array('UptimeRobot',          'monitor',  'UptimeRobot',            'https://uptimerobot.com/',                                                 'Website uptime monitoring'),
				array('BetterStackBot',       'monitor',  'BetterStack Bot',        'https://betterstack.com/',                                                 'Uptime and incident monitoring'),
				array('StatusCake',           'monitor',  'StatusCake',             'https://www.statuscake.com/',                                              'Uptime and performance monitoring'),
				array('NodeUptime',           'monitor',  'NodePing',               'https://nodeping.com/',                                                    'Server monitoring'),
				array('Montastic',            'monitor',  'Montastic',              'https://montastic.com/',                                                   'Simple uptime monitoring'),
				array('Site24x7',             'monitor',  'Site24x7',               'https://www.site24x7.com/',                                               'Website and server monitoring'),
				array('Checkly/',             'monitor',  'Checkly',                'https://www.checklyhq.com/',                                              'API and browser check monitoring'),
				array('cron-job\\.org',       'monitor',  'cron-job.org',           'https://cron-job.org/',                                                    'Scheduled URL pings'),
				array('NewRelicPinger',       'monitor',  'New Relic Pinger',       'https://newrelic.com/',                                                    'New Relic synthetic monitoring'),
				array('Datadog Agent',        'monitor',  'Datadog Agent',          'https://www.datadoghq.com/',                                              'Datadog infrastructure monitoring'),
				array('PagerDuty',            'monitor',  'PagerDuty',              'https://www.pagerduty.com/',                                              'Incident management checks'),
				array('CloudWatchSynth',      'monitor',  'AWS CloudWatch',         'https://aws.amazon.com/cloudwatch/',                                      'AWS synthetic canary monitoring'),

				// ── Security scanners ───────────────────────────────
				array('Shodan',               'security', 'Shodan',                 'https://www.shodan.io/',                                                   'Internet-wide device/port scanner'),
				array('CensysInspect',        'security', 'Censys',                 'https://censys.io/',                                                       'Internet-wide security scanner'),
				array('Nessus',               'security', 'Nessus (Tenable)',       'https://www.tenable.com/products/nessus',                                 'Vulnerability scanner'),
				array('Qualys',               'security', 'Qualys',                 'https://www.qualys.com/',                                                  'Cloud security/compliance scanner'),
				array('Nikto',                'security', 'Nikto',                  'https://cirt.net/Nikto2',                                                  'Open-source web server scanner'),
				array('sqlmap',               'security', 'sqlmap',                 'https://sqlmap.org/',                                                      'SQL injection detection tool'),
				array('Burp',                 'security', 'Burp Suite',             'https://portswigger.net/burp',                                            'Web security testing proxy'),
				array('ZAP',                  'security', 'OWASP ZAP',             'https://www.zaproxy.org/',                                                 'Open-source web app security scanner'),
				array('w3af',                 'security', 'w3af',                   'http://w3af.org/',                                                         'Web application attack framework'),
				array('Nmap',                 'security', 'Nmap Scripting Engine',  'https://nmap.org/',                                                        'Network scanner with HTTP probes'),
				array('WPScan',               'security', 'WPScan',                'https://wpscan.com/',                                                      'WordPress vulnerability scanner'),
				array('wpscan',               'security', 'WPScan',                'https://wpscan.com/',                                                      'WordPress vulnerability scanner'),
				array('BitSightBot',          'security', 'BitSight Bot',           'https://www.bitsight.com/',                                               'Security ratings scanner'),
				array('SecurityHeaders',      'security', 'SecurityHeaders.com',    'https://securityheaders.com/',                                            'HTTP security header checker'),
				array('zgrab',                'security', 'ZGrab',                  'https://github.com/zmap/zgrab2',                                          'ZMap project application scanner'),
				array('masscan',              'security', 'Masscan',                'https://github.com/robertdavidgraham/masscan',                            'Mass IP port scanner'),

				// ── Feed fetchers / validators ──────────────────────
				array('Feedly/',              'feed',     'Feedly',                 'https://feedly.com/',                                                      'RSS/Atom feed reader'),
				array('Feedbin',              'feed',     'Feedbin',                'https://feedbin.com/',                                                     'RSS feed reader'),
				array('NewsBlur',             'feed',     'NewsBlur',               'https://newsblur.com/',                                                    'RSS feed reader'),
				array('Inoreader',            'feed',     'Inoreader',              'https://www.inoreader.com/',                                               'RSS feed reader'),
				array('theoldreader\\.com',   'feed',     'The Old Reader',         'https://theoldreader.com/',                                                'RSS feed reader'),
				array('Miniflux/',            'feed',     'Miniflux',               'https://miniflux.app/',                                                    'Minimalist feed reader'),
				array('TinyTinyRSS',          'feed',     'Tiny Tiny RSS',          'https://tt-rss.org/',                                                      'Self-hosted feed reader'),
				array('FreshRSS/',            'feed',     'FreshRSS',               'https://freshrss.org/',                                                    'Self-hosted feed reader'),
				array('W3C_Validator',        'feed',     'W3C Validator',          'https://validator.w3.org/',                                                'W3C HTML/CSS validator'),
				array('W3C-checklink',        'feed',     'W3C Link Checker',       'https://validator.w3.org/checklink',                                      'W3C broken link checker'),
				array('W3C-mobileOK',         'feed',     'W3C Mobile Checker',     'https://validator.w3.org/mobile/',                                        'W3C mobile compatibility checker'),
				array('validator\\.nu',       'feed',     'Validator.nu',           'https://validator.nu/',                                                    'HTML5 validator'),
				array('Google-Structured-Data-Testing-Tool', 'feed', 'Google Rich Results', 'https://search.google.com/test/rich-results', 'Google structured data validator'),

				// ── Headless browsers / testing ──────────────────────
				array('HeadlessChrome',       'headless', 'Headless Chrome',        'https://developer.chrome.com/docs/chromium/headless',                      'Puppeteer/Playwright headless browser'),
				array('PhantomJS',            'headless', 'PhantomJS',              'https://phantomjs.org/',                                                   'Headless WebKit browser (legacy)'),
				array('Selenium',             'headless', 'Selenium',               'https://www.selenium.dev/',                                                'Browser automation framework'),
				array('WebDriver',            'headless', 'WebDriver',              'https://www.w3.org/TR/webdriver/',                                        'W3C browser automation protocol'),
				array('PTST/',                'headless', 'Playwright Test',        'https://playwright.dev/',                                                  'Playwright testing framework'),
				array('Lighthouse',           'headless', 'Google Lighthouse',      'https://developer.chrome.com/docs/lighthouse/',                            'Page quality/performance audit'),
				array('PageSpeed',            'headless', 'Google PageSpeed',       'https://pagespeed.web.dev/',                                               'Page speed analysis'),
				array('Chrome-Lighthouse',    'headless', 'Chrome Lighthouse',      'https://developer.chrome.com/docs/lighthouse/',                            'Lighthouse via Chrome DevTools'),
				array('GTmetrix',             'headless', 'GTmetrix',               'https://gtmetrix.com/',                                                    'Page performance analysis'),
				array('WebPageTest',          'headless', 'WebPageTest',            'https://www.webpagetest.org/',                                             'Page load performance testing'),
				array('Speed Insights',       'headless', 'Speed Insights',         'https://pagespeed.web.dev/',                                               'Google PageSpeed Insights'),

				// ── HTTP libraries (scripts, not browsers) ──────────
				array('curl/',                'library',  'curl',                   'https://curl.se/',                                                         'Command-line HTTP client'),
				array('Wget/',                'library',  'Wget',                   'https://www.gnu.org/software/wget/',                                      'Command-line file downloader'),
				array('python-requests',      'library',  'Python Requests',        'https://requests.readthedocs.io/',                                        'Python HTTP library'),
				array('python-httpx',         'library',  'Python HTTPX',           'https://www.python-httpx.org/',                                            'Python async HTTP library'),
				array('Python-urllib',        'library',  'Python urllib',          'https://docs.python.org/3/library/urllib.html',                            'Python standard HTTP library'),
				array('aiohttp/',             'library',  'Python aiohttp',         'https://docs.aiohttp.org/',                                               'Python async HTTP library'),
				array('scrapy/',              'library',  'Scrapy',                 'https://scrapy.org/',                                                      'Python web scraping framework'),
				array('httpx/',               'library',  'httpx (Go)',             'https://github.com/projectdiscovery/httpx',                               'Go HTTP toolkit'),
				array('Go-http-client',       'library',  'Go HTTP Client',         'https://pkg.go.dev/net/http',                                             'Go standard HTTP library'),
				array('Java/',                'library',  'Java HTTP',              'https://docs.oracle.com/en/java/',                                        'Java HTTP client'),
				array('Apache-HttpClient',    'library',  'Apache HttpClient',      'https://hc.apache.org/',                                                   'Java Apache HTTP library'),
				array('okhttp/',              'library',  'OkHttp',                 'https://square.github.io/okhttp/',                                        'Java/Kotlin HTTP client'),
				array('axios/',               'library',  'Axios',                  'https://axios-http.com/',                                                  'Node.js HTTP client'),
				array('node-fetch',           'library',  'node-fetch',             'https://github.com/node-fetch/node-fetch',                                'Node.js fetch polyfill'),
				array('undici/',              'library',  'Undici',                 'https://undici.nodejs.org/',                                               'Node.js HTTP/1.1 client'),
				array('libwww-perl',          'library',  'libwww-perl (LWP)',      'https://metacpan.org/pod/LWP',                                            'Perl HTTP library'),
				array('Ruby/',                'library',  'Ruby HTTP',              'https://docs.ruby-lang.org/en/master/Net/HTTP.html',                      'Ruby standard HTTP library'),
				array('Faraday/',             'library',  'Faraday (Ruby)',         'https://lostisland.github.io/faraday/',                                   'Ruby HTTP client middleware'),
				array('Typhoeus',             'library',  'Typhoeus (Ruby)',        'https://typhoeus.github.io/',                                              'Ruby parallel HTTP client'),
				array('Mechanize',            'library',  'Mechanize',              'https://mechanize.readthedocs.io/',                                        'Headless browser library'),
				array('Guzzle',               'library',  'Guzzle (PHP)',           'https://docs.guzzlephp.org/',                                             'PHP HTTP client'),
				array('GuzzleHttp',           'library',  'GuzzleHttp (PHP)',       'https://docs.guzzlephp.org/',                                             'PHP HTTP client'),
				array('ReactorHTTP',          'library',  'ReactPHP HTTP',          'https://reactphp.org/',                                                    'PHP async HTTP client'),
				array('Dart/',                'library',  'Dart HTTP',              'https://dart.dev/',                                                         'Dart HTTP client'),
				array('Deno/',                'library',  'Deno',                   'https://deno.com/',                                                         'Deno runtime fetch'),
				array('Bun/',                 'library',  'Bun',                    'https://bun.sh/',                                                           'Bun runtime fetch'),
				array('RestSharp',            'library',  'RestSharp (C#)',         'https://restsharp.dev/',                                                   '.NET REST client'),
				array('PostmanRuntime',       'library',  'Postman',                'https://www.postman.com/',                                                 'API development/testing tool'),
				array('insomnia/',            'library',  'Insomnia',               'https://insomnia.rest/',                                                   'API client/testing tool'),
				array('HTTPie/',              'library',  'HTTPie',                 'https://httpie.io/',                                                        'User-friendly HTTP client'),

				// ── Web archivers ───────────────────────────────────
				array('Wayback',              'archiver', 'Wayback Machine',        'https://web.archive.org/',                                                 'Internet Archive page snapshots'),
				array('archive\\.org_bot',    'archiver', 'Archive.org Bot',        'https://archive.org/',                                                     'Internet Archive crawler'),
				array('ia_archiver',          'archiver', 'Alexa/IA Archiver',      'https://archive.org/',                                                     'Internet Archive legacy crawler'),
				array('ArchiveTeam',          'archiver', 'Archive Team',           'https://archiveteam.org/',                                                 'Community web archiving project'),
				array('Heritrix/',            'archiver', 'Heritrix',               'https://github.com/internetarchive/heritrix3',                            'Internet Archive web crawler engine'),
			);
		}

		// ── Match ───────────────────────────────────────────────────
		foreach ($bots as $bot) {
			$escaped = str_replace('/', '\\/', $bot[0]);
			if (preg_match('/' . $escaped . '/i', $userAgent)) {
				return array(
					'category' => $bot[1],
					'match'    => $bot[0],
					'name'     => $bot[2],
					'url'      => $bot[3],
					'purpose'  => $bot[4]
				);
			}
		}

		return null;
	}

	// Per-request cache. A class property, so persistent servers can reset it.
	protected static $isEmbed_result = null;

	/**
	 * Use this to determine whether or not the request is being made
	 * to fill a frame or iframe.
	 * @method isEmbed
	 * @static
	 * @return {string} The contents of `Q.embed` if it is present.
	 */
	static function isEmbed()
	{
		if (isset(self::$isEmbed_result)) {
			return self::$isEmbed_result;
		}
		/**
		 * @event Q/request/isEmbed {before}
		 * @return {string}
		 */
		self::$isEmbed_result = Q::event('Q/request/isEmbed', array(), 'before');
		if (isset(self::$isEmbed_result)) {
			return self::$isEmbed_result;
		}
		self::$isEmbed_result = (Q::$controller === 'Q_EmbedController')
			|| Q_Request::special('embed', false);
		return self::$isEmbed_result;
	}
	
	
	// Per-request cache. A class property, so persistent servers can reset it.
	protected static $isAjax_result = null;

	/**
	 * Use this to determine whether or not it the client expects
	 * JSON in the response, or this is an "AJAX" request
	 * @method isAjax
	 * @static
	 * @return {string} The contents of `Q.ajax` if it is present.
	 */
	static function isAjax()
	{
		if (isset(self::$isAjax_result)) {
			return self::$isAjax_result;
		}
		/**
		 * @event Q/request/isAjax {before}
		 * @return {string}
		 */
		self::$isAjax_result = Q::event('Q/request/isAjax', array(), 'before');
		if (isset(self::$isAjax_result)) {
			return self::$isAjax_result;
		}
		self::$isAjax_result = Q_Request::special('ajax', false);
		if (self::$isAjax_result === false) {
			self::$isAjax_result = self::expectsJSON();
		}
		return self::$isAjax_result;
	}

	/**
	 * Use this to determine whether the client expects JSON
	 * in the response
	 * @method expectsJSON
	 * @static
	 * @return {string} The contents of `Q.ajax` if it is present.
	 */
	static function expectsJSON()
	{
		$accept = isset($_SERVER['HTTP_ACCEPT'])
			? strtolower($_SERVER['HTTP_ACCEPT'])
			: '';

		if ($accept === '') {
			return false;
		}

		$types = array_map('trim', explode(',', $accept));
		$acceptsJson = false;

		foreach ($types as $type) {
			// Strip q-value
			$type = preg_replace('/;q=[0-9.]+$/', '', $type);

			// application/json or application/*+json
			if ($type === 'application/json'
			|| preg_match('#^application/.+\+json$#', $type)
			) {
				$acceptsJson = true;
				continue;
			}

			// */* is neutral
			if ($type === '*/*') {
				continue;
			}
		}

		return $acceptsJson;
	}


	/**
	 * Use this to determine whether or not we should work with
	 * "Q-Cookie-JS" request headers, and "Set-Cookie-JS" response headers.
	 * @method shouldUseCookieJS
	 * @static
	 * @return {boolean}
	 */
	static function shouldUseCookieJS()
	{
		return Q_Request::isEmbed() or self::cookieJS();
	}

	/**
	 * Get the Cookie-JS request header, if any
	 * @method cookieJS
	 * @static
	 * @return {string} Returns the header, or an empty string
	 */
	static function cookieJS()
	{
		return Q::ifset($_SERVER, 'HTTP_Q_COOKIE_JS', '');
	}

	/**
	 * Called by dispatcher to merge the cookies
	 * @method mergeCookieJS
	 * @static
	 * @return {boolean} Whether anything was merged
	 */
	static function mergeCookieJS()
	{
		if (!self::shouldUseCookieJS()) {
			return false;
		}
		$cookieJS = self::cookieJS();
		if (!$cookieJS) {
			return false;
		}
		$parts = explode(';', $cookieJS);
		foreach ($parts as $p) {
			$parts2 = explode('=', $p, 2);
			if (count($parts2) === 1) {
				continue;
			}
			$_COOKIE[$parts2[0]] = $parts2[1];
		}
		return true;
	}
	
	// Per-request cache. A class property, so persistent servers can reset it.
	protected static $shouldLoadExtras_result = null;

	/**
	 * Use this to determine whether or not we have a request to also "loadExtras".
	 * which may be expecting responseExtras or sessionExtras.
	 * request, and is expecting responseExtras.
	 * @method shouldLoadExtras
	 * @param {string} [$type=null]
	 *  You can leave this blank to see if any any extras are expected
	 *  to be returned with the AJAX response.
	 *  You can pass "response" or "session" here to see if additionally
	 *  responseExtras or sessionExtras were requested, respectively.
	 *  If yes, then the "Q/response" event handler will fire the
	 *  "Q/responseExtras" and/or "Q/sessionExtras" events, respectively.
	 * @static
	 * @return {boolean} The contents of `Q.loadExtras` if it is present.
	 */
	static function shouldLoadExtras($type = null)
	{
		if (isset(self::$shouldLoadExtras_result)) {
			return self::$shouldLoadExtras_result;
		}
		/**
		 * @event Q/request/shouldLoadExtras {before}
		 * @return {string}
		 */
		self::$shouldLoadExtras_result = Q::event('Q/request/shouldLoadExtras', array(), 'before');
		if (isset(self::$shouldLoadExtras_result)) {
			return self::$shouldLoadExtras_result;
		}
		$loadExtras = Q_Request::special('loadExtras', false);
		if ($loadExtras && $type === 'response') {
			return true; // if any extras are requested, then send responseExtras
		}
		if (filter_var($loadExtras, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true) {
			$loadExtras = 'all';
		}
		if (!$loadExtras) {
			if (!Q_Request::isAjax()) {
				// SECURITY: Should load all types of extras, but make sure
				// unencrypted HTTP or CORS doesn't allow third parties to steal this data.
				return true;
			} else {
				// Don't load any extras
				return false;	
			}
		}
		if ($type) {
			if ($loadExtras === 'all') {
				return true; // all extras
			}
			if (is_string($loadExtras)) {
				$loadExtras = explode(',', $loadExtras);
			}
			return in_array($type, $loadExtras);
		}
		return true;
	}
	
	// Per-request cache. A class property, so persistent servers can reset it.
	protected static $isMobile_result = null;

	/**
	 * Detects whether the request is coming from a mobile browser
	 * @method isMobile
	 * @static
	 * @param {boolean} [$ignoreCookie=false]
	 *  Set to true, to ignore Q_formFactor cookie
	 * @return {boolean}
	 */
	static function isMobile($ignoreCookie = false)
	{
		if (isset(self::$isMobile_result)) {
			return self::$isMobile_result;
		}
		/**
		 * @event Q/request/isMobile {before}
		 * @return {boolean}
		 */
		self::$isMobile_result = Q::event('Q/request/isMobile', array(), 'before');
		if (isset(self::$isMobile_result)) {
			return self::$isMobile_result;
		}
		if (empty($ignoreCookie)) {
			$form = Q_Request::special('formFactor');
			if (isset($form)) {
				return (strtolower($form) === 'mobile');
			}
		}
		return (Q_Request::isTouchscreen() and !Q_Request::isTablet());
	}
	
	// Per-request cache. A class property, so persistent servers can reset it.
	protected static $isTablet_result = null;

	/**
	 * Detects whether the request is coming from a tablet browser
	 * @method isTablet
	 * @static
	 * @param {boolean} [$ignoreCookie=false]
	 *  Set to true, to ignore Q_formFactor cookie
	 * @return {boolean}
	 */
	static function isTablet($ignoreCookie = false)
	{
		if (isset(self::$isTablet_result)) {
			return self::$isTablet_result;
		}
		/**
		 * @event Q/request/isTablet {before}
		 * @return {boolean}
		 */
		self::$isTablet_result = Q::event('Q/request/isTablet', array(), 'before');
		if (isset(self::$isTablet_result)) {
			return self::$isTablet_result;
		}
		if (empty($ignoreCookie)) {
			$form = Q_Request::special('formFactor');
			if (isset($form)) {
				return strtolower($form) === 'tablet';
			}
		}
		if (!isset($_SERVER['HTTP_USER_AGENT'])) {
			return null;
		}
		$useragent = $_SERVER['HTTP_USER_AGENT'];
		if (preg_match('/tablet|ipad/i', $useragent)) {
			return true;
		}
		if (self::isTouchscreen() and !preg_match('/mobi/i', $useragent)) {
			return true;
		}
		return false;
	}
	
	/**
	 * Detects whether the request is coming from a browser which supports touch events
	 * @method isTouchscreen
	 * @static
	 * @return {boolean}
	 */
	static function isTouchscreen()
	{
		$touchscreen = Q_Request::special('touchscreen');
		if (isset($touchscreen)) {
			return !!$touchscreen;
		}
		if (!isset($_SERVER['HTTP_USER_AGENT'])) {
			return null;
		}
		$useragent = $_SERVER['HTTP_USER_AGENT'];
		return preg_match('/(android|bb\d+|meego).+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|mobile.+firefox|netfront|opera m(ob|in)i|palm( os)?|phone|p(ixi|re)\/|plucker|pocket|psp|series(4|6)0|symbian|treo|up\.(browser|link)|vodafone|wap|windows ce|xda|xiino/i',$useragent)||preg_match('/1207|6310|6590|3gso|4thp|50[1-6]i|770s|802s|a wa|abac|ac(er|oo|s\-)|ai(ko|rn)|al(av|ca|co)|amoi|an(ex|ny|yw)|aptu|ar(ch|go)|as(te|us)|attw|au(di|\-m|r |s )|avan|be(ck|ll|nq)|bi(lb|rd)|bl(ac|az)|br(e|v)w|bumb|bw\-(n|u)|c55\/|capi|ccwa|cdm\-|cell|chtm|cldc|cmd\-|co(mp|nd)|craw|da(it|ll|ng)|dbte|dc\-s|devi|dica|dmob|do(c|p)o|ds(12|\-d)|el(49|ai)|em(l2|ul)|er(ic|k0)|esl8|ez([4-7]0|os|wa|ze)|fetc|fly(\-|_)|g1 u|g560|gene|gf\-5|g\-mo|go(\.w|od)|gr(ad|un)|haie|hcit|hd\-(m|p|t)|hei\-|hi(pt|ta)|hp( i|ip)|hs\-c|ht(c(\-| |_|a|g|p|s|t)|tp)|hu(aw|tc)|i\-(20|go|ma)|i230|iac( |\-|\/)|ibro|idea|ig01|ikom|im1k|inno|ipaq|iris|ja(t|v)a|jbro|jemu|jigs|kddi|keji|kgt( |\/)|klon|kpt |kwc\-|kyo(c|k)|le(no|xi)|lg( g|\/(k|l|u)|50|54|\-[a-w])|libw|lynx|m1\-w|m3ga|m50\/|ma(te|ui|xo)|mc(01|21|ca)|m\-cr|me(rc|ri)|mi(o8|oa|ts)|mmef|mo(01|02|bi|de|do|t(\-| |o|v)|zz)|mt(50|p1|v )|mwbp|mywa|n10[0-2]|n20[2-3]|n30(0|2)|n50(0|2|5)|n7(0(0|1)|10)|ne((c|m)\-|on|tf|wf|wg|wt)|nok(6|i)|nzph|o2im|op(ti|wv)|oran|owg1|p800|pan(a|d|t)|pdxg|pg(13|\-([1-8]|c))|phil|pire|pl(ay|uc)|pn\-2|po(ck|rt|se)|prox|psio|pt\-g|qa\-a|qc(07|12|21|32|60|\-[2-7]|i\-)|qtek|r380|r600|raks|rim9|ro(ve|zo)|s55\/|sa(ge|ma|mm|ms|ny|va)|sc(01|h\-|oo|p\-)|sdk\/|se(c(\-|0|1)|47|mc|nd|ri)|sgh\-|shar|sie(\-|m)|sk\-0|sl(45|id)|sm(al|ar|b3|it|t5)|so(ft|ny)|sp(01|h\-|v\-|v )|sy(01|mb)|t2(18|50)|t6(00|10|18)|ta(gt|lk)|tcl\-|tdg\-|tel(i|m)|tim\-|t\-mo|to(pl|sh)|ts(70|m\-|m3|m5)|tx\-9|up(\.b|g1|si)|utst|v400|v750|veri|vi(rg|te)|vk(40|5[0-3]|\-v)|vm40|voda|vulc|vx(52|53|60|61|70|80|81|83|85|98)|w3c(\-| )|webc|whit|wi(g |nc|nw)|wmlb|wonu|x700|yas\-|your|zeto|zte\-/i',substr($useragent,0,4))
			? true: false;
	}

	// Per-request cache. A class property, so persistent servers can reset it.
	protected static $isIE_result = null;

	/**
	 * Detects whether the request is coming from an Internet Explorer browser
	 * @method isIE
	 * @static
	 * @param {number} [$min_version=0] optional minimum version of IE to check (major number like 7, 8, 9 etc).
	 * If provided, the method will return true only if the browser is IE and the major version is greater or equal than $min_version.
	 * @param {number} [$max_version=0] optional maximum version of IE to check (major number like 7, 8, 9 etc).
	 * If provided, the method will return true only if the browser is IE and the major version is less or equal than $max_version.
	 * @return {boolean}
	 */
	static function isIE($min_version = 0, $max_version = 100)
	{
		if (isset(self::$isIE_result)) {
			return self::$isIE_result;
		}
		if (!isset($_SERVER['HTTP_USER_AGENT'])) {
			return null;
		}
		$useragent = $_SERVER['HTTP_USER_AGENT'];
		preg_match('/(MSIE) (\d)/i', $useragent, $matches);
		$version = false;
		if (count($matches) == 3) {
			$version = intval($matches[2]);
		} else {
			preg_match('/Trident.*rv:(\d+)/', $useragent, $matches);
			if (count($matches) == 2) {
				$version = intval($matches[1]);
			}
		}
		if ($version) {
			self::$isIE_result = ($version >= $min_version && $version <= $max_version);
		}
		return self::$isIE_result;
	}
	
	/**
	 * Detects whether the request is coming from an Internet Explorer browser
	 * @method isAndroidStock
	 * @static
	 * If provided, the method will return true only if the platform is Android and the major version is less or equal than $max_version.
	 * @return {boolean}
	 */
	static function isAndroidStock()
	{
		if (!isset($_SERVER['HTTP_USER_AGENT'])) {
			return null;
		}
		if (self::platform() !== 'android') {
			return false;
		}
		$useragent = $_SERVER['HTTP_USER_AGENT'];
		return !!preg_match('/Android\s+([0-9\.]+)/i', $useragent);
	}
	
	// Per-request cache. A class property, so persistent servers can reset it.
	protected static $isWebView_result = null;

	/**
	 * Detects whether the request is coming from a WebView on a mobile browser
	 * @method isWebView
	 * @static
	 * @return {boolean}
	 */
	static function isWebView()
	{
		if (isset(self::$isWebView_result)) {
			return self::$isWebView_result;
		}
		/**
		 * @event Q/request/isWebView {before}
		 * @return {boolean}
		 */
		self::$isWebView_result = Q::event('Q/request/isWebView', array(), 'before');
		if (isset(self::$isWebView_result)) {
			return self::$isWebView_result;
		}
		$webview = Q_Request::special('webview');
		if (isset($webview)) {
			return !!$webview;
		}
		if (!isset($_SERVER['HTTP_USER_AGENT'])) {
			return null;
		}
		$useragent = $_SERVER['HTTP_USER_AGENT'];
		if (preg_match('/(.*)QWebView(.*)/', $useragent)
		or preg_match('/(.*)QCordova(.*)/', $useragent)
		or preg_match('/(iPhone|iPod|iPad).*AppleWebKit(?!.*Version)/i', $useragent)) {
			return true;
		}
		return false;
	}
	
	// Per-request cache. A class property, so persistent servers can reset it.
	protected static $isCordova_result = null;

	/**
	 * Detects whether the request is coming from a WebView enabled with Cordova
	 * @method isCordova
	 * @static
	 * @return {string|boolean} The version of the cordova, or false if not cordova.
	 */
	static function isCordova()
	{
		if (isset(self::$isCordova_result)) {
			return self::$isCordova_result;
		}
		if (!isset($_SERVER['HTTP_USER_AGENT'])) {
			return null;
		}
		$useragent = $_SERVER['HTTP_USER_AGENT'];
		$version = Q_Request::special('cordova', null);
		if ($version or preg_match('/(.*)QCordova(.*)/', $useragent)) {
			return $version ? $version : "?";
		}
		return false;
	}
	
	/**
	 * Returns the form factor based on the user agent
	 * @method formFactor
	 * @static
	 * @return {string} can be either 'mobile', 'tablet', or 'desktop'
	 */
	static function formFactor()
	{
		$form = Q_Request::special('formFactor');
		if (isset($form)) {
			return $form;
		}
		return self::isMobile() ? 'mobile' : (self::isTablet() ? 'tablet' : 'desktop');
	}
	
	/**
	 * Gets a field passed in special part of the request
	 * @method special
	 * @param {string} $fieldname the name of the field, which can be namespaced as "Module.fieldname"
	 * @param {mixed} $default optionally what to return if field is missing
	 * @param {array} [$source=null] optionally provide an array to use instead of $_REQUEST
	 * @static
	 * @return {mixed|null}
	 */
	static function special($fieldname, $default = null, $source = null)
	{
		if ($source) {
			if (isset($source["Q.$fieldname"])) {
				return $source["Q.$fieldname"];
			}
		} else {
			$source = array_merge($_GET, $_POST);
		}
		// Try with dots first. It may be parsed from JSON.
		if (isset($source["Q.$fieldname"])) {
			return $source["Q.$fieldname"];
		}
		// PHP replaces dots with underscores in HTTP requests
		if (isset($source["Q_$fieldname"])) {
			return $source["Q_$fieldname"];
		}
		$fieldname = str_replace(array('/', '.'), '_', $fieldname);
		if (isset($source["Q_$fieldname"])) {
			return $source["Q_$fieldname"];
		}
		
		return $default;
	}

	/**
	 * Returns a string identifying user browser's platform.
	 * @method platform
	 * @static
	 * @return {string}
	 */
	static function platform()
	{
		if ($result = Q::event('Q/Request/platform', array(), 'before')) {
			return $result;
		}
		if (!isset($_SERVER['HTTP_USER_AGENT'])) {
			return null;
		}
		$useragent = $_SERVER['HTTP_USER_AGENT'];
		if (preg_match('/ip(hone|od|ad)/i', $useragent)) {
			return 'ios';
		} else if (preg_match('/android/i', $useragent)) {
			return 'android';
		} else if (preg_match('/mac/i', $useragent)) {
			return 'mac';
		} else if (preg_match('/linux/i', $useragent)) {
			return 'linux';
		} else if (preg_match('/windows/i', $useragent)) {
			return 'windows';
		}
	}
	
	/**
	 * Returns a string identifying a custom value in the useragent string
	 * @method customUserAgentString
	 * @static
	 * @return {string|null}
	 */
	static function customUserAgentString()
	{
		if (!isset($_SERVER['HTTP_USER_AGENT'])) {
			return null;
		}
		$useragent = $_SERVER['HTTP_USER_AGENT'];
		if (preg_match('/Q-custom\((.*)\)/', $useragent, $matches)) {
			return $matches[1];
		} else {
			return null;
		}
	}

	/**
	 * Returns a string identifying user platform version.
	 * @method OSVersion
	 * @static
	 * @return {string|null}
	 */
	static function OSVersion() {
		if (!isset($_SERVER['HTTP_USER_AGENT'])) {
			return null;
		}

		$platform = self::platform();
		$ua = $_SERVER['HTTP_USER_AGENT'];

		$patterns = [
			'ios'     => '/\bOS\s+([0-9][0-9_.]*)\b/i',            // e.g. "OS 17_5" -> "17_5"
			'android' => '/\bAndroid\s+([0-9][0-9_.]*)\b/i',       // e.g. "Android 14" -> "14"
			'mac'     => '/\bMac\s?OS\s?X\s+([0-9][0-9_.]*)\b/i',  // e.g. "Mac OS X 10_15_7"
			'windows' => '/\bWindows\s+NT\s+([0-9][0-9_.]*)\b/i',  // e.g. "Windows NT 10.0"
			'linux'   => '/\bLinux(?:\/| )([0-9][0-9_.]*)\b/i'     // rarely present
		];

		if (isset($patterns[$platform]) && preg_match($patterns[$platform], $ua, $m)) {
			return self::normalizeVersion($m[1]);
		}

		// Fallbacks by platform if the primary pattern didn't match
		switch ($platform) {
			case 'ios':
				// Older iOS Safari sometimes has "... OS 17_0 like Mac OS X)"
				if (preg_match('/\bOS\s+([0-9][0-9_.]*)(?=\s+like\s+Mac\s+OS\s+X)/i', $ua, $m)) {
					return self::normalizeVersion($m[1]);
				}
				break;
			case 'mac':
				// Sometimes shows as "Intel Mac OS X 10_15_7)"
				if (preg_match('/Macintosh.*?\(.*?OS\s+X\s+([0-9][0-9_.]*)/i', $ua, $m)) {
					return self::normalizeVersion($m[1]);
				}
				break;
		}

		return null;
	}

	/**
	 * Normalize a captured version token:
	 * - Convert underscores to dots
	 * - Strip non [0-9 .]
	 * - Collapse multiple dots
	 * - Trim leading/trailing dots
	 * Returns null if nothing usable remains.
	 */
	private static function normalizeVersion($v) {
		$v = str_replace('_', '.', $v);
		$v = preg_replace('/[^0-9.]/', '', $v);
		$v = preg_replace('/\.{2,}/', '.', $v);
		$v = trim($v, '.');
		return ($v === '') ? null : $v;
	}


	/**
	 * Parses the cookie headers and returns cookie values.
	 *
	 * Default: returns a single string value (the last occurrence in the header,
	 * matching $_COOKIE semantics), or null if the cookie isn't present.
	 *
	 * With $all=true: returns an array of all values (the same cookie name can
	 * appear multiple times in the Cookie header).
	 *
	 * With $name=null: returns all cookies as an associative array. The value
	 * shape depends on $all: scalar (last occurrence) when false, array of all
	 * occurrences when true.
	 *
	 * @method getCookies
	 * @static
	 * @param {string} [$name=null] The name of the cookie. If null, returns all cookies.
	 * @param {boolean} [$all=false] If true, return all occurrences of the cookie
	 *  as an array, instead of just the last one.
	 * @return {string|array|null} See description above.
	 */
	static function getCookies($name = null, $all = false)
	{
		$cookie = isset($_SERVER['HTTP_COOKIE']) ? $_SERVER['HTTP_COOKIE'] : '';
		$collected = array();
		foreach (explode(';', $cookie) as $segment) {
			$parts = explode('=', trim($segment), 2);
			if (count($parts) !== 2) continue;
			$cookieName = trim($parts[0]);
			if ($cookieName === '') continue;
			$value = urldecode(trim($parts[1]));
			if (!isset($collected[$cookieName])) {
				$collected[$cookieName] = array();
			}
			$collected[$cookieName][] = $value;
		}
		if ($name === null) {
			if ($all) {
				return $collected;
			}
			$result = array();
			foreach ($collected as $k => $values) {
				$result[$k] = end($values);
			}
			return $result;
		}
		if (!isset($collected[$name])) {
			return $all ? array() : null;
		}
		if ($all) {
			return $collected[$name];
		}
		return end($collected[$name]);
	}
	
	/**
	 * Returns the name of the browser that made the request.
	 * @return {string|null} Can be "edge", "opera", "chrome", "firefox", "safari", "ie", otherwise null.
	 */
	static function browser()
	{
		if (!isset($_SERVER['HTTP_USER_AGENT'])) {
			return null;
		}

		$ua = strtolower($_SERVER['HTTP_USER_AGENT']);

		// Order matters — check more specific first
		$detect = array(
			'edg'     => 'edge',
			'opr'     => 'opera',      // Opera (Blink-based)
			'chrome'  => 'chrome',     // Must come before 'safari'
			'firefox' => 'firefox',
			'safari'  => 'safari',
			'msie'    => 'ie',         // IE < 11
			'trident' => 'ie'          // IE 11
		);

		foreach ($detect as $needle => $name) {
			if (strpos($ua, $needle) !== false) {
				return $name;
			}
		}

		return null;
	}

	
	/**
	 * Returns the app's id on the platform
	 * @return {string}
	 */
	static function appId()
	{
		return self::special('appId');
	}
	
	/**
	 * Returns the device udid generated by a tool like Cordova or Electron
	 * @return {string}
	 */
	static function udid()
	{
		return self::special('udid');
	}
	
	// Per-request cache. A class property, so persistent servers can reset it.
	protected static $method_result = null;

	/**
	 * Use this to determine what method to treat the request as.
	 * @method method
	 * @static
	 * @return {string} Returns an uppercase string such as "GET", "POST", "PUT", "DELETE"
	 * 
	 * See [Request methods](http://en.wikipedia.org/wiki/Hypertext_Transfer_Protocol#Request_methods)
	 */
	static function method()
	{
		if (isset(self::$method_override)) {
			return self::$method_override;
		}
		if (!isset(self::$method_result)) {
			/**
			 * @event Q/request/method {before}
			 * @return {string}
			 */
			self::$method_result = Q::event('Q/request/method', array(), 'before');
			if (self::$method_result) {
				return self::$method_result;
			}
		}
		$method = Q::ifset($_SERVER, 'REQUEST_METHOD', null);
		if ($method !== 'OPTIONS'
		&& null !== Q_Request::special('method', null)) {
			return strtoupper(Q_Request::special('method', null));
		}
		if (!$method) {
			return 'GET';
		}
		return strtoupper($_SERVER['REQUEST_METHOD']);
	}
	
	/**
	 * Used to find out whether a given mime type is accepted by the client
	 * @method accepts
	 * @static
	 * @return {boolean}
	 */
	static function accepts($mimeType)
	{
		/**
		 * @event Q/request/accepts {before}
		 * @param {string} mimeType
		 * @return {boolean}
		 */
		$ret = Q::event('Q/request/accepts', @compact('mimeType'), 'before');
		if (isset($ret)) {
			return $ret;
		}
		$mt_parts = explode('/', $mimeType);
		
		$accept = array();
		if (!isset($_SERVER['HTTP_ACCEPT'])) {
			$accept = array();
		} else {
			foreach (explode(',', $_SERVER['HTTP_ACCEPT']) as $header){
				$parts = explode(';', $header);
				if (count($parts) === 1) { $parts[1] = true; }
				$accept[$parts[0]] = $parts[1];
			}
		}
		foreach ($accept as $a => $q) {
			$a_parts = explode('/', $a);
			if ($a_parts[0] == $mt_parts[0] or $mt_parts[0] == '*') {
				if (!isset($a_parts[1]) or $a_parts[1] == $mt_parts[1]) {
					return $q;
				}
			}
		}
		return false;
	}
	
	/**
	 * Used to find out what languages are accepted by the user agent,
	 * by analyzing the Accepts-Language header. May also get locale information.
	 * @method accepts
	 * @static
	 * @return {array} returns array of array("en", "US", 0.8) entries
	 *  Note, the second and third element of this array may be omitted!
	 */
	static function languages()
	{
		/**
		 * @event Q/request/languages {before}
		 * @return {boolean}
		 */
		$ret = Q::event('Q/request/languages', array(), 'before');
		if (isset($ret)) {
			return $ret;
		}
		$available = Q_Config::get('Q', 'web', 'languages', array('en' => 1));
		if ($language = Q_Request::special('language', Q::ifset($_COOKIE, 'Q_language', null), $_REQUEST)
		and !empty($available[$language])) {
			$parts1 = explode(',', $language);
			$parts2 = explode('-', array_shift($parts1));
			return array(array_merge($parts2, $parts1));
		}
		$header = Q::ifset($_SERVER, 'HTTP_ACCEPT_LANGUAGE', 'en');
		$parts = explode(',', $header);
		$result = array();
		foreach ($parts as $p) {
			$p = trim($p);
			$parts2 = explode(';', $p);
			if (!$parts2) {
				continue;
			}
			$parts3 = explode('-', $parts2[0]);
			$language = strtolower($parts3[0]);
			$country = !empty($parts3[1]) ? strtoupper($parts3[1]) : null;
			if (empty($available[$language])) {
				continue;
			}
			$quality = !empty($parts2[1]) ? substr($parts2[1], 2) : 1;
			$result[] = array($language, $country, $quality);
		}
		/**
		 * @event Q/request/languages {after}
		 * @param {array&} $result You can modify the result
		 * @return {boolean}
		 */
		$result = Q::event('Q/request/languages',array(), 'after', false, $result);
		if (empty($result)) {
			return array(array("en", "US", 1));
		}
		return $result;
	}
	
	/**
	 * Gets the language and locale of the user agent in the form "en_GB" etc.
	 * @method languageLocale
	 * @static
	 * @param {string} [$separator='_'] The separator to use
	 * @return {string} The locale string, which could be of the form "en-US" or "en"
	 */
	static function languageLocale($separator = '_')
	{
		$languages = self::languages();
		$first = reset($languages);
		$lang = reset($first);
		$country = next($first);
		if (!$country) {
			$tree = new Q_Tree();
			$tree->load(Q_CONFIG_DIR . DS . 'Q' . DS . 'locales.json');
			$locales = $tree->getAll();
			if (!empty($locales[$lang])) {
				$country = reset($locales[$lang]);
			}
		}
		return $country ? "$lang$separator$country" : $lang;
	}
	
	/**
	 * Used by the system to find out the last timestamp a cache was generated,
	 * so it can be used instead of the actual files.
	 * @method cacheTimestamp
	 * @static
	 * @return {boolean}
	 */
	static function cacheTimestamp()
	{
		return self::special('ct', null);
	}

	/**
	 * Used by the system to find out the last timestamp
	 * that the client loaded an update from urls.php
	 * @method updateTimestamp
	 * @static
	 * @return {boolean}
	 */
	static function lastUpdateTimestamp()
	{
		return self::special('ut', null);
	}
	
	/**
	 * Convenience method to apply certain criteria to an array.
	 * and call Q_Response::addError for each one.
	 * @see Q_Valid::requireFields
	 * @method requireFields
	 * @static
	 * @param {string|array} $fields String or Array of strings or arrays naming fields that are required
	 * @param {boolean} [$throwIfMissing=false] Whether to throw an exception if the field is missing
	 * @param {boolean} [$emptyMeansMissing=false] Whether empty value means missing field
	 * @return {array} The resulting list of exceptions
	 */
	static function requireFields($fields, $throwIfMissing = false, $throwIfEmpty = false)
	{
		if (is_string($fields)) {
			$fields = array($fields);
		}
		$args = func_get_args();
		array_splice($args, 1, 0, array(null));
		$exceptions = call_user_func_array(array('Q_Valid', 'requireFields'), $args);
		Q_Response::addError($exceptions);
		return $exceptions;
	}
	
	/**
	 * Convenience method to require that the request origin matches
	 * the base URL origin.and call Q_Response::addError otherwise.
	 * @see Q_Valid::requireOrigin
	 * @method requireOrigin
	 * @static
	 * @param {boolean} [$throwIfInvalid=false] Whether to throw Q_Exception_WrongValue
	 *   instead of returning false. A request with no Origin and no Referer fails.
	 * @return {boolean} Whether it was valid
	 */
	static function requireOrigin($throwIfInvalid = false)
	{
		return Q_Valid::requireOrigin(Q_Request::url(), $throwIfInvalid);
	}

	/**
	 * Used called internally, by event handlers to see if the requested
	 * URI requires a valid nonce to be submitted, to prevent CSRF attacks.
	 * @see Q_Valid::requireValidNonce
	 * @method requireValidNonce
	 * @param {boolean} [$throwIfInvalid=false] If true, throws an exception if the nonce is invalid.
	 * @static
	 * @throws {Q_Exception_FailedValidation}
	 * @return {boolean} Whether Q_Valid::nonce() was called
	 */
	static function requireValidNonce($throwIfInvalid = false)
	{
		$list = Q_Config::get('Q', 'web', 'requireValidNonce', array());
		$exclude = Q::ifset($list, 'exclude', array());
		$include = Q::ifset($list, 'include', array());
		$uri = Q_Dispatcher::uri();
		foreach ($exclude as $x) {
			$parts = explode('/', $x);
			if ($uri->module !== $parts[0]) {
				continue;
			}
			if (isset($parts[1]) and $uri->action !== $parts[1]) {
				continue;
			}
			return false;
		}
		foreach ($include as $l) {
			$parts = explode('/', $l);
			if ($uri->module !== $parts[0]) {
				continue;
			}
			if (isset($parts[1]) and $uri->action !== $parts[1]) {
				continue;
			}
			Q_Valid::nonce($throwIfInvalid);
			return true;
		}
		return false;
	}
	
	/**
	 * Some standard info to be stored in sessions, devices, etc.
	 * @return {array}
	 */
	static function userAgentInfo()
	{
		$info = array(
			'formFactor' => Q_Request::formFactor(),
			'platform' => Q_Request::platform(),
			'version' => Q_Request::OSVersion()
		);
		$fields = Q_Config::get('Q', 'session', 'userAgentInfo', array());
		return Q::take($info, $fields);
	}

	// Per-request cache. A class property, so persistent servers can reset it.
	protected static $handleInput_called = false;

	/**
	 * Automatically called from Q_Dispatcher to handle input
	 * such as JSON payloads to be merged into $_REQUEST array.
	 * @method handleInput
	 * @static
	 */
	static function handleInput()
	{
		if (self::$handleInput_called) {
			return;
		}
		self::$handleInput_called = true;
		$contentType = Q::ifset($_SERVER, 'CONTENT_TYPE', null);
		if ($contentType
		&& strpos($contentType, 'application/json') !== false) {
			// body of request is in JSON format
			$inputJSON = file_get_contents('php://input');
			$input = Q::json_decode($inputJSON, true);
			$isPost = (Q_Request::method() == 'POST');
			foreach ($input as $k => $v) {
				$_REQUEST[$k] = $v;
				if ($isPost) {
					$_POST[$k] = $v;
				}
			}
		}
	}
	
	// Per-request cache. A class property, so persistent servers can reset it.
	protected static $browscap_result = null;

	/**
	 * Get access to more browser capabilities
	 * @return {Q_Browscap}
	 */
	static function browscap()
	{
		if (!isset(self::$browscap_result)) {
			self::$browscap_result = new Q_Browscap(Q_FILES_DIR.DS.'Q'.DS.'Browscap'.DS.'cache');
		}
		return self::$browscap_result;
	}
	
	/**
	 * Infers the base URL, with possible controller
	 * @method inferControllerUrl
	 * @static
	 * @protected
	 * @param {&string} $script_name
	 * @return {string}
	 */
	protected static function inferControllerUrl(&$script_name)
	{
		if (!isset(self::$url) && !isset($_SERVER['SCRIPT_NAME'])) {
			throw new Exception('$_SERVER["SCRIPT_NAME"] is missing');
		}

		if ($script_name === '' || $script_name === '/') {
			$script_name = '/index.php';
		}

		// special case for batch.php controller to infer action.php anyway
		$script_name = str_replace('batch.php', 'action.php', $_SERVER['SCRIPT_NAME']);
		$extpos = strrpos($script_name, '.php');
		if ($extpos === false) {
			$script_name = '/index.php' . $script_name;
		}

		if (isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== '') {
			$server_name = $_SERVER['HTTP_HOST'];
		} else if (isset($_SERVER['SERVER_NAME']) && $_SERVER['SERVER_NAME'] !== '') {
			$server_name = $_SERVER['SERVER_NAME'];
		} else {
			throw new Exception('Cannot infer hostname: neither HTTP_HOST nor SERVER_NAME is set');
		}

		$https = self::isSecure(true);
		$port = '';

		if (!empty(self::$requested_without_port)) {
			if (isset($_SERVER['SERVER_PORT']) && !in_array($_SERVER['SERVER_PORT'], array(80, 443))) {
				$port = ':' . $_SERVER['SERVER_PORT'];
			}
		} else {
			// Only append if $server_name does not already contain a port.
			if (isset($_SERVER['SERVER_PORT'])
			&& strpos($server_name, ':') === false) {
				$port = ':' . $_SERVER['SERVER_PORT'];
			}
		}

		$auth = '';
		if (isset($_SERVER['PHP_AUTH_USER']) && $_SERVER['PHP_AUTH_USER'] !== '') {
			$auth = $_SERVER['PHP_AUTH_USER'];
			if (isset($_SERVER['PHP_AUTH_PW'])) {
				$auth .= ':' . $_SERVER['PHP_AUTH_PW'];
			}
			$auth .= '@';
		}

		return sprintf(
			'http%s://%s%s%s',
			$https ? 's' : '',
			$auth,
			$server_name . $port,
			$script_name
		);
	}
	
	/**
	 * Gets the app root url
	 * @method getAppRootUrl
	 * @static
	 * @protected
	 * @return {string}
	 */
	protected static function getAppRootUrl()
	{
		if (isset(self::$app_root_url)) {
			return self::$app_root_url;
		}

		if (!isset($_SERVER['SCRIPT_NAME'])) {
			throw new Exception('$_SERVER["SCRIPT_NAME"] is missing');
		}

		$app_root = substr(
			$_SERVER['SCRIPT_NAME'],
			0,
			strrpos($_SERVER['SCRIPT_NAME'], '/')
		);

		if (isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== '') {
			$server_name = $_SERVER['HTTP_HOST'];
		} else if (isset($_SERVER['SERVER_NAME']) && $_SERVER['SERVER_NAME'] !== '') {
			$server_name = $_SERVER['SERVER_NAME'];
		} else {
			throw new Exception('Cannot infer hostname: neither HTTP_HOST nor SERVER_NAME is set');
		}

		$https = self::isSecure(true);
		$port = '';

		if (!empty(self::$requested_without_port)) {
			if (isset($_SERVER['SERVER_PORT']) && !in_array($_SERVER['SERVER_PORT'], array(80, 443))) {
				$port = ':' . $_SERVER['SERVER_PORT'];
			}
		} else {
			// Only append if $server_name does not already contain a port.
			if (isset($_SERVER['SERVER_PORT'])
			&& strpos($server_name, ':') === false) {
				$port = ':' . $_SERVER['SERVER_PORT'];
			}
		}

		$auth = '';
		if (isset($_SERVER['PHP_AUTH_USER']) && $_SERVER['PHP_AUTH_USER'] !== '') {
			$auth = $_SERVER['PHP_AUTH_USER'];
			if (isset($_SERVER['PHP_AUTH_PW'])) {
				$auth .= ':' . $_SERVER['PHP_AUTH_PW'];
			}
			$auth .= '@';
		}

		self::$app_root_url = sprintf(
			'http%s://%s%s%s',
			$https ? 's' : '',
			$auth,
			$server_name . $port,
			$app_root
		);

		return self::$app_root_url;
	}

	/**
	 * Returns the IP address of the user, taking into account reverse proxies
	 * (e.g. Cloudflare, Nginx, AWS ALB). By default, trusts proxy headers unless
	 * explicitly disabled.
	 * @method ip
	 * @static
	 * @return array Returns array of (ip, protocol, isPublic, packed)
	 */
	static function ip()
	{
		$dontTrustProxies = Q_Config::get('Q', 'request', 'ip', 'dontTrustProxies', false);
		$ip = Q::ifset($_SERVER, 'REMOTE_ADDR', '');

		if (!$dontTrustProxies) {

			// Cloudflare-specific headers (preferred)
			if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
				$ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
			} elseif (!empty($_SERVER['HTTP_TRUE_CLIENT_IP'])) {
				$ip = $_SERVER['HTTP_TRUE_CLIENT_IP'];

			// Generic reverse proxy chain
			} elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
				$ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
				foreach ($ips as $candidate) {
					$candidate = trim($candidate);
					if ($candidate && strtolower($candidate) !== 'unknown') {
						$ip = $candidate;
						break;
					}
				}
			} elseif (!empty($_SERVER['HTTP_CLIENT_IP'])) {
				$ip = $_SERVER['HTTP_CLIENT_IP'];
			}
		}

		$protocol = Q_Utils::protocolOfIP($ip);
		$isPublic = Q_Utils::isPublicIP($ip);
		$packed = ($protocol === 'v4')
			? sprintf('%u', ip2long($ip))
			: inet_pton($ip);

		return array($ip, $protocol, $isPublic, $packed);
	}
	
	/**
	 * @property $url
	 * @static
	 * @type string
	 */
	static protected $url = null;

	/**
	 * @property $uri
	 * @static
	 * @type string
	 */
	static protected $uri = null;
	/**
	 * @property $controller_url
	 * @static
	 * @type string
	 */
	static protected $controller_url = null;
	/**
	 * @property $base_url
	 * @static
	 * @type string
	 */
	static protected $base_url = null;
	/**
	 * @property $app_root_url
	 * @static
	 * @type string
	 */
	static protected $app_root_url = null;
	/**
	 * @property $controller_present
	 * @static
	 * @type string
	 */
	static protected $controller_present = null;
	/**
	 * @property $requested_without_port
	 * @static
	 * @type string
	 */
	static protected $requested_without_port = null;
	/**
	 * Flags that handlers set once per request. Persistent servers reset it.
	 * @property $once
	 * @type array
	 */
	static $once = array();
	/**
	 * @property $slotNames_override
	 * @static
	 * @type string
	 */
	static $slotNames_override = null;
	/**
	 * @property $method_override
	 * @static
	 * @type string
	 */
	static $method_override = null;
}
