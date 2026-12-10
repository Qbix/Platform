Q.exports(function (Q) {

	/**
	 * Sign an OpenClaim with a P-256 keypair derived from a secret.
	 *
	 * Derives a deterministic keypair from the secret via Q.Crypto.internalKeypair
	 * (ES256 format: HKDF-SHA256 scalar, same derivation as Q.Crypto.sign).
	 *
	 * Signing model:
	 *   canon = RFC8785(claim without sig)
	 *   digest = SHA-256(canon)              — noble p256 hashes internally
	 *   sig = p256.sign(digest, privateKey)  — raw 64-byte r||s, low-S normalized
	 *   sig[i] = base64(sig)                 — stored in sig[] at matching key index
	 *
	 * The public key URI (data:key/es256;base64,<SPKI-DER>) is derived from
	 * the raw uncompressed public key and appended to key[] if not already present.
	 *
	 * NOTE: signatures are raw r||s (64 bytes), NOT DER — this matches the OCP
	 * reference implementation and SubtleCrypto's native signature format.
	 * Q.Crypto.sign by contrast produces DER for typed-message signing.
	 *
	 * Pass existing = { keys, signatures } to add a signature alongside existing
	 * ones in a multisig claim without disturbing them.
	 *
	 * @static
	 * Use SLH-DSA-128S for SLH-DSA-SHA2-128s (SPHINCS+) signatures.
	 * The existing data:key/sphincs128s URI is retained for claim compatibility.
	 *
	 * @method sign
	 *
	 * @param  {Object}     claim             OCP claim object
	 * @param  {Uint8Array} secret            Raw binary secret (32 bytes recommended)
	 * @param  {Object}     [existing={}]     { keys, signatures } for multisig
	 *
	 * @return {Q.Promise<Object>}  Claim with key[] and sig[] populated
	 */
	return function Q_Crypto_OpenClaim_sign(claim, secret, existing) {

		existing = existing || {};
		var format = (existing.format || "ES384").toUpperCase();

		_validateNumbers(claim);

		// ── Unified path: delegate raw signing to Q.Crypto.signRaw ──────
		return Q.Crypto.internalKeypair({
			secret: secret,
			format: format
		}).then(function (kp) {

			// Build key URI from public key (format-specific encoding)
			return _publicKeyToKeyString(kp.publicKey, format).then(function (signerKey) {

				var keys = _toArray(existing.keys != null ? existing.keys : claim.key);
				var sigs = _normalizeSigs(existing.signatures != null ? existing.signatures : claim.sig);

				_ensureStringKeys(keys);
				_ensureUniqueKeys(keys);
				if (keys.indexOf(signerKey) < 0) { keys.push(signerKey); }

				var state = _buildSortedState(keys, sigs);

				var tmp = Object.assign({}, claim, { key: state.keys, sig: state.signatures });

				return Q.Crypto.OpenClaim.canonicalize(tmp).then(function (canon) {

					var canonBytes = new TextEncoder().encode(canon);

					return Q.Crypto.signRaw({
						data:      canonBytes,
						secret:    secret,
						format:    format,
						xmssState: existing.xmssState
					}).then(function (result) {

						var idx = state.keys.indexOf(signerKey);
						state.signatures[idx] = Q.Data.toBase64(result.signature);

						return Object.assign({}, claim, {
							key: state.keys,
							sig: state.signatures
						});
					});
				});
			});
		});
	};

	// ── Key URI construction ─────────────────────────────────────────────────

	/**
	 * Build a data:key/... URI from a public key, format-specific encoding.
	 * Returns a Promise (ES256 needs SubtleCrypto for SPKI export).
	 */
	function _publicKeyToKeyString(publicKey, format) {
		if (format === "ML-DSA-65") {
			return Q.Promise.resolve("data:key/ml-dsa-65;base64," + Q.Data.toBase64(publicKey));
		}
		if (format === "EDDSA") {
			return Q.Promise.resolve("data:key/eddsa;base64," + Q.Data.toBase64(publicKey));
		}
		if (format === "SPHINCS128S" || /^(?:slh-dsa-128s|(?:slh-dsa|sphincs\+)-sha2-128s)$/i.test(format)) {
			return Q.Promise.resolve("data:key/sphincs128s;base64," + Q.Data.toBase64(publicKey));
		}
		if (format === "XMSS20") {
			return Q.Promise.resolve("data:key/xmss20;base64," + Q.Data.toBase64(publicKey));
		}
		if (format === "ES384") {
			return _rawPublicKeyToKeyString384(publicKey);
		}
		if (format === "EIP712") {
			return Q.Promise.resolve("data:key/eip712," + publicKey);
		}
		// ES256: SPKI DER wrapping
		return _rawPublicKeyToKeyString(publicKey);
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	function _toArray(v) {
		return v == null ? [] : Array.isArray(v) ? v : [v];
	}

	function _normalizeSigs(v) {
		return _toArray(v).map(function (x) { return x == null ? null : String(x); });
	}

	function _ensureStringKeys(keys) {
		keys.forEach(function (k) {
			if (typeof k !== "string") {
				throw new Error("Q.Crypto.OpenClaim.sign: all keys must be strings");
			}
		});
	}

	function _ensureUniqueKeys(keys) {
		var seen = {};
		keys.forEach(function (k) {
			if (seen[k]) { throw new Error("Q.Crypto.OpenClaim.sign: duplicate key: " + k); }
			seen[k] = true;
		});
	}

	function _buildSortedState(keys, sigs) {
		if (sigs.length > keys.length) {
			throw new Error("Q.Crypto.OpenClaim.sign: more signatures than keys");
		}
		var pairs = keys.map(function (k, i) {
			return { key: k, sig: i < sigs.length ? sigs[i] : null };
		});
		pairs.sort(function (a, b) { return a.key < b.key ? -1 : a.key > b.key ? 1 : 0; });
		return {
			keys:       pairs.map(function (p) { return p.key; }),
			signatures: pairs.map(function (p) { return p.sig; })
		};
	}

	function _validateNumbers(v, path) {
		path = path || "claim";
		if (Array.isArray(v)) {
			v.forEach(function (item, i) { _validateNumbers(item, path + "[" + i + "]"); });
			return;
		}
		if (v && typeof v === "object") {
			Object.keys(v).forEach(function (k) { _validateNumbers(v[k], path + "." + k); });
			return;
		}
		if (typeof v === "number" && Number.isInteger(v) && !Number.isSafeInteger(v)) {
			throw new Error(
				"Q.Crypto.OpenClaim.sign: integer at " + path +
				" exceeds safe range — use a string"
			);
		}
	}

	// Export the raw uncompressed P-256 point as a data:key/es256;base64,<SPKI> URI.
	// Uses SubtleCrypto importKey("raw") → exportKey("spki") — the canonical path.
	function _rawPublicKeyToKeyString(rawPublicKey) {
		return crypto.subtle.importKey(
			"raw",
			rawPublicKey,
			{ name: "ECDSA", namedCurve: "P-256" },
			true,       // extractable = true so we can export as SPKI
			["verify"]
		).then(function (cryptoKey) {
			return crypto.subtle.exportKey("spki", cryptoKey);
		}).then(function (spkiBuffer) {
			return "data:key/es256;base64," + Q.Data.toBase64(new Uint8Array(spkiBuffer));
		});
	}

	function _rawPublicKeyToKeyString384(rawPublicKey) {
		return crypto.subtle.importKey(
			"raw",
			rawPublicKey,
			{ name: "ECDSA", namedCurve: "P-384" },
			true,
			["verify"]
		).then(function (cryptoKey) {
			return crypto.subtle.exportKey("spki", cryptoKey);
		}).then(function (spkiBuffer) {
			return "data:key/es384;base64," + Q.Data.toBase64(new Uint8Array(spkiBuffer));
		});
	}

});
