<?php

/**
 * Q_Crypto_OpenClaim — OpenClaiming Protocol (OCP) for PHP.
 *
 * Q-framework implementation of the OCP core protocol.
 * Parity counterpart of Q.Crypto.OpenClaim (JS).
 *
 * Dependencies — all already in Q, no OpenSSL required:
 *   Q_Crypto               — internalKeypair
 *   Q_ECC                  — signDigest, verifyDigest (mdanter/phpecc)
 *   Q_Data                 — digest, canonicalize
 *   Q_Crypto_OpenClaim_EVM — EIP712 key verification
 *
 * Wire format:
 *   { "ocp":1, "iss":..., "sub":..., "stm":{...}, "key":[], "sig":[] }
 *
 * Key URI formats:
 *   data:key/es256;base64,<SPKI-DER-base64>  — P-256 public key
 *   data:key/eip712,<0x-address>              — Ethereum address
 *   https://...#fragment                      — URL-hosted key document
 *
 * Canonicalization: RFC 8785 / JCS via Q_Data::canonicalize().
 *   sig field always stripped before canonicalizing.
 *   Numbers serialized per ECMAScript (not PHP json_encode defaults).
 *
 * Signing (ES256):
 *   digest = Q_Data::digest('sha256', canonicalize(claim))
 *   [r,s]  = Q_ECC::signDigest(digest, privKeyHex, 'P256')  — low-S normalized
 *   sig    = raw r||s 64 bytes → base64
 *   Matches: JS noble.p256.sign(digest, privateKey).normalizeS()
 *
 * Verification (ES256):
 *   digest     = Q_Data::digest('sha256', canonicalize(claim))
 *   rawPubKey  = spkiDer[27:]  — skip fixed 27-byte P-256 SPKI prefix
 *   Q_ECC::verifyDigest(digest, [rHex, sHex], rawPubKey, 'P256')
 *
 * @class Q_Crypto_OpenClaim
 * @static
 */
class Q_Crypto_OpenClaim
{
    // ─── Cache ────────────────────────────────────────────────────────────────

    private static array $fetchCache     = [];
    private static array $fetchCacheTime = [];
    private static array $keyCache       = [];
    private static int   $fetchTtl       = 60;

    // P-256 SPKI DER prefix length (constant for all P-256 uncompressed keys).
    // SPKI DER = 26-byte ASN.1 prefix + 0x04 uncompressed marker + 64-byte X||Y.
    // Skipping 27 bytes gives Q_ECC the 64-byte X||Y it expects.
    private const P256_SPKI_PREFIX_LEN = 27;

    // P-384 SPKI DER prefix length.
    // SPKI DER = 24-byte ASN.1 prefix + 0x04 uncompressed marker + 96-byte X||Y.
    // Skipping 25 bytes gives Q_ECC the 96-byte X||Y it expects.
    private const P384_SPKI_PREFIX_LEN = 25;

    // ─── Canonicalization ─────────────────────────────────────────────────────

    /**
     * Produce the canonical JSON string for signing/verification.
     *
     * Strips the sig field then delegates to Q_Data::canonicalize(),
     * which implements RFC 8785 / JCS inline — no external dependency,
     * no composer package. Fully compliant including ECMAScript number
     * serialization (1e30 → "1e+30", not PHP's "1.0E+30").
     *
     * Byte-identical to JS Q.Data.canonicalize() for all I-JSON inputs.
     *
     * @method canonicalize
     * @static
     * @param  array $claim
     * @return string
     */
    public static function canonicalize(array $claim): string
    {
        $obj = $claim;
        unset($obj['sig']);
        return Q_Data::canonicalize($obj);
    }

    // ─── Key resolution ───────────────────────────────────────────────────────

    /**
     * Resolve a key URI to ['fmt', 'value'].
     *
     * data:key/es256;base64,<DER>  → ['fmt'=>'ES256', 'value'=>raw SPKI DER bytes]
     * data:key/eip712,<address>    → ['fmt'=>'EIP712', 'value'=>address string]
     * https://...#fragment         → fetches JSON, follows fragment, resolves recursively
     * es256:<value>                → legacy shorthand
     *
     * Results are cached for 60 seconds.
     *
     * @method resolve
     * @static
     * @param  string $keyStr
     * @param  array  $seen    Internal cycle detection
     * @return array|null
     */
    public static function resolve(string $keyStr, array $seen = []): ?array
    {
        if (in_array($keyStr, $seen, true)) {
            throw new \Exception('Q_Crypto_OpenClaim: cyclic key reference detected');
        }
        if (isset(self::$keyCache[$keyStr])) {
            return self::$keyCache[$keyStr];
        }

        $seen[] = $keyStr;

        // data:key/
        if (strpos($keyStr, 'data:key/') === 0) {
            $parsed = self::_parseDataKey($keyStr);
            self::$keyCache[$keyStr] = $parsed;
            return $parsed;
        }

        // URL document
        if (strpos($keyStr, 'http') === 0) {
            $parts   = explode('#', $keyStr);
            $url     = $parts[0];
            $raw     = self::_fetchCached($url);
            if (!$raw) { return null; }
            $doc     = json_decode($raw, true);
            $current = $doc;
            foreach (array_slice($parts, 1) as $fragment) {
                if ($fragment === '') continue;
                $current = $current[$fragment] ?? null;
                if ($current === null) { return null; }
            }
            if (is_array($current)) {
                self::$keyCache[$keyStr] = $current;
                return $current;
            }
            if (is_string($current)) {
                $res = self::resolve($current, $seen);
                self::$keyCache[$keyStr] = $res;
                return $res;
            }
            return null;
        }

        // Legacy shorthand: fmt:value
        $colon = strpos($keyStr, ':');
        if ($colon !== false) {
            $res = [
                'fmt'   => strtoupper(substr($keyStr, 0, $colon)),
                'value' => substr($keyStr, $colon + 1),
            ];
            self::$keyCache[$keyStr] = $res;
            return $res;
        }

        return null;
    }

    // ─── Sign ─────────────────────────────────────────────────────────────────

    /**
     * Sign a claim with a P-256 keypair derived from the secret.
     *
     * Signing model (no OpenSSL):
     *   canon  = canonicalize(claim)                  RFC 8785, sig stripped
     *   digest = Q_Data::digest('sha256', canon)      raw 32-byte binary
     *   [r,s]  = Q_ECC::signDigest(digest, key, 'P256')  low-S normalized
     *   sig    = raw r||s 64 bytes → base64           stored in sig[]
     *
     * The public SPKI key URI is appended to key[] if not already present.
     * The signature is placed in sig[] at the matching index.
     *
     * Pass $existing = ['keys'=>[], 'signatures'=>[]] for multisig.
     *
     * Use SLH-DSA-128S for SLH-DSA-SHA2-128s (SPHINCS+) signatures.
     * The existing data:key/sphincs128s URI is retained for claim compatibility.
     *
     * @method sign
     * @static
     * @param  array  $claim
     * @param  string $secret    Raw binary secret (32 bytes recommended)
     * @param  array  $existing  ['keys'=>[], 'signatures'=>[]]
     * @return array  Claim with key[] and sig[] set
     */
    public static function sign(array $claim, string $secret, array $existing = []): array
    {
        self::_validateNumbers($claim);

        $format = $existing['format'] ?? 'ES384';

        // Derive keypair to build the key URI
        $kp = Q_Crypto::internalKeypair([
            'secret' => $secret,
            'format' => $format
        ]);

        // Build key URI from public key (format-dependent encoding)
        $signerKey = self::_publicKeyToKeyString($kp['publicKey'], $format);

        // Merge into sorted key+sig state
        $keys = self::_toArray($existing['keys'] ?? ($claim['key'] ?? []));
        $sigs = self::_normalizeSigs($existing['signatures'] ?? ($claim['sig'] ?? []));

        if (!in_array($signerKey, $keys, true)) { $keys[] = $signerKey; }

        $state = self::_buildSortedState($keys, $sigs);

        $tmp        = $claim;
        $tmp['key'] = $state['keys'];
        $tmp['sig'] = $state['signatures'];
        $canon      = self::canonicalize($tmp);

        $idx = array_search($signerKey, $state['keys'], true);

        // Delegate raw signing to Q_Crypto::signRaw()
        $result = Q_Crypto::signRaw($canon, $secret, $format, [
            'xmssState' => $existing['xmssState'] ?? null
        ]);
        $state['signatures'][$idx] = base64_encode($result['signature']);

        return array_merge($claim, [
            'key' => $state['keys'],
            'sig' => $state['signatures']
        ]);
    }

    /**
     * Build a key URI from a public key, format-specific encoding.
     * @private
     */
    private static function _publicKeyToKeyString(string $publicKey, string $format): string
    {
        $fmt = strtoupper($format);
        if ($fmt === 'ML-DSA-65') {
            return self::_pqPublicKeyToKeyString($publicKey);
        }
        if ($fmt === 'EDDSA') {
            return 'data:key/eddsa;base64,' . base64_encode($publicKey);
        }
        if (in_array($fmt, ['SLH-DSA-128S', 'SLH-DSA-SHA2-128S', 'SPHINCS128S', 'SPHINCS+-SHA2-128S'], true)) {
            return 'data:key/sphincs128s;base64,' . base64_encode($publicKey);
        }
        if ($fmt === 'XMSS20') {
            return 'data:key/xmss20;base64,' . base64_encode($publicKey);
        }
        if ($fmt === 'ES384' || $fmt === 'P384') {
            return self::_rawPublicKeyToKeyString384($publicKey);
        }
        return self::_rawPublicKeyToKeyString($publicKey);
    }

    // ─── Verify ───────────────────────────────────────────────────────────────

    /**
     * Verify signatures on a claim against its key[] array.
     *
     * ES256 keys: extracts raw 04||X||Y point from SPKI DER, verifies via Q_ECC.
     * EIP712 keys: delegates to Q_Crypto_OpenClaim_EVM::verify().
     *
     * Policy:
     *   null             → at least 1 valid signature required
     *   int N            → at least N valid signatures required
     *   ['mode'=>'all']  → all keys must have valid signatures
     *   ['minValid'=>N]  → at least N valid signatures required
     *
     * @method verify
     * @static
     * @param  array      $claim
     * @param  int|array  $policy
     * @return bool
     */
    public static function verify(array $claim, $policy = null): bool
    {
        $keys = self::_toArray($claim['key'] ?? []);
        $sigs = self::_normalizeSigs($claim['sig'] ?? []);

        if (!$keys) { return false; }

        $state = self::_buildSortedState($keys, $sigs);

        $tmp        = $claim;
        $tmp['key'] = $state['keys'];
        $tmp['sig'] = $state['signatures'];
        $canon      = self::canonicalize($tmp);

        // Hash once — reused for all ES256 verifications
        $digest = Q_Data::digest('sha256', $canon);

        $valid = 0;

        foreach ($state['keys'] as $i => $k) {
            $sig = $state['signatures'][$i] ?? null;
            if (!$sig) { continue; }

            $resolved = self::resolve($k);
            if (!$resolved) { continue; }

            $keyObjs = isset($resolved[0]) && is_array($resolved[0])
                ? $resolved : [$resolved];

            foreach ($keyObjs as $ko) {
                if (!$ko) { continue; }
                $fmt = strtoupper($ko['fmt'] ?? '');

                // ── EIP712 (special: ecrecover, not raw-verify) ──────────
                if ($fmt === 'EIP712') {
                    try {
                        if (Q_Crypto_OpenClaim_EVM::verify($claim, $sig, (string)$ko['value'])) {
                            $valid++;
                            break;
                        }
                    } catch (\Exception $e) { /* try next */ }
                    continue;
                }

                // ── ES256: need SPKI unwrapping before verifyRaw ─────────
                if ($fmt === 'ES256') {
                    try {
                        $spkiDer      = $ko['value'];
                        $rawPublicKey = substr($spkiDer, self::P256_SPKI_PREFIX_LEN);
                        if (strlen($rawPublicKey) !== 64) { continue; }

                        $sigRaw = base64_decode($sig);
                        if (strlen($sigRaw) !== 64) { continue; }

                        if (Q_Crypto::verifyRaw($canon, $sigRaw, $rawPublicKey, 'ES256')) {
                            $valid++;
                            break;
                        }
                    } catch (\Exception $e) { /* try next */ }
                    continue;
                }

                // ── ES384: need SPKI unwrapping before verifyRaw ─────────
                if ($fmt === 'ES384') {
                    try {
                        $spkiDer      = $ko['value'];
                        $rawPublicKey = substr($spkiDer, self::P384_SPKI_PREFIX_LEN);
                        if (strlen($rawPublicKey) !== 96) { continue; }

                        $sigRaw = base64_decode($sig);
                        if (strlen($sigRaw) !== 96) { continue; }

                        if (Q_Crypto::verifyRaw($canon, $sigRaw, $rawPublicKey, 'ES384')) {
                            $valid++;
                            break;
                        }
                    } catch (\Exception $e) { /* try next */ }
                    continue;
                }

                // ── All other formats: delegate to Q_Crypto::verifyRaw ───
                // EdDSA, ML-DSA-65, SPHINCS128S, XMSS20
                try {
                    $sigRaw = base64_decode($sig);
                    $pkRaw  = is_string($ko['value']) ? $ko['value'] : '';
                    if (Q_Crypto::verifyRaw($canon, $sigRaw, $pkRaw, $fmt)) {
                        $valid++;
                        break;
                    }
                } catch (\Exception $e) { /* try next */ }
            }
        }

        return $valid >= self::_parsePolicy($policy, count($state['keys']));
    }

    // ─── Private helpers ──────────────────────────────────────────────────────

    private static function _toArray($v): array
    {
        return $v === null ? [] : (is_array($v) ? $v : [$v]);
    }

    private static function _normalizeSigs($v): array
    {
        return array_map(
            function ($x) { return $x === null ? null : (string)$x; },
            self::_toArray($v)
        );
    }

    private static function _buildSortedState(array $keys, array $sigs): array
    {
        $pairs = [];
        foreach ($keys as $i => $k) {
            $pairs[] = ['key' => $k, 'sig' => $sigs[$i] ?? null];
        }
        usort($pairs, function ($a, $b) { return strcmp($a['key'], $b['key']); });
        return [
            'keys'       => array_column($pairs, 'key'),
            'signatures' => array_column($pairs, 'sig')
        ];
    }

    private static function _parsePolicy($policy, int $totalKeys): int
    {
        if ($policy === null)                                           return 1;
        if (is_int($policy))                                           return $policy;
        if (isset($policy['mode']) && $policy['mode'] === 'all')       return $totalKeys;
        if (isset($policy['minValid']) && is_int($policy['minValid'])) return $policy['minValid'];
        return 1;
    }

    private static function _parseDataKey(string $keyStr): ?array
    {
        $comma = strpos($keyStr, ',');
        if ($comma === false) return null;
        $meta  = substr($keyStr, 5, $comma - 5);  // "key/es256;base64"
        $data  = substr($keyStr, $comma + 1);
        $parts = explode(';', $meta);
        $fmt   = strtoupper(str_replace('key/', '', $parts[0]));
        $enc   = 'raw';
        foreach ($parts as $p) {
            if ($p === 'base64')    $enc = 'base64';
            if ($p === 'base64url') $enc = 'base64url';
        }
        if ($enc === 'base64') {
            $data = base64_decode($data);
        } elseif ($enc === 'base64url') {
            $data = base64_decode(strtr($data, '-_', '+/'));
        }
        return ['fmt' => $fmt, 'value' => $data];
    }

    private static function _fetchCached(string $url): ?string
    {
        $now = time();
        if (isset(self::$fetchCache[$url]) &&
            ($now - self::$fetchCacheTime[$url]) < self::$fetchTtl) {
            return self::$fetchCache[$url];
        }
        $data = @file_get_contents($url);
        self::$fetchCache[$url]     = $data ?: null;
        self::$fetchCacheTime[$url] = $now;
        return self::$fetchCache[$url];
    }

    private static function _validateNumbers($v, string $path = 'claim'): void
    {
        if (is_array($v)) {
            foreach ($v as $k => $val) { self::_validateNumbers($val, $path . '.' . $k); }
            return;
        }
        // PHP integers are always 64-bit safe. Only reject non-finite floats.
        if (is_float($v) && !is_finite($v)) {
            throw new \Exception("Q_Crypto_OpenClaim: non-finite float at {$path}");
        }
    }

    /**
     * Build a data:key/es256;base64,<SPKI-DER> URI from a raw uncompressed P-256 point.
     *
     * P-256 SPKI DER = fixed 26-byte ASN.1 prefix + 65-byte uncompressed point (04||X||Y).
     * The prefix encodes:
     *   SEQUENCE {
     *     SEQUENCE { OID ecPublicKey, OID prime256v1 }
     *     BIT STRING { 0 unused bits }
     *   }
     *
     * @private
     */
    /**
     * Build a data:key/ml-dsa-65;base64,<raw-pk> URI from a 1952-byte ML-DSA-65 public key.
     * No SPKI wrapping — the raw public key bytes are used directly.
     * @private
     */
    private static function _pqPublicKeyToKeyString(string $publicKey): string
    {
        return 'data:key/ml-dsa-65;base64,' . base64_encode($publicKey);
    }

    private static function _rawPublicKeyToKeyString(string $rawPublicKey): string
    {
        // 26-byte fixed P-256 SPKI prefix (hex):
        //   3059       SEQUENCE (89 bytes total)
        //     3013     SEQUENCE AlgorithmIdentifier
        //       0607 2a8648ce3d0201   OID ecPublicKey
        //       0608 2a8648ce3d030107 OID prime256v1
        //     0342 00  BIT STRING (66 bytes, 0 unused bits)
        //   then the 65-byte uncompressed point follows (04||X||Y)
        $prefix = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
        $spki   = $prefix . $rawPublicKey;  // rawPublicKey is 65 bytes including 0x04
        return 'data:key/es256;base64,' . base64_encode($spki);
    }

    private static function _rawPublicKeyToKeyString384(string $rawPublicKey): string
    {
        // P-384 SPKI DER prefix (hex):
        //   3076       SEQUENCE (118 bytes total)
        //     3010     SEQUENCE AlgorithmIdentifier
        //       0607 2a8648ce3d0201     OID ecPublicKey
        //       0605 2b81040022         OID secp384r1
        //     0362 00  BIT STRING (98 bytes, 0 unused bits)
        //   then the 97-byte uncompressed point follows (04||X||Y)
        $prefix = hex2bin('3076301006072a8648ce3d020106052b81040022036200');
        $spki   = $prefix . $rawPublicKey;  // rawPublicKey is 97 bytes including 0x04
        return 'data:key/es384;base64,' . base64_encode($spki);
    }

    // ─── SLH-DSA subprocess delegation ──────────────────────────────────────

    /**
     * Find the sphincs-helper.js script alongside this file (or in the
     * platform/classes/Q/Crypto/ directory).
     */
    private static function _sphincsHelperPath(): string
    {
        $candidates = [
            __DIR__ . '/sphincs-helper.js',
            dirname(__DIR__, 3) . '/plugins/Q/node_modules/.bin/sphincs-helper.js',
        ];
        foreach ($candidates as $p) {
            if (file_exists($p)) return $p;
        }
        throw new \Exception('Q_Crypto_OpenClaim: sphincs-helper.js not found — install it alongside OpenClaim.php');
    }

    /**
     * Run an SLH-DSA operation via Node subprocess.
     *
     * @param  string $op    'keygen'|'sign'|'verify'
     * @param  array  $data  Payload (all binary values must be base64-encoded)
     * @return mixed         Decoded helper response
     * @internal Called by Q_Crypto.
     */
    public static function _sphincsNodeOp(string $op, array $data): mixed
    {
        $helper  = self::_sphincsHelperPath();
        $input   = json_encode(array_merge(['op' => $op], $data));
        $cmd     = 'node ' . escapeshellarg($helper);

        $desc = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open($cmd, $desc, $pipes);
        if (!is_resource($proc)) throw new \Exception('Q_Crypto_OpenClaim: failed to launch sphincs-helper');

        fwrite($pipes[0], $input);
        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);

        $result = json_decode($stdout, true);
        if (!is_array($result)) {
            throw new \Exception('sphincs-helper error: ' . $stderr);
        }
        return $result;
    }

    /**
     * Verify an SLH-DSA signature via Node subprocess.
     * @internal Called by Q_Crypto.
     */
    public static function _sphincsNodeVerify(string $sigB64, string $msg, string $pk): bool
    {
        // helper expects { sig: base64, msg: base64, pk: base64 } and returns { ok: bool }
        $result = self::_sphincsNodeOp('verify', [
            'sig' => $sigB64,
            'msg' => base64_encode($msg),
            'pk'  => base64_encode($pk),
        ]);
        return (bool)($result['ok'] ?? false);
    }

    // ─── Key generation helpers ───────────────────────────────────────────────

    /**
     * Generate an EdDSA (Ed25519) keypair from a 32-byte seed using libsodium.
     * Returns ['publicKey' => 32 bytes, 'privateKey' => 32 bytes seed].
     */
    public static function keygenEddsa(string $seed): array
    {
        if (strlen($seed) < 32) throw new \Exception('EdDSA keygen: seed must be 32 bytes');
        $seed32   = substr($seed, 0, 32);
        $combined = sodium_crypto_sign_seed_keypair($seed32);
        return [
            'publicKey'  => sodium_crypto_sign_publickey($combined),  // 32 bytes
            'privateKey' => $seed32,                                   // 32-byte seed
        ];
    }

    /**
     * Generate a SLH-DSA-SHA2-128s keypair from a seed via Node.
     * SLH-DSA-SHA2-128s requires exactly 48 bytes (SK_SEED‖SK_PRF‖PK_SEED, 16 each).
     * If $seed is longer the first 48 bytes are used; if shorter an exception is thrown.
     * Returns ['publicKey' => 32 bytes, 'privateKey' => 96 bytes (SK‖PK)].
     */
    public static function keygenSphincS(string $seed): array
    {
        if (strlen($seed) < 48) throw new \Exception('SLH-DSA-SHA2-128s keygen: seed must be at least 48 bytes');
        $seed48 = substr($seed, 0, 48);
        $result = self::_sphincsNodeOp('keygen', ['seed' => base64_encode($seed48)]);
        // helper returns { publicKey, secretKey }
        return [
            'publicKey'  => base64_decode($result['publicKey']),
            'privateKey' => base64_decode($result['secretKey']),
        ];
    }
}
